# Final Exam Minimum Score Gate — Implementation Plan

**Goal:** Enforce a minimum score on final exams; a student only passes a subject if BOTH the total ≥ min_marks AND the final exam score ≥ final_min_marks.

**Status:** Design finalized; ready to implement.

---

## Design decisions

1. **New field:** `grade_subject.final_min_marks` (nullable float, migration required).
   - Optional per subject: null/0 = no gate (backward compatible).
   - Stored once per subject, shared across all final components (regardless of semester).

2. **Gate formula:**
   - **Single-semester:** sum of all `is_final_exam` components' marks ≥ `final_min_marks`.
   - **Year-long (طوال العام):** `(semester1_final_sum + semester2_final_sum) / 2` ≥ `final_min_marks`.
     - Uses existing `isSemester1ComponentId()` / `isSemester2ComponentId()` logic.
     - Treats component_id patterns (e.g. `final_first_semester`, `final_second_semester`, or `first_`, `second_`) as the selector.

3. **Fail condition:** Subject fails if:
   - Total < min_marks, OR
   - Final exam score < final_min_marks.
   - Either alone triggers failure → "دور_ثاني" eligibility or repeat.

4. **Grade label:** When a student fails only the final exam (total ≥ min_marks but final < final_min_marks), display label changes to "راسب في الامتحان النهائي" (instead of the %-based label: ممتاز, جيد جداً, etc.).

5. **Validation:**
   - `final_min_marks` ≤ pooled max (sum of finals for single-semester; average for year-long).
   - If final is flagged monthly, it cannot also be flagged final (UI enforces; backend validates).

6. **Second round (دور_ثاني):**
   - Server recomputes round-2 pass from marks using the same gate.
   - `resolveSecondRound` will override the client's `passed` boolean with server-computed pass result.
   - If round-2 total ≥ min_marks AND round-2 final ≥ final_min_marks → pass. Else fail.

7. **Backward compatibility:**
   - Existing subjects without `final_min_marks` are unaffected (gate does not apply).
   - Opt-in per subject via the grade-subject editor.

---

## Affected code paths (audit)

### Pass/fail logic — four places must stay synchronized:

1. **`PromotionEligibilityService`** (promotion eligibility & preview)
   - `evaluateStudent()` → computes per-subject `passed` flags.
   - `isSubjectPassed()` → used by control sheet, reports.
   - Called by: `PromotionEngineService::preview()`, `PromotionController::preview()` (UI eligibility preview), `PromotionController::supplementarySubjects()` (round-2 UI).

2. **`MarksReportService`** (classroom marks reports)
   - Methods: `getClassReportData()`, `getFinalExamReportData()`, `getYearWorkReportData()`, `getClassroomStatisticsData()`, `getTopStudentsData()`, `getStudentsByName()`.
   - Computes `passed` per subject and stores as tuple `(value, display, color)`.
   - Calls `calculateStudentSubjectTotal()` on `GradeSubject` to compute totals.

3. **`CertificateService`** (certificates & classroom rosters)
   - `getStudentCertificateData()` → entry point, delegates to `computeSubjectData()`.
   - `computeSubjectData()` → computes per-subject `passed`, `grade_label`, color.
   - Three paths: "both" (semester split), single-semester, component (special case).
   - For year-long: splits totals by half (`min/2` per semester), recomputes labels per semester.

4. **`ControlSheetService`** (Excel control sheets)
   - Used indirectly: `ControlSheetService` reads component final-exam flags and displays "نهائي" labels.
   - Does NOT recompute pass/fail — relies on input data or external pass status.

5. **Frontend** (UI eligibility preview, marks reports, supplementary resolution)
   - Displays category/status derived from server response (no re-computation).
   - `SupplementaryExamResolution.jsx` → lists subjects with `passed` flag; user picks "ناجح/راسب" to send to `resolveSupplementaryExam`.

---

## Implementation steps

### Phase 1: Database & Model

**1a. Create migration**
```bash
php artisan make:migration add_final_min_marks_to_grade_subject_table
```
Add: `$table->float('final_min_marks')->nullable()->default(null);` to `grade_subject` table.

**1b. Update `GradeSubject` model**
- Add `'final_min_marks'` to `$fillable` and `$casts` (float).

**1c. Update pivot query**
- `Grade::subjects()` → add `'final_min_marks'` to `withPivot()`.
- `Subject::grades()` → add `'final_min_marks'` to `withPivot()`.

**1d. Update `GradeSubjectResource`**
- Add `'final_min_marks' => $this->pivot->final_min_marks,` to the response.

---

### Phase 2: Backend logic — helper method

**2a. Add helper method to `GradeSubject`**
```php
/**
 * Extract final-exam component marks keyed by component_id.
 * @param array<string, float> $componentMarks — keyed by component_id
 * @return float — sum of final-exam marks (or average if year-long)
 */
public function getFinalExamScore(mixed $componentMarks, ?string $subjectSemester = null): float
{
    $componentMarks = collect($componentMarks);
    if ($componentMarks->isEmpty()) {
        return 0;
    }

    $finalComponents = collect($this->components ?? [])
        ->where('is_final_exam', true);

    if ($finalComponents->isEmpty()) {
        return 0;
    }

    // For year-long: split into s1 and s2, average them
    if ($subjectSemester === 'طوال العام') {
        $s1Finals = $finalComponents->filter(fn ($c) => GradingComponentService::isSemester1ComponentId($c['id'] ?? ''));
        $s2Finals = $finalComponents->filter(fn ($c) => GradingComponentService::isSemester2ComponentId($c['id'] ?? ''));

        $s1Sum = (float) $s1Finals->reduce(fn ($sum, $c) => $sum + ($componentMarks->get($c['id']) ?? 0), 0);
        $s2Sum = (float) $s2Finals->reduce(fn ($sum, $c) => $sum + ($componentMarks->get($c['id']) ?? 0), 0);

        $s1Avg = $s1Finals->isNotEmpty() ? $s1Sum / $s1Finals->count() : 0;
        $s2Avg = $s2Finals->isNotEmpty() ? $s2Sum / $s2Finals->count() : 0;

        return ($s1Avg + $s2Avg) / 2;
    }

    // Single semester: sum all final components
    return (float) $finalComponents->reduce(fn ($sum, $c) => $sum + ($componentMarks->get($c['id']) ?? 0), 0);
}

/**
 * Check if a student passed the final-exam gate.
 * @return bool — true if final score >= final_min_marks (or gate is not set)
 */
public function passedFinalGate(float $finalScore): bool
{
    if (!$this->final_min_marks || $this->final_min_marks <= 0) {
        return true; // No gate
    }
    return $finalScore >= $this->final_min_marks;
}

/**
 * Compute max pooled final-exam score for validation.
 * @return float — sum of final-exam component marks (or average if year-long)
 */
public function maxFinalExamScore(): float
{
    $finalComponents = collect($this->components ?? [])->where('is_final_exam', true);

    if ($finalComponents->isEmpty()) {
        return 0;
    }

    if ($this->semester === 'طوال العام') {
        $s1Finals = $finalComponents->filter(fn ($c) => GradingComponentService::isSemester1ComponentId($c['id'] ?? ''));
        $s2Finals = $finalComponents->filter(fn ($c) => GradingComponentService::isSemester2ComponentId($c['id'] ?? ''));

        $s1Sum = (float) $s1Finals->sum(fn ($c) => (float) ($c['marks'] ?? 0));
        $s2Sum = (float) $s2Finals->sum(fn ($c) => (float) ($c['marks'] ?? 0));

        $s1Avg = $s1Finals->isNotEmpty() ? $s1Sum / $s1Finals->count() : 0;
        $s2Avg = $s2Finals->isNotEmpty() ? $s2Sum / $s2Finals->count() : 0;

        return ($s1Avg + $s2Avg) / 2;
    }

    return (float) $finalComponents->sum(fn ($c) => (float) ($c['marks'] ?? 0));
}
```

---

### Phase 3: Update validation

**3a. Update `UpdateGradeSubjectsRequest`**
Add rule:
```php
'final_min_marks' => ['nullable', 'numeric', 'min:0'],
```

Add custom validation after components validation:
```php
$validator->after(function ($validator) {
    if ($this->filled('final_min_marks')) {
        $components = $this->input('components', []);
        $finalComponents = collect($components)->where('is_final_exam', true);

        if ($finalComponents->isEmpty()) {
            $validator->errors()->add('final_min_marks', 'No final-exam components found.');
            return;
        }

        // Compute max using the same logic as GradeSubject::maxFinalExamScore()
        $semester = $this->input('semester');
        $useMedian = filter_var($this->input('use_monthly_median'), FILTER_VALIDATE_BOOLEAN);
        $maxScore = ...; // compute based on semester

        if ((float) $this->final_min_marks > $maxScore) {
            $validator->errors()->add(
                'final_min_marks',
                "Must be ≤ {$maxScore} (max final-exam score)."
            );
        }
    }
});
```

---

### Phase 4: Update `PromotionEligibilityService`

**4a. Update `evaluateStudent()` method**
Modify the loop that checks `$passed`:
```php
foreach ($gradeSubjects as $gs) {
    $totalMarks = (float) ($subjects->firstWhere('grade_subject_id', $gs->id)?->total ?? 0);
    $minMarks = (float) $gs->min_marks;
    $achievableMax = $gs->total_marks;
    $effectiveMin = $achievableMax > 0 ? min($minMarks, $achievableMax) : $minMarks;

    // --- NEW: Final exam gate ---
    $componentMarks = $subjects
        ->where('grade_subject_id', $gs->id)
        ->keyBy('component_id')
        ->mapWithKeys(fn ($r) => [$r->component_id => (float) $r->total])
        ->all();
    $finalExamScore = $gs->getFinalExamScore($componentMarks, $gs->semester);
    $passedFinal = $gs->passedFinalGate($finalExamScore);
    // ---

    $passed = $totalMarks >= $effectiveMin && $passedFinal;
    $hasComponents = !empty($gs->components);

    $details[] = [
        'grade_subject_id' => $gs->id,
        'subject_name' => $gs->subject?->name,
        'total_marks' => $totalMarks,
        'min_marks' => $minMarks,
        'passed' => $hasComponents ? $passed : true,
        'has_components' => $hasComponents,
        'final_exam_score' => $finalExamScore, // For debugging
        'final_min_marks' => $gs->final_min_marks,
    ];
}
```

**4b. Update `isSubjectPassed()` method**
```php
public function isSubjectPassed(Student $student, GradeSubject $gradeSubject, AcademicYear $year, string $round = 'first'): bool
{
    $marks = $this->getStudentMarksBySubject($student, $year, $round);
    $total = (float) ($marks->firstWhere('grade_subject_id', $gradeSubject->id)?->total ?? 0);
    
    // Check total
    if ($total < (float) $gradeSubject->min_marks) {
        return false;
    }

    // Check final-exam gate
    $allMarks = $marks->where('grade_subject_id', $gradeSubject->id);
    $componentMarks = $allMarks
        ->keyBy('component_id')
        ->mapWithKeys(fn ($r) => [$r->component_id => (float) $r->total])
        ->all();
    $finalExamScore = $gradeSubject->getFinalExamScore($componentMarks, $gradeSubject->semester);
    
    return $gradeSubject->passedFinalGate($finalExamScore);
}
```

---

### Phase 5: Update `CertificateService`

**5a. Update `computeSubjectData()` method**
Modify the pass-check logic:
```php
private function computeSubjectData(
    GradeSubject $gs,
    Collection $firstRoundMarks,
    Collection $secondRoundGS,
    bool $passedSecondRound,
    string $semester,
    ?float $componentMarks = null
): array
{
    $key = $gs->id . '|' . GradingComponentService::normalizeSemester($semester);
    $firstTotal = (float) ($firstRoundMarks->get($key, 0));
    $hasAnyMark = $firstRoundMarks->has($key);
    $hasSecond = $secondRoundGS->contains($gs->id);
    $maxMarks = $componentMarks !== null ? $componentMarks : (float) $gs->total_marks;
    $minMarks = $componentMarks !== null ? 0 : (float) $gs->min_marks;

    if (!$hasAnyMark && !$hasSecond) {
        $effective = null;
        $passed = false;
    } else {
        $effective = $firstTotal;
        if ($passedSecondRound && $hasSecond && $firstTotal < $minMarks) {
            $effective = $minMarks;
        }
        $minThreshold = $maxMarks > 0 ? min($minMarks, $maxMarks) : $minMarks;
        
        // --- NEW: Final exam gate ---
        $totalPassed = $effective >= $minThreshold;
        
        // Extract final-exam score from ... (need to pass component marks from caller)
        // This is tricky in cert because marks are pre-summed. Need to refactor
        // or store final-exam score separately.
        
        $passed = $totalPassed && true; // Will refactor
        // ---
    }

    // ... rest of the method
}
```

**Issue:** `CertificateService` receives pre-summed totals (via `calculateStudentSubjectTotal`), not per-component marks. The final-exam score is embedded in the total and lost. 

**Solution:** 
- Refactor to pass both total AND component-breakdown to `computeSubjectData()`.
- Or add a parallel query to load final-exam component marks just for the gate check.

Recommend: **Pass component marks dict as a new parameter** to `getStudentCertificateData()` → `computeSubjectData()`.

**5b. Update `getStudentCertificateData()` signature**
```php
public function getStudentCertificateData(
    Student $student,
    string $academicYear,
    string $semester,
    ?string $componentName = null,
    ?Collection $componentMarksByGSId = null  // NEW: keyed by gs.id, value = {component_id => score}
): ?array
```

Caller loads component marks:
```php
$componentMarksByGSId = DB::table('marks')
    ->where('student_id', $student->id)
    ->whereIn('grade_subject_id', $gsIds)
    ->where('academic_year', $academicYear)
    ->where('round', 'first')
    ->select('grade_subject_id', 'component_id', DB::raw('COALESCE(SUM(marks), 0) as total'))
    ->groupBy('grade_subject_id', 'component_id')
    ->get()
    ->groupBy('grade_subject_id')
    ->map(fn ($group) => $group->keyBy('component_id')->mapWithKeys(fn ($r) => [$r->component_id => (float) $r->total]));
```

Pass to `computeSubjectData()` and extract final score:
```php
$compMarks = $componentMarksByGSId->get($gs->id, collect())->all();
$finalScore = $gs->getFinalExamScore($compMarks, $semester);
$passed = $totalPassed && $gs->passedFinalGate($finalScore);
```

**5c. Update grade_label logic**
When pass fails only due to final exam:
```php
if ($totalPassed && !$gs->passedFinalGate($finalScore)) {
    // Failed final exam but passed total
    $gradeLabel = 'راسب في الامتحان النهائي';
} else {
    // Existing %-based logic
    $gradeLabel = match (true) {
        $pct === null => '—',
        $pct >= 85 => 'ممتاز',
        $pct >= 65 => 'جيد جداً',
        $pct >= 50 => 'مقبول',
        default    => 'ضعيف',
    };
}
```

---

### Phase 6: Update `MarksReportService`

Similar to CertificateService: refactor to load and pass component marks, then apply final-exam gate.

For each of `getClassReportData()`, `getFinalExamReportData()`, `getYearWorkReportData()`, `getClassroomStatisticsData()`, `getTopStudentsData()`, `getStudentsByName()`:

**6a. Load component marks**
```php
$componentMarksByStudentGS = DB::table('marks')
    ->whereIn('student_id', $studentIds)
    ->whereIn('grade_subject_id', $gsIds)
    ->where('academic_year', $academicYear)
    ->where('round', 'first')  // or 'second' per method
    ->select('student_id', 'grade_subject_id', 'component_id', DB::raw('COALESCE(SUM(marks), 0) as total'))
    ->groupBy('student_id', 'grade_subject_id', 'component_id')
    ->get()
    ->groupBy(fn ($r) => $r->student_id . '|' . $r->grade_subject_id)
    ->map(fn ($group) => $group->keyBy('component_id')->mapWithKeys(fn ($r) => [$r->component_id => (float) $r->total]));
```

**6b. In the student map loop, apply gate**
```php
$marks = $subjectList->map(function ($subj) use (..., $componentMarksByStudentGS, $gradeSubjects, $gs) {
    $firstTotalEntry = $studentMarks->get($subj['id']);
    $firstTotal = $firstTotalEntry ? (float) $firstTotalEntry : 0;
    $gs = $gradeSubjects->firstWhere('id', $subj['id']);
    $minMarks = $gs?->min_marks ?? 0;
    $maxMarks = $subj['max'];

    // --- NEW: Final exam gate ---
    $compMarksKey = $s->id . '|' . $subj['id'];
    $compMarks = $componentMarksByStudentGS->get($compMarksKey, collect())->all();
    $finalScore = $gs ? $gs->getFinalExamScore($compMarks, $gs->semester) : 0;
    $totalPassed = $firstTotal >= $minMarks;
    $finalPassed = $gs ? $gs->passedFinalGate($finalScore) : true;
    $effective = $totalPassed && $finalPassed ? $firstTotal : null; // Fail if gate fails
    // ---

    $display = $effective !== null ? $effective : '—';
    $color = $this->markColor(...);
    
    return ['value' => $effective, 'display' => $display, 'color' => $color, ...];
});
```

---

### Phase 7: Update `PromotionEngineService::resolveSecondRound()`

Currently: saves `second_round_passed` as sent by client.

**Round-2 semantics (confirmed with user):** a student enters دور ثاني only for the subjects they **failed** in round 1. Round-2 marks exist only for those failed subjects. A subject passed in round 1 stays passed — round-2 marks for it are irrelevant (and usually absent). A failed subject passes round 2 iff its round-2 marks satisfy **both** the total gate and the final-exam gate.

**New behavior:** Recompute pass per subject: round-1 pass stays passed; round-1 failures are re-checked against round-2 marks with the same total + final gate.

```php
public function resolveSecondRound(
    PromotionBatch $batch,
    Student $student,
    array $subjectResults, // ignored — kept for request-shape compat
): void
{
    DB::transaction(function () use ($batch, $student) {
        $batchStudent = PromotionBatchStudent::where('promotion_batch_id', $batch->id)
            ->where('student_id', $student->id)
            ->where('decision', 'دور_ثاني')
            ->whereNull('second_round_passed')
            ->firstOrFail();

        $year = AcademicYear::where('name', $batch->from_academic_year)->firstOrFail();

        // Round-1 result: which subjects already passed.
        // evaluateStudent returns 'subjects' => Collection of detail arrays,
        // each with 'grade_subject_id' and 'passed'.
        $first = $this->eligibility->evaluateStudent($student, $year, 'first');
        $firstPassedByGs = $first['subjects']->keyBy('grade_subject_id')
            ->map(fn ($r) => (bool) $r['passed']);

        // Round-2 result: only failed subjects are re-checked; round-2 marks
        // are absent for passed subjects, so they must not be re-evaluated.
        $second = $this->eligibility->evaluateStudent($student, $year, 'second');
        $secondByGs = $second['subjects']->keyBy('grade_subject_id');

        $allGsIds = $firstPassedByGs->keys()->merge($secondByGs->keys())->unique();
        $allPassed = $allGsIds->every(function ($gsId) use ($firstPassedByGs, $secondByGs) {
            // Passed in round 1 → stays passed regardless of round-2 marks.
            if ($firstPassedByGs->get($gsId, false)) {
                return true;
            }
            // Failed in round 1 → must pass on round-2 marks (total + final gate).
            $secondRow = $secondByGs->get($gsId);
            return $secondRow !== null && (bool) $secondRow['passed'];
        });

        $batchStudent->update([
            'second_round_passed' => $allPassed,
            'notes' => $allPassed ? 'دور ثاني - نجح' : 'دور ثاني - رسب',
        ]);
    });
}
```

**Add `round` param to `PromotionEligibilityService::evaluateStudent()`** — already exists via `getStudentMarksBySubject($student, $year, $round)`; just thread it through `evaluateStudent` and `isSubjectPassed` (both already accept `$round`). No signature change needed beyond passing it down.

---

### Phase 8: Update `UpdateGradeSubjectsRequest` validation (complete)

```php
public function withValidator($validator): void
{
    $validator->after(function ($validator) {
        $components = $this->input('components', []);
        $semester = $this->input('semester');
        $useMedian = filter_var($this->input('use_monthly_median'), FILTER_VALIDATE_BOOLEAN);

        // 1. At least one final exam
        if (!collect($components)->contains(fn ($c) => $c['is_final_exam'])) {
            $validator->errors()->add('components', 'At least one final-exam component required.');
        }

        // 2. No component can be both monthly and final
        foreach ($components as $i => $comp) {
            if (($comp['is_monthly_exam'] ?? false) && ($comp['is_final_exam'] ?? false)) {
                $validator->errors()->add(
                    "components.{$i}.is_final_exam",
                    'A component cannot be both monthly and final.'
                );
            }
        }

        // 3. final_min_marks validation
        if ($this->filled('final_min_marks')) {
            $finalComponents = collect($components)->where('is_final_exam', true);
            if ($finalComponents->isEmpty()) {
                // Already caught above, but be explicit
                return;
            }

            $gs = new GradeSubject(['components' => $components, 'semester' => $semester]);
            $maxScore = $gs->maxFinalExamScore();

            if ((float) $this->final_min_marks > $maxScore) {
                $validator->errors()->add(
                    'final_min_marks',
                    "Must be ≤ {$maxScore} (max final-exam score)."
                );
            }
        }

        // 4. Existing min_marks validation
        if ($this->filled('min_marks') && !empty($components)) {
            $totalMarks = app(GradingComponentService::class)->totalMarks(
                $components,
                $useMedian,
                $semester
            );

            if ((float) $this->min_marks > $totalMarks) {
                $validator->errors()->add(
                    'min_marks',
                    'Must be ≤ sum of component marks.'
                );
            }
        }
    });
}
```

---

### Phase 9: Frontend — SubjectPicker update

**9a. Add input field for `final_min_marks`**
In the subject form, after `min_marks`:
```jsx
<InputField
    name="final_min_marks"
    label="الحد الأدنى للامتحان النهائي"
    type="number"
    min={0}
    value={values.final_min_marks ?? ''}
    handleChange={(e) => setValues({...values, final_min_marks: e.target.value})}
    isModal
/>
```

**9b. Update initial values**
```js
const toEditorValues = ({subject, includeSubject}) => ({
    ...
    final_min_marks: subject?.final_min_marks ?? null,
    ...
});
```

**9c. Update form submission**
```js
const handleSave = async () => {
    const payload = {
        ...values,
        final_min_marks: values.final_min_marks ? Number(values.final_min_marks) : null,
    };
    // POST to updateSubjects
};
```

---

### Phase 10: Update control sheet (optional, non-blocking)

The control sheet displays final-exam components and their scores. No change needed for pass/fail logic (control sheet is read-only display). If desired, add a new column showing "final exam passed: Y/N" but defer to later.

---

## Edge cases handled

1. **Year-long with two finals:** Averaged; both component ids are classified per semester.
2. **Missing final mark:** Treated as score 0 → fails gate if final_min_marks > 0.
3. **No final components:** Gate skipped (no finals to gate).
4. **final_min_marks = 0 or null:** Gate passes (backward compatible).
5. **Monthly component can't be final:** Validation prevents it.
6. **Second round recomputation:** Server overrides client's passed boolean.
7. **Certificate per-semester split:** Each semester's final score computed separately via semester ids, then averaged for year-long.

---

## Testing plan (not in scope, but preview)

**Unit tests:**
- `GradeSubject::getFinalExamScore()` with single-semester, year-long, missing components, monthly mixed.
- `GradeSubject::passedFinalGate()` with null, 0, positive threshold.
- `GradeSubject::maxFinalExamScore()` validation boundary.
- `PromotionEligibilityService::evaluateStudent()` with gate passing/failing.

**Feature tests:**
- `PromotionEngineTest`: subject fails when total passes but final fails.
- `CertificateServiceTest`: label becomes "راسب في الامتحان النهائي" when applicable.
- `MarksReportServiceTest`: report shows pass=false when final gate fails.
- Round 2 recomputation: `PromotionEngineService::resolveSecondRound()` overrides client pass with server pass.

---

## Risks & mitigations

| Risk | Mitigation |
|------|-----------|
| Four places to update sync → different pass logic | Sync logic via shared `getFinalExamScore()` and `passedFinalGate()` methods; test each. |
| Year-long component id classification ambiguous | Use existing `GradingComponentService::isSemester1/2ComponentId()` logic; already battle-tested. |
| Component marks lost in cert totals | Refactor cert to load & pass component marks dict; parallels existing marker logic. |
| Validation allows final_min_marks > max | Computed max for single/year-long; same calc used in setter and validator. |
| Legacy subjects unaffected | null final_min_marks = no gate; backward compatible. |
| Client round-2 pass ignored | Server recomputes; tested to match. |

---

## Review corrections (these SUPERSEDE the phases above where they conflict)

A second review of the phases above against the code found these problems:

1. **Phase 4: the component breakdown is lost.** `getStudentMarksBySubject()` collapses marks into one `total` per `grade_subject_id` and does not return `component_id`. As written, the `keyBy('component_id')` in 4a/4b gets nothing. Fix: make `getStudentMarksBySubject()` also return `component_marks` (`component_id => float`) on each row, then call `getFinalExamScore($row->component_marks)` on it. Do this once and reuse it everywhere else; don't add separate queries.

2. **Phase 6: don't blank marks.** Setting `$effective = null` when the gate fails would hide the student's real mark as `—`. That contradicts the decision "Editor + gate only". Fix: keep the mark and colour as they are. Only set `passed = false`, and set the label to `راسب في الامتحان النهائي` wherever a label is shown.

3. **Phase 7: round 2 only re-tests failed subjects (confirmed).** Round-2 marks exist only for subjects the student failed in round 1; the entry screen shows all subjects but teachers only fill the failed ones. So `evaluateStudent($student, $year, 'second')` alone is wrong — it would score round-1 passes as 0 (no round-2 marks) and fail them. Fix (see corrected Phase 7): evaluate round 1 and round 2 separately; a subject passes round 2 iff it passed round 1 OR its round-2 marks pass the total + final gate. `second_round_passed = all subjects passed`.

4. **A second round-2 path was missed.** `MarksController::promoteSecondRound()` sets `second_round_passed = true` without checking any marks. It must use the same server recompute as `resolveSecondRound()`. The shared method is `PromotionEngineService::resolveSecondRound()`, with `$subjectResults` ignored or dropped.

5. **Frontend `SupplementaryExamResolution.jsx`.** Its ناجح/راسب radio buttons become meaningless once the server ignores them. Fix: show the pass/fail the server computes from `supplementarySubjects()` (read-only) and keep only the save button. The request rule `results.*.passed` becomes optional.

6. **Certificates, per-semester columns of year-long subjects.** The gate is defined on the average of the two finals, so it applies only to the combined, whole-year result. The per-semester `first`/`second` sub-columns keep their current `min/2` logic and get no gate. This removes the vague "each semester computed separately then averaged" wording.

7. **Semester comparison.** Compare using `Semester::normalize($gs->semester) === Semester::YearLong`, not the raw string `'طوال العام'`, in `getFinalExamScore()` and `maxFinalExamScore()`. Drop the `$subjectSemester` parameter and read `$this->semester`, so the two helpers can't disagree.

8. **Phase 8: don't duplicate existing validation.** "At least one final" and the `min_marks ≤ total` check already exist in `GradingComponentService::validate()` and the request. Only add:
   - the `final_min_marks` rule,
   - its cap via `maxFinalExamScore()`,
   - the check that a component is not both monthly and final.

   Error messages are in Arabic, matching the codebase (e.g. `الحد الأدنى للامتحان النهائي لا يمكن أن يكون أكبر من درجة الامتحان النهائي.`).

9. **`GradeController::updateSubjects()`.** `final_min_marks` must also reach `updateExistingPivot()`. It does once it is a validated field, but when the components change, the cap has to be checked against the new components, not the stored ones.

10. **Tests are in scope.** This is non-trivial pass/fail logic, so extend the existing `tests/Unit/PromotionEligibilityServiceTest.php`:
    - total passes but final fails → `passed = false`
    - year-long average
    - null threshold → no gate
    - missing final mark → fail

    Also extend `tests/Feature/PromotionEngineTest.php` with a round-2 recompute test that includes a subject passed in round 1.

### Files missing from the list below

```
app/Http/Controllers/MarksController.php (promoteSecondRound -> server recompute)
app/Http/Requests/Promotion/ResolveSupplementaryExamRequest.php (results.*.passed optional)
frontend/src/components/pages/PromoteStudents/SupplementaryExamResolution.jsx (read-only computed result)
tests/Unit/PromotionEligibilityServiceTest.php (extend)
tests/Feature/PromotionEngineTest.php (extend)
```

---

## Second-pass review: additional conflicts found

A sweep of every caller of the affected code surfaced these extra conflicts that the first review missed:

1. **`CertificateService` has a `componentName` (single-component) mode** — `getStudentCertificateData()` filters subjects to one named component and sets `component_marks`/`min_marks = 0` for that component (`computeSubjectData` lines ~323–324). The final-exam gate must NOT apply there: the certificate is printing a single component's mark, not the subject total. Skip the gate when `componentName !== null` (or when `$componentMarks !== null` is passed for a component view). Confirm: gate applies only to whole-subject results.

2. **`MarksReportService` has 5 methods, not 6, and they differ.** There is no `getStudentsByName()` in that service (it's in `MarksController` and returns only secret numbers, no marks — unaffected). The five that compute marks are: `getClassReportData`, `getFinalExamReportData`, `getYearWorkReportData`, `getClassroomStatisticsData`, `getTopStudentsData`. All five need the gate. `getFinalExamReportData` and `getYearWorkReportData` build `subjectList` differently (they split components by `is_final_exam`), so the component-marks map must be keyed the same way — reuse the shared loader, don't duplicate the query five times.

3. **`getClassroomStatisticsData` and `getTopStudentsData` compute aggregates, not per-subject pass flags.** They sum marks across students/grades for averages and rankings — they don't produce a `passed` flag per subject. The gate should NOT change their numeric output (they're statistics, not pass/fail). Only the per-student, per-subject `passed` flag in `getClassReportData` (and the subject-level pass in certificates/eligibility) is affected. Do not inject the gate into the statistics/top-students aggregations — it would distort averages. Verify each method's output shape before editing.

4. **The certificate blade does NOT render `passed`.** `resources/views/reports/certificate.blade.php` shows `grade_label` (التقدير) per subject but no pass/fail column. The new "راسب في الامتحان النهائي" label flows through `grade_label` automatically — no blade change needed. But confirm the Arabic label renders correctly in the PDF (it's a Blade `{{ }}` echo, so it's fine; just verify RTL).

5. **`ControlSheetService` does NOT compute pass/fail** — its `ناجح/راسب` strings are footer labels for the exam supervisor to fill in by hand, and its `grade_label` is an Excel formula `=IF(total/max*100>=85,...)` computed in the spreadsheet, not in PHP. The final-exam gate does not apply to control sheets (they're mark-entry worksheets, not result sheets). No change needed — but note the Excel `grade_label` formula won't know about the gate; that's acceptable since control sheets aren't pass/fail documents.

6. **`PromotionEligibilityService::isSubjectPassed()` is dead code** — grep shows no callers outside the service itself. Either it's used by a path I haven't found, or it's safe to update for consistency but it won't affect runtime. Update it anyway (cheap) but don't treat it as a required sync point.

7. **Second-round marks reuse the same `component_id`s but a DIFFERENT `round`.** Round-2 marks are stored with `round='second'` and the same `component_id`/`grade_subject_id`. `getStudentMarksBySubject($student, $year, 'second')` returns them correctly. The gate reads `component_marks` from whichever round was passed — no special handling needed as long as the caller passes the right round. For `resolveSecondRound`, round-1 passes are preserved and only round-1 failures are re-checked against round-2 marks (see corrected Phase 7).

8. **`supplementarySubjects()` returns first-round results** — it calls `evaluateStudent($student, $fromYear)` with the default `round='first'`. After the change it should also reflect the gate (it will, automatically, once `evaluateStudent` applies the gate). But the frontend `SupplementaryExamResolution.jsx` currently uses `subject.passed` from this endpoint to decide which subjects need round-2 attention — that stays correct.

9. **`MarksDecouplingTest` asserts `passed === true`** for a student with total 90 and min 50. With a `final_min_marks` gate, if that fixture's final component has no `final_min_marks` set, the gate is skipped and the test still passes. But if any existing test fixture sets `final_min_marks`, it must be updated. Check `tests/Unit/PromotionEligibilityServiceTest.php` fixtures — they create components without `final_min_marks`, so they're unaffected. No test breakage expected, but run the suite to confirm.

10. **`getFinalExamScore` for year-long: which marks rows count?** Marks rows have a `semester` column ('الأول'/'الثاني'/'طوال العام'). For a year-long subject, the s1 final's marks are stored with `semester='الأول'` and the s2 final with `semester='الثاني'` (per `MarksController` line ~75 `inferComponentSemester`). The `component_marks` map passed to `getFinalExamScore` must contain BOTH semesters' marks for the averaging to work. `getStudentMarksBySubject` currently does NOT filter by semester — it sums across all semesters per component_id. Since s1 and s2 finals have DIFFERENT component_ids (`final_first_semester` vs `final_second_semester`), the component_id-keyed map already separates them correctly. No semester filter needed in the marks query — the component_id does the split. Confirm this holds for all year-long subjects.

### Files to add to the edit list (from this pass)

```
app/Services/MarksReportService.php — only getClassReportData needs the gate; 
  getFinalExamReportData/getYearWorkReportData show component marks (no pass flag);
  getClassroomStatisticsData/getTopStudentsData are aggregates (no gate).
  Verify each before editing — do NOT blanket-apply.
app/Services/CertificateService.php — skip gate when componentName mode is active.
app/Http/Controllers/MarksController.php — promoteSecondRound -> resolveSecondRound.
app/Http/Requests/Promotion/ResolveSupplementaryExamRequest.php — results.*.passed optional.
frontend/src/components/pages/PromoteStudents/SupplementaryExamResolution.jsx — read-only result.
tests/Unit/PromotionEligibilityServiceTest.php — extend.
tests/Feature/PromotionEngineTest.php — extend.
tests/Feature/MarksDecouplingTest.php — verify no breakage (run suite).
```

---

## Files to edit/create

```
database/migrations/202X_XX_XX_add_final_min_marks_to_grade_subject_table.php (create)
app/Models/GradeSubject.php (edit: add methods, $fillable, $casts)
app/Models/Grade.php (edit: withPivot)
app/Models/Subject.php (edit: withPivot)
app/Http/Resources/GradeSubjectResource.php (edit: add field)
app/Http/Requests/Subject/UpdateGradeSubjectsRequest.php (edit: rules & validation)
app/Services/Promotion/PromotionEligibilityService.php (edit: evaluateStudent, isSubjectPassed)
app/Services/Promotion/PromotionEngineService.php (edit: resolveSecondRound, add overload)
app/Services/CertificateService.php (edit: getStudentCertificateData, computeSubjectData, label logic; skip gate when componentName mode)
app/Services/MarksReportService.php (edit: getClassReportData only for pass flag; getFinalExamReportData/getYearWorkReportData show marks only; statistics/top-students are aggregates — verify each, do NOT blanket-apply)
frontend/src/components/ui/SubjectPicker/SubjectPicker.jsx (edit: add final_min_marks input)
app/Http/Controllers/MarksController.php (edit: promoteSecondRound -> resolveSecondRound)
app/Http/Requests/Promotion/ResolveSupplementaryExamRequest.php (edit: results.*.passed optional)
frontend/src/components/pages/PromoteStudents/SupplementaryExamResolution.jsx (edit: read-only computed result)
tests/Unit/PromotionEligibilityServiceTest.php (extend)
tests/Feature/PromotionEngineTest.php (extend)
tests/Feature/MarksDecouplingTest.php (verify no breakage)
```

---

## Approval checklist

- [x] Gate formula finalized (single/year-long averaging).
- [x] Label logic (راسب في الامتحان النهائي) confirmed.
- [x] Validation limits settled (pooled/averaged max).
- [x] Round-2 server recomputation approved.
- [x] Four sync points identified & plan sketched.
- [x] Backward compatibility preserved (opt-in).

**Ready to implement.**
