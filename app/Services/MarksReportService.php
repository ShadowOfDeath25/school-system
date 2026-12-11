<?php

namespace App\Services;

use App\Enums\Semester;
use App\Models\Grade;
use App\Models\GradeSubject;
use App\Models\PromotionBatchStudent;
use App\Models\Student;
use App\Models\StudentSeatAssignment;
use App\Models\Classroom;
use App\Services\GradingComponentService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class MarksReportService
{

    /**
     * Seat assignments keyed by student_id, semester-aware: the exact semester's
     * row wins, falling back to the year-long row. For "both" the year-long row
     * wins, falling back to any per-semester row.
     */
    private function seatAssignmentsFor($studentIds, string $academicYear, string $semester): Collection
    {
        $target = $semester === 'both' ? Semester::YearLong : Semester::normalize($semester);

        return StudentSeatAssignment::whereIn('student_id', $studentIds)
            ->where('academic_year', $academicYear)
            ->get()
            ->sortBy(fn ($a) => ($a->semester === $target ? 0 : ($a->semester === Semester::YearLong ? 1 : 2)))
            ->unique('student_id')
            ->keyBy('student_id');
    }

    public function getClassReportData(string $academicYear, int $grade, string $language, string $semester, ?int $classroomId, bool $detailed = false, ?string $scoreFilter = null, ?string $noteFilter = null, ?string $sorting = null): array
    {
        $gradeSubjects = GradeSubject::with(['subject'])
            ->whereHas('grade', fn ($q) => $q->where('grade', $grade))
            ->where('language', $language)
            ->when($semester !== 'both', fn ($q) => $q->whereIn('semester', GradingComponentService::semesterQueryValues($semester)))
            ->get();

        if ($gradeSubjects->isEmpty()) {
            return $this->emptyResponse($academicYear, $grade, $language, $semester, $detailed);
        }

        $subjectList = $gradeSubjects->map(function ($gs) use ($detailed) {
            $item = [
                'id' => $gs->id,
                'name' => $gs->subject?->name,
                'max' => (float) $gs->total_marks,
            ];
            if ($detailed) {
                $item['components'] = $gs->components ?? [['id' => null, 'name' => $gs->subject?->name, 'marks' => $gs->total_marks]];
            }
            return $item;
        })->values();

        $gsIds = $gradeSubjects->pluck('id');

        $students = Student::with(['classroom', 'parents'])
            ->where('grade', $grade)
            ->where('language', $language)
            ->where(fn ($q) => $q->whereNull('withdrawn')->orWhere('withdrawn', false))
            ->where(fn ($q) => $q->where('status', '!=', 'متخرج')->orWhereNull('status'))
            ->when($classroomId, fn ($q) => $q->where('classroom_id', $classroomId))
            ->get();

        if ($students->isEmpty()) {
            return $this->emptyResponse($academicYear, $grade, $language, $semester, $detailed);
        }

        if ($scoreFilter !== null) {
            $students = $this->filterByScore($students, $gsIds, $academicYear, $scoreFilter);
            if ($students->isEmpty()) {
                return $this->emptyResponse($academicYear, $grade, $language, $semester, $detailed);
            }
        }

        if ($noteFilter !== null && $noteFilter !== '') {
            $students = $this->filterByNote($students, $noteFilter);
            if ($students->isEmpty()) {
                return $this->emptyResponse($academicYear, $grade, $language, $semester, $detailed);
            }
        }

        $studentIds = $students->pluck('id');

        $firstRound = DB::table('marks')
            ->whereIn('student_id', $studentIds)
            ->whereIn('grade_subject_id', $gsIds)
            ->where('academic_year', $academicYear)
            ->where('round', 'first')
            ->select('student_id', 'grade_subject_id', 'component_id', DB::raw('COALESCE(SUM(marks), 0) as total'))
            ->groupBy('student_id', 'grade_subject_id', 'component_id')
            ->get();

        $secondRound = DB::table('marks')
            ->whereIn('student_id', $studentIds)
            ->whereIn('grade_subject_id', $gsIds)
            ->where('academic_year', $academicYear)
            ->where('round', 'second')
            ->select('student_id', 'grade_subject_id')
            ->distinct()
            ->get()
            ->groupBy('student_id')
            ->map(fn ($group) => $group->pluck('grade_subject_id'));

        $passedSecondRound = PromotionBatchStudent::whereIn('student_id', $studentIds)
            ->where('decision', 'دور_ثاني')
            ->where('second_round_passed', true)
            ->whereHas('batch', fn ($q) => $q->where('from_academic_year', $academicYear))
            ->where('rolled_back', false)
            ->pluck('student_id')
            ->toArray();

        $componentMarksByStudent = $firstRound->groupBy('student_id')
            ->map(fn ($group) => $group->groupBy('grade_subject_id')
                ->map(fn ($byGS) => $byGS->keyBy('component_id')->map(fn ($r) => (float) $r->total)));

        if ($detailed) {
            $firstRoundByStudent = $componentMarksByStudent;
        } else {
            $firstRoundByStudent = $componentMarksByStudent
                ->map(fn ($byStudent) => $byStudent->map(function ($componentMarks, $gsId) use ($gradeSubjects) {
                    $gs = $gradeSubjects->firstWhere('id', $gsId);
                    return $gs ? $gs->calculateStudentSubjectTotal($componentMarks) : (float) $componentMarks->sum();
                }));
        }

        $seatNumbers = $this->seatAssignmentsFor($studentIds, $academicYear, $semester);

        $sorted = $students->sortBy(function (Student $s) use ($seatNumbers, $sorting) {
            $seat = $seatNumbers->get($s->id)?->assigned_number ?? PHP_INT_MAX;
            $genderWeight = match (true) {
                $sorting === 'maleFirst' => $s->gender === 'male' ? 0 : 1,
                $sorting === 'femaleFirst' => $s->gender === 'female' ? 0 : 1,
                default => 0,
            };

            return [$genderWeight, $seat];
        })->values();

        $studentRows = $sorted->map(function (Student $s) use ($subjectList, $firstRoundByStudent, $componentMarksByStudent, $secondRound, $passedSecondRound, $gradeSubjects, $seatNumbers, $detailed) {
            $studentMarks = $firstRoundByStudent->get($s->id, collect());
            $studentComponentMarks = $componentMarksByStudent->get($s->id, collect());
            $secondRoundGS = $secondRound->get($s->id, collect());
            $passedSecond = in_array($s->id, $passedSecondRound);

            if (!$detailed) {
                $marks = $subjectList->map(function ($subj) use ($studentMarks, $studentComponentMarks, $secondRoundGS, $passedSecond, $gradeSubjects) {
                    $firstTotalEntry = $studentMarks->get($subj['id']);
                    $hasAnyMark = $firstTotalEntry !== null;
                    $firstTotal = $hasAnyMark ? (float) $firstTotalEntry : 0;
                    $gs = $gradeSubjects->firstWhere('id', $subj['id']);
                    $minMarks = (float) ($gs?->min_marks ?? 0);
                    $maxMarks = (float) $subj['max'];

                    $hasSecond = $secondRoundGS->contains($subj['id']);

                    if (!$hasAnyMark && !$hasSecond) {
                        $display = '—';
                        $effective = null;
                        $totalPassed = false;
                        $finalPassed = true;
                        $passed = false;
                    } else {
                        $effective = $firstTotal;
                        if ($passedSecond && $hasSecond && $firstTotal < $minMarks) {
                            $effective = $minMarks;
                        }
                        $display = $effective;

                        $minThreshold = $maxMarks > 0 ? min($minMarks, $maxMarks) : $minMarks;
                        $totalPassed = $effective >= $minThreshold;
                        $compMarks = $studentComponentMarks->get($subj['id'], collect())->all();
                        $finalScore = $gs ? $gs->getFinalExamScore($compMarks) : 0.0;
                        $finalPassed = ($passedSecond && $hasSecond) || ($gs ? $gs->passedFinalGate($finalScore) : true);
                        $passed = $totalPassed && $finalPassed;
                    }

                    $pct = $maxMarks > 0 && $effective !== null ? ($effective / $maxMarks) * 100 : null;
                    $color = $this->markColor($pct);
                    $gradeLabel = ($totalPassed && ! $finalPassed)
                        ? 'راسب في الامتحان النهائي'
                        : $this->gradeLabelFromPct($pct);

                    return [
                        'value' => $effective,
                        'display' => $display,
                        'color' => $color,
                        'color_name' => $this->markColorName($color),
                        'passed' => $passed,
                        'grade_label' => $gradeLabel,
                    ];
                });
            } else {
                $marks = collect();
                foreach ($subjectList as $subj) {
                    $gs = $gradeSubjects->firstWhere('id', $subj['id']);
                    $minMarks = $gs?->min_marks ?? 0;
                    $maxMarks = $subj['max'];
                    $components = $subj['components'] ?? [];

                    $subjectMarks = $studentMarks->get($subj['id'], collect());
                    $hasSecond = $secondRoundGS->contains($subj['id']);
                    $hasAnyMark = $subjectMarks->isNotEmpty() || $hasSecond;

                    if (!$hasAnyMark) {
                        foreach ($components as $comp) {
                            $marks->push([
                                'value' => null,
                                'display' => '—',
                                'color' => '#7f8c8d',
                                'color_name' => $this->markColorName('#7f8c8d'),
                                'component_id' => $comp['id'] ?? null,
                                'component_name' => $comp['name'] ?? $subj['name'],
                                'component_max' => (float) ($comp['marks'] ?? 0),
                            ]);
                        }
                        continue;
                    }

                    $rawComponents = [];
                    foreach ($components as $comp) {
                        $compRaw = (float) ($subjectMarks->get($comp['id']) ?? 0);
                        $rawComponents[] = [
                            'value' => $compRaw,
                            'component_id' => $comp['id'] ?? null,
                            'component_name' => $comp['name'] ?? $subj['name'],
                            'component_max' => (float) ($comp['marks'] ?? 0),
                        ];
                    }

                    $rawTotal = $gs ? ($gs->calculateStudentSubjectTotal($subjectMarks) ?? 0) : (float) collect($rawComponents)->sum('value');

                    $effectiveTotal = $rawTotal;
                    if ($passedSecond && $hasSecond && $rawTotal < $minMarks) {
                        $effectiveTotal = $minMarks;
                    }

                    $color = $this->markColor($maxMarks > 0 ? ($effectiveTotal / $maxMarks) * 100 : null);
                    $bump = $effectiveTotal - $rawTotal;

                    foreach ($rawComponents as $comp) {
                        $compValue = $comp['value'];
                        if ($bump > 0 && $maxMarks > 0) {
                            $compValue += ($comp['component_max'] / $maxMarks) * $bump;
                        }
                        $marks->push([
                            'value' => $compValue,
                            'display' => is_float($compValue) || is_int($compValue) ? round($compValue, 1) : $compValue,
                            'color' => $color,
                            'color_name' => $this->markColorName($color),
                            'component_id' => $comp['component_id'],
                            'component_name' => $comp['component_name'],
                            'component_max' => $comp['component_max'],
                        ]);
                    }
                }
            }

            return [
                'id' => $s->id,
                'name' => $s->full_name,
                'seat_number' => $seatNumbers->get($s->id)?->assigned_number,
                'classroom_name' => $s->classroom?->name,
                'marks' => $marks,
            ];
        });

        return [
            'academic_year' => $academicYear,
            'grade_name' => Grade::where('grade', $grade)->value('name'),
            'grade' => $grade,
            'language' => $language,
            'semester' => $semester,
            'subjects' => $subjectList,
            'students' => $studentRows,
            'totals' => [
                'students_count' => $sorted->count(),
                'subjects_count' => $subjectList->count(),
                'columns_count' => $detailed
                    ? collect($subjectList)->sum(fn ($s) => count($s['components'])) + 3
                    : count($subjectList) + 3,
            ],
        ];
    }

    public function getFinalExamReportData(string $academicYear, int $grade, string $language, string $semester, ?int $classroomId, ?string $scoreFilter = null, ?string $noteFilter = null, ?string $sorting = null): array
    {
        $gradeSubjects = GradeSubject::with(['subject'])
            ->whereHas('grade', fn ($q) => $q->where('grade', $grade))
            ->where('language', $language)
            ->whereIn('semester', GradingComponentService::semesterQueryValues($semester))
            ->get();

        if ($gradeSubjects->isEmpty()) {
            return $this->emptyResponse($academicYear, $grade, $language, $semester, true);
        }

        $subjectList = $gradeSubjects->map(function ($gs) {
            $finalComponents = collect($gs->components ?? [])
                ->where('is_final_exam', true)
                ->values()
                ->toArray();

            if (empty($finalComponents)) {
                return null;
            }

            return [
                'id' => $gs->id,
                'name' => $gs->subject?->name,
                'max' => (float) collect($finalComponents)->sum('marks'),
                'components' => $finalComponents,
            ];
        })->filter()->values();

        if ($subjectList->isEmpty()) {
            return $this->emptyResponse($academicYear, $grade, $language, $semester, true);
        }

        $gsIds = $gradeSubjects->pluck('id');
        $finalComponentIds = $subjectList->flatMap(fn ($s) => collect($s['components'])->pluck('id'))->unique()->values();

        $students = Student::with(['classroom', 'parents'])
            ->where('grade', $grade)
            ->where('language', $language)
            ->where(fn ($q) => $q->whereNull('withdrawn')->orWhere('withdrawn', false))
            ->where(fn ($q) => $q->where('status', '!=', 'متخرج')->orWhereNull('status'))
            ->when($classroomId, fn ($q) => $q->where('classroom_id', $classroomId))
            ->get();

        if ($students->isEmpty()) {
            return $this->emptyResponse($academicYear, $grade, $language, $semester, true);
        }

        if ($scoreFilter !== null) {
            $students = $this->filterByScore($students, $gsIds, $academicYear, $scoreFilter);
            if ($students->isEmpty()) {
                return $this->emptyResponse($academicYear, $grade, $language, $semester, true);
            }
        }

        if ($noteFilter !== null && $noteFilter !== '') {
            $students = $this->filterByNote($students, $noteFilter);
            if ($students->isEmpty()) {
                return $this->emptyResponse($academicYear, $grade, $language, $semester, true);
            }
        }

        $studentIds = $students->pluck('id');

        $firstRound = DB::table('marks')
            ->whereIn('student_id', $studentIds)
            ->whereIn('grade_subject_id', $gsIds)
            ->whereIn('component_id', $finalComponentIds)
            ->where('academic_year', $academicYear)
            ->where('round', 'first')
            ->select('student_id', 'grade_subject_id', 'component_id', DB::raw('COALESCE(SUM(marks), 0) as total'))
            ->groupBy('student_id', 'grade_subject_id', 'component_id')
            ->get();

        $secondRound = DB::table('marks')
            ->whereIn('student_id', $studentIds)
            ->whereIn('grade_subject_id', $gsIds)
            ->where('academic_year', $academicYear)
            ->where('round', 'second')
            ->whereIn('component_id', $finalComponentIds)
            ->select('student_id', 'grade_subject_id')
            ->distinct()
            ->get()
            ->groupBy('student_id')
            ->map(fn ($group) => $group->pluck('grade_subject_id'));

        $passedSecondRound = PromotionBatchStudent::whereIn('student_id', $studentIds)
            ->where('decision', 'دور_ثاني')
            ->where('second_round_passed', true)
            ->whereHas('batch', fn ($q) => $q->where('from_academic_year', $academicYear))
            ->where('rolled_back', false)
            ->pluck('student_id')
            ->toArray();

        $firstRoundByStudent = $firstRound->groupBy('student_id')
            ->map(fn ($group) => $group->groupBy('grade_subject_id')
                ->map(fn ($byGS) => $byGS->keyBy('component_id')->map(fn ($r) => (float) $r->total)));

        $seatNumbers = $this->seatAssignmentsFor($studentIds, $academicYear, $semester);

        $sorted = $students->sortBy(function (Student $s) use ($seatNumbers, $sorting) {
            $seat = $seatNumbers->get($s->id)?->assigned_number ?? PHP_INT_MAX;
            $genderWeight = match (true) {
                $sorting === 'maleFirst' => $s->gender === 'male' ? 0 : 1,
                $sorting === 'femaleFirst' => $s->gender === 'female' ? 0 : 1,
                default => 0,
            };

            return [$genderWeight, $seat];
        })->values();

        $studentRows = $sorted->map(function (Student $s) use ($subjectList, $firstRoundByStudent, $secondRound, $passedSecondRound, $gradeSubjects, $seatNumbers) {
            $studentMarks = $firstRoundByStudent->get($s->id, collect());
            $secondRoundGS = $secondRound->get($s->id, collect());

            $marks = collect();
            foreach ($subjectList as $subj) {
                $gs = $gradeSubjects->firstWhere('id', $subj['id']);
                $minMarks = $gs?->min_marks ?? 0;
                $maxMarks = $subj['max'];
                $components = $subj['components'] ?? [];

                $subjectMarks = $studentMarks->get($subj['id'], collect());
                $hasSecond = $secondRoundGS->contains($subj['id']);
                $hasAnyMark = $subjectMarks->isNotEmpty() || $hasSecond;

                if (!$hasAnyMark) {
                    foreach ($components as $comp) {
                        $marks->push([
                            'value' => null,
                            'display' => '—',
                            'color' => '#7f8c8d',
                            'color_name' => $this->markColorName('#7f8c8d'),
                            'component_id' => $comp['id'] ?? null,
                            'component_name' => $comp['name'] ?? $subj['name'],
                            'component_max' => (float) ($comp['marks'] ?? 0),
                        ]);
                    }
                    continue;
                }

                $rawComponents = [];
                foreach ($components as $comp) {
                    $compRaw = (float) ($subjectMarks->get($comp['id']) ?? 0);
                    $rawComponents[] = [
                        'value' => $compRaw,
                        'component_id' => $comp['id'] ?? null,
                        'component_name' => $comp['name'] ?? $subj['name'],
                        'component_max' => (float) ($comp['marks'] ?? 0),
                    ];
                }

                $rawTotal = $gs ? ($gs->calculateStudentSubjectTotal($subjectMarks) ?? 0) : (float) collect($rawComponents)->sum('value');

                $effectiveTotal = $rawTotal;
                if (in_array($s->id, $passedSecondRound) && $hasSecond && $rawTotal < $minMarks) {
                    $effectiveTotal = $minMarks;
                }

                $color = $this->markColor($maxMarks > 0 ? ($effectiveTotal / $maxMarks) * 100 : null);
                $bump = $effectiveTotal - $rawTotal;

                foreach ($rawComponents as $comp) {
                    $compValue = $comp['value'];
                    if ($bump > 0 && $maxMarks > 0) {
                        $compValue += ($comp['component_max'] / $maxMarks) * $bump;
                    }
                    $marks->push([
                        'value' => $compValue,
                        'display' => is_float($compValue) || is_int($compValue) ? round($compValue, 1) : $compValue,
                        'color' => $color,
                        'color_name' => $this->markColorName($color),
                        'component_id' => $comp['component_id'],
                        'component_name' => $comp['component_name'],
                        'component_max' => $comp['component_max'],
                    ]);
                }
            }

            return [
                'id' => $s->id,
                'name' => $s->full_name,
                'seat_number' => $seatNumbers->get($s->id)?->assigned_number,
                'classroom_name' => $s->classroom?->name,
                'marks' => $marks,
            ];
        });

        return [
            'academic_year' => $academicYear,
            'grade_name' => Grade::where('grade', $grade)->value('name'),
            'grade' => $grade,
            'language' => $language,
            'semester' => $semester,
            'subjects' => $subjectList,
            'students' => $studentRows,
            'totals' => [
                'students_count' => $sorted->count(),
                'subjects_count' => $subjectList->count(),
                'columns_count' => collect($subjectList)->sum(fn ($s) => count($s['components'])) + 3,
            ],
        ];
    }

    public function getYearWorkReportData(string $academicYear, int $grade, string $language, string $semester, ?int $classroomId, ?string $scoreFilter = null, ?string $noteFilter = null, ?string $sorting = null): array
    {
        $gradeSubjects = GradeSubject::with(['subject'])
            ->whereHas('grade', fn ($q) => $q->where('grade', $grade))
            ->where('language', $language)
            ->whereIn('semester', GradingComponentService::semesterQueryValues($semester))
            ->get();

        if ($gradeSubjects->isEmpty()) {
            return $this->emptyResponse($academicYear, $grade, $language, $semester, true);
        }

        $subjectList = $gradeSubjects->map(function ($gs) {
            $workComponents = collect($gs->components ?? [])
                ->reject(fn ($c) => ($c['is_final_exam'] ?? false) === true)
                ->values()
                ->toArray();

            if (empty($workComponents)) {
                return null;
            }

            $useMedian = (bool) ($gs->use_monthly_median ?? false);
            $max = (float) app(GradingComponentService::class)->totalMarks($workComponents, $useMedian, $gs->semester);

            return [
                'id' => $gs->id,
                'name' => $gs->subject?->name,
                'max' => $max,
                'components' => $workComponents,
            ];
        })->filter()->values();

        if ($subjectList->isEmpty()) {
            return $this->emptyResponse($academicYear, $grade, $language, $semester, true);
        }

        $gsIds = $gradeSubjects->pluck('id');
        $workComponentIds = $subjectList->flatMap(fn ($s) => collect($s['components'])->pluck('id'))->unique()->values();

        $students = Student::with(['classroom', 'parents'])
            ->where('grade', $grade)
            ->where('language', $language)
            ->where(fn ($q) => $q->whereNull('withdrawn')->orWhere('withdrawn', false))
            ->where(fn ($q) => $q->where('status', '!=', 'متخرج')->orWhereNull('status'))
            ->when($classroomId, fn ($q) => $q->where('classroom_id', $classroomId))
            ->get();

        if ($students->isEmpty()) {
            return $this->emptyResponse($academicYear, $grade, $language, $semester, true);
        }

        if ($scoreFilter !== null) {
            $students = $this->filterByScore($students, $gsIds, $academicYear, $scoreFilter);
            if ($students->isEmpty()) {
                return $this->emptyResponse($academicYear, $grade, $language, $semester, true);
            }
        }

        if ($noteFilter !== null && $noteFilter !== '') {
            $students = $this->filterByNote($students, $noteFilter);
            if ($students->isEmpty()) {
                return $this->emptyResponse($academicYear, $grade, $language, $semester, true);
            }
        }

        $studentIds = $students->pluck('id');

        $firstRound = DB::table('marks')
            ->whereIn('student_id', $studentIds)
            ->whereIn('grade_subject_id', $gsIds)
            ->whereIn('component_id', $workComponentIds)
            ->where('academic_year', $academicYear)
            ->where('round', 'first')
            ->select('student_id', 'grade_subject_id', 'component_id', DB::raw('COALESCE(SUM(marks), 0) as total'))
            ->groupBy('student_id', 'grade_subject_id', 'component_id')
            ->get();

        $secondRound = DB::table('marks')
            ->whereIn('student_id', $studentIds)
            ->whereIn('grade_subject_id', $gsIds)
            ->where('academic_year', $academicYear)
            ->where('round', 'second')
            ->whereIn('component_id', $workComponentIds)
            ->select('student_id', 'grade_subject_id')
            ->distinct()
            ->get()
            ->groupBy('student_id')
            ->map(fn ($group) => $group->pluck('grade_subject_id'));

        $passedSecondRound = PromotionBatchStudent::whereIn('student_id', $studentIds)
            ->where('decision', 'دور_ثاني')
            ->where('second_round_passed', true)
            ->whereHas('batch', fn ($q) => $q->where('from_academic_year', $academicYear))
            ->where('rolled_back', false)
            ->pluck('student_id')
            ->toArray();

        $firstRoundByStudent = $firstRound->groupBy('student_id')
            ->map(fn ($group) => $group->groupBy('grade_subject_id')
                ->map(fn ($byGS) => $byGS->keyBy('component_id')->map(fn ($r) => (float) $r->total)));

        $seatNumbers = $this->seatAssignmentsFor($studentIds, $academicYear, $semester);

        $sorted = $students->sortBy(function (Student $s) use ($seatNumbers, $sorting) {
            $seat = $seatNumbers->get($s->id)?->assigned_number ?? PHP_INT_MAX;
            $genderWeight = match (true) {
                $sorting === 'maleFirst' => $s->gender === 'male' ? 0 : 1,
                $sorting === 'femaleFirst' => $s->gender === 'female' ? 0 : 1,
                default => 0,
            };

            return [$genderWeight, $seat];
        })->values();

        $studentRows = $sorted->map(function (Student $s) use ($subjectList, $firstRoundByStudent, $secondRound, $passedSecondRound, $gradeSubjects, $seatNumbers) {
            $studentMarks = $firstRoundByStudent->get($s->id, collect());
            $secondRoundGS = $secondRound->get($s->id, collect());

            $marks = collect();
            foreach ($subjectList as $subj) {
                $gs = $gradeSubjects->firstWhere('id', $subj['id']);
                $minMarks = $gs?->min_marks ?? 0;
                $maxMarks = $subj['max'];
                $components = $subj['components'] ?? [];

                $subjectMarks = $studentMarks->get($subj['id'], collect());
                $hasSecond = $secondRoundGS->contains($subj['id']);
                $hasAnyMark = $subjectMarks->isNotEmpty() || $hasSecond;

                if (!$hasAnyMark) {
                    foreach ($components as $comp) {
                        $marks->push([
                            'value' => null,
                            'display' => '—',
                            'color' => '#7f8c8d',
                            'color_name' => $this->markColorName('#7f8c8d'),
                            'component_id' => $comp['id'] ?? null,
                            'component_name' => $comp['name'] ?? $subj['name'],
                            'component_max' => (float) ($comp['marks'] ?? 0),
                        ]);
                    }
                    continue;
                }

                $rawComponents = [];
                foreach ($components as $comp) {
                    $compRaw = (float) ($subjectMarks->get($comp['id']) ?? 0);
                    $rawComponents[] = [
                        'value' => $compRaw,
                        'component_id' => $comp['id'] ?? null,
                        'component_name' => $comp['name'] ?? $subj['name'],
                        'component_max' => (float) ($comp['marks'] ?? 0),
                    ];
                }

                $rawTotal = $gs ? ($gs->calculateStudentSubjectTotal($subjectMarks) ?? 0) : (float) collect($rawComponents)->sum('value');

                $effectiveTotal = $rawTotal;
                if (in_array($s->id, $passedSecondRound) && $hasSecond && $rawTotal < $minMarks) {
                    $effectiveTotal = $minMarks;
                }

                $color = $this->markColor($maxMarks > 0 ? ($effectiveTotal / $maxMarks) * 100 : null);
                $bump = $effectiveTotal - $rawTotal;

                foreach ($rawComponents as $comp) {
                    $compValue = $comp['value'];
                    if ($bump > 0 && $maxMarks > 0) {
                        $compValue += ($comp['component_max'] / $maxMarks) * $bump;
                    }
                    $marks->push([
                        'value' => $compValue,
                        'display' => is_float($compValue) || is_int($compValue) ? round($compValue, 1) : $compValue,
                        'color' => $color,
                        'color_name' => $this->markColorName($color),
                        'component_id' => $comp['component_id'],
                        'component_name' => $comp['component_name'],
                        'component_max' => $comp['component_max'],
                    ]);
                }
            }

            return [
                'id' => $s->id,
                'name' => $s->full_name,
                'seat_number' => $seatNumbers->get($s->id)?->assigned_number,
                'classroom_name' => $s->classroom?->name,
                'marks' => $marks,
            ];
        });

        return [
            'academic_year' => $academicYear,
            'grade_name' => Grade::where('grade', $grade)->value('name'),
            'grade' => $grade,
            'language' => $language,
            'semester' => $semester,
            'subjects' => $subjectList,
            'students' => $studentRows,
            'totals' => [
                'students_count' => $sorted->count(),
                'subjects_count' => $subjectList->count(),
                'columns_count' => collect($subjectList)->sum(fn ($s) => count($s['components'])) + 3,
            ],
        ];
    }

    public function getClassroomStatisticsData(string $academicYear, ?int $grade, string $language, string $semester): array
    {
        // When a specific grade is provided, return single-grade data as before
        if ($grade !== null) {
            return $this->getSingleGradeClassroomStatisticsData($academicYear, $grade, $language, $semester);
        }

        // When no grade is specified, iterate over all grades that have classrooms
        $availableGrades = Classroom::where('academic_year', $academicYear)
            ->where('language', $language)
            ->distinct()
            ->pluck('grade')
            ->sort()
            ->values();

        if ($availableGrades->isEmpty()) {
            return [
                'academic_year' => $academicYear,
                'language' => $language,
                'semester' => $semester,
                'grades' => [],
            ];
        }

        $gradesData = [];
        foreach ($availableGrades as $g) {
            $gradeResult = $this->getSingleGradeClassroomStatisticsData($academicYear, $g, $language, $semester);
            // Only include grades that have data
            if (!empty($gradeResult['classrooms']) && $gradeResult['classrooms']->count() > 0) {
                $gradesData[] = $gradeResult;
            }
        }

        return [
            'academic_year' => $academicYear,
            'language' => $language,
            'semester' => $semester,
            'grades' => $gradesData,
        ];
    }

    private function getSingleGradeClassroomStatisticsData(string $academicYear, int $grade, string $language, string $semester): array
    {
        $gradeSubjects = GradeSubject::with('subject')
            ->whereHas('grade', fn ($q) => $q->where('grade', $grade))
            ->where('language', $language)
            ->whereIn('semester', GradingComponentService::semesterQueryValues($semester))
            ->get();

        if ($gradeSubjects->isEmpty()) {
            return $this->emptyClassroomStatsResponse($academicYear, $grade, $language, $semester);
        }

        $gsIds = $gradeSubjects->pluck('id');

        $subjectList = $gradeSubjects->map(fn ($gs) => [
            'id' => $gs->id,
            'name' => $gs->subject?->name,
            'max' => (float) $gs->total_marks,
            'min_marks' => (float) ($gs->min_marks ?? 0),
        ])->values();

        $classrooms = Classroom::where('grade', $grade)
            ->where('language', $language)
            ->where('academic_year', $academicYear)
            ->orderBy('name')
            ->get();

        if ($classrooms->isEmpty()) {
            return $this->emptyClassroomStatsResponse($academicYear, $grade, $language, $semester);
        }

        $students = Student::with(['classroom', 'parents'])
            ->whereIn('classroom_id', $classrooms->pluck('id'))
            ->where('grade', $grade)
            ->where('language', $language)
            ->where(fn ($q) => $q->whereNull('withdrawn')->orWhere('withdrawn', false))
            ->where(fn ($q) => $q->where('status', '!=', 'متخرج')->orWhereNull('status'))
            ->get();

        if ($students->isEmpty()) {
            return $this->emptyClassroomStatsResponse($academicYear, $grade, $language, $semester);
        }

        $studentIds = $students->pluck('id');

        $firstRound = DB::table('marks')
            ->whereIn('student_id', $studentIds)
            ->whereIn('grade_subject_id', $gsIds)
            ->where('academic_year', $academicYear)
            ->where('round', 'first')
            ->select('student_id', 'grade_subject_id', 'component_id', DB::raw('COALESCE(SUM(marks), 0) as total'))
            ->groupBy('student_id', 'grade_subject_id', 'component_id')
            ->get();

        $secondRound = DB::table('marks')
            ->whereIn('student_id', $studentIds)
            ->whereIn('grade_subject_id', $gsIds)
            ->where('academic_year', $academicYear)
            ->where('round', 'second')
            ->select('student_id', 'grade_subject_id')
            ->distinct()
            ->get()
            ->groupBy('student_id')
            ->map(fn ($group) => $group->pluck('grade_subject_id'));

        $passedSecondRound = PromotionBatchStudent::whereIn('student_id', $studentIds)
            ->where('decision', 'دور_ثاني')
            ->where('second_round_passed', true)
            ->whereHas('batch', fn ($q) => $q->where('from_academic_year', $academicYear))
            ->where('rolled_back', false)
            ->pluck('student_id')
            ->toArray();

        $componentMarksByStudent = $firstRound->groupBy('student_id')
            ->map(fn ($group) => $group->groupBy('grade_subject_id')
                ->map(fn ($byGS) => $byGS->keyBy('component_id')->map(fn ($r) => (float) $r->total)));

        $firstRoundByStudent = $componentMarksByStudent
            ->map(fn ($byStudent) => $byStudent->map(function ($componentMarks, $gsId) use ($gradeSubjects) {
                $gs = $gradeSubjects->firstWhere('id', $gsId);
                return $gs ? $gs->calculateStudentSubjectTotal($componentMarks) : (float) $componentMarks->sum();
            }));

        $studentsByClassroom = $students->groupBy('classroom_id');

        $classroomRows = $classrooms->map(function (Classroom $classroom) use ($studentsByClassroom, $subjectList, $gradeSubjects, $firstRoundByStudent, $componentMarksByStudent, $secondRound, $passedSecondRound) {
            $classroomStudents = $studentsByClassroom->get($classroom->id, collect());
            $totalStudents = $classroomStudents->count();

            $subjectStats = $subjectList->map(function ($subj) use ($classroomStudents, $gradeSubjects, $firstRoundByStudent, $componentMarksByStudent, $secondRound, $passedSecondRound) {
                $attempted = 0;
                $succeeded = 0;
                $minMarks = $subj['min_marks'];
                $gs = $gradeSubjects->firstWhere('id', $subj['id']);

                foreach ($classroomStudents as $student) {
                    $studentTotal = $firstRoundByStudent->get($student->id)?->get($subj['id']);
                    $hasAnyMark = $studentTotal !== null;
                    $hasSecond = $secondRound->get($student->id, collect())->contains($subj['id']);

                    if (!$hasAnyMark && !$hasSecond) {
                        continue;
                    }

                    $attempted++;
                    $effective = $hasAnyMark ? $studentTotal : 0;
                    $passedSecond = in_array($student->id, $passedSecondRound);
                    if ($passedSecond && $hasSecond && $effective < $minMarks) {
                        $effective = $minMarks;
                    }

                    $compMarks = $componentMarksByStudent->get($student->id)?->get($subj['id'], collect())->all() ?? [];
                    $finalScore = $gs ? $gs->getFinalExamScore($compMarks) : 0.0;
                    $finalPassed = ($passedSecond && $hasSecond) || ($gs ? $gs->passedFinalGate($finalScore) : true);

                    if ($effective >= $minMarks && $finalPassed) {
                        $succeeded++;
                    }
                }

                return [
                    'subject_id' => $subj['id'],
                    'attempted' => $attempted,
                    'succeeded' => $succeeded,
                    'percentage' => $attempted > 0 ? round(($succeeded / $attempted) * 100, 1) : 0,
                ];
            })->values();

            return [
                'name' => $classroom->name,
                'total_students' => $totalStudents,
                'subject_stats' => $subjectStats,
            ];
        })->filter(fn ($r) => $r['total_students'] > 0)->values();

        $totalsRow = [
            'name' => 'الجملة',
            'total_students' => $classroomRows->sum('total_students'),
            'subject_stats' => $subjectList->map(function ($subj) use ($classroomRows) {
                $totalAttempted = collect($classroomRows)->sum(fn ($r) => collect($r['subject_stats'])->firstWhere('subject_id', $subj['id'])['attempted'] ?? 0);
                $totalSucceeded = collect($classroomRows)->sum(fn ($r) => collect($r['subject_stats'])->firstWhere('subject_id', $subj['id'])['succeeded'] ?? 0);
                return [
                    'subject_id' => $subj['id'],
                    'attempted' => $totalAttempted,
                    'succeeded' => $totalSucceeded,
                    'percentage' => $totalAttempted > 0 ? round(($totalSucceeded / $totalAttempted) * 100, 1) : 0,
                ];
            })->values(),
        ];

        return [
            'academic_year' => $academicYear,
            'grade_name' => Grade::where('grade', $grade)->value('name'),
            'grade' => $grade,
            'language' => $language,
            'semester' => $semester,
            'subjects' => $subjectList,
            'classrooms' => $classroomRows,
            'totals_row' => $totalsRow,
            'totals' => [
                'classrooms_count' => $classroomRows->count(),
                'subjects_count' => $subjectList->count(),
            ],
        ];
    }

    public function getTopStudentsData(
        string $academicYear,
        string $language,
        string $semester,
        string $level,
        ?int $grade = null,
    ): array {
        $gradeMap = [
            'رياض أطفال' => [1, 2],
            'ابتدائي' => [3, 4, 5, 6, 7, 8],
            'اعدادي' => [9, 10, 11],
        ];

        $gradesInLevel = $gradeMap[$level] ?? [];
        if (empty($gradesInLevel)) {
            return $this->emptyTopResponse($academicYear, $language, $semester, $level);
        }

        if ($grade !== null) {
            $gradesInLevel = in_array($grade, $gradesInLevel) ? [$grade] : [];
        }

        if (empty($gradesInLevel)) {
            return $this->emptyTopResponse($academicYear, $language, $semester, $level);
        }

        $semesterFilter = $semester !== 'both';

        $gradeModels = Grade::whereIn('grade', $gradesInLevel)->get()->keyBy('grade');
        $gradeIds = $gradeModels->pluck('id');

        $gradeSubjects = GradeSubject::with(['subject', 'grade'])
            ->whereIn('grade_id', $gradeIds)
            ->where('language', $language)
            ->where('added_to_total', true)
            ->when($semesterFilter, fn ($q) => $q->whereIn('semester', GradingComponentService::semesterQueryValues($semester)))
            ->get();

        if ($gradeSubjects->isEmpty()) {
            return $this->emptyTopResponse($academicYear, $language, $semester, $level);
        }

        $subjectsByGrade = $gradeSubjects->groupBy(fn ($gs) => $gs->grade->grade);
        $allGSIds = $gradeSubjects->pluck('id');
        $maxScoreByGrade = $subjectsByGrade->map(fn ($group) => (float) $group->sum('total_marks'));

        $students = Student::with(['classroom', 'parents'])
            ->whereIn('grade', $gradesInLevel)
            ->where('language', $language)
            ->where(fn ($q) => $q->whereNull('withdrawn')->orWhere('withdrawn', false))
            ->where(fn ($q) => $q->where('status', '!=', 'متخرج')->orWhereNull('status'))
            ->get();

        if ($students->isEmpty()) {
            return $this->emptyTopResponse($academicYear, $language, $semester, $level);
        }

        $studentIds = $students->pluck('id');

        $marksByStudentRaw = DB::table('marks')
            ->whereIn('student_id', $studentIds)
            ->whereIn('grade_subject_id', $allGSIds)
            ->where('academic_year', $academicYear)
            ->where('round', 'first')
            ->select('student_id', 'grade_subject_id', 'component_id', DB::raw('COALESCE(SUM(marks), 0) as total'))
            ->groupBy('student_id', 'grade_subject_id', 'component_id')
            ->get();

        $marksByStudent = $marksByStudentRaw->groupBy('student_id')
            ->map(function ($studentMarks) use ($gradeSubjects) {
                return (float) $studentMarks->groupBy('grade_subject_id')
                    ->sum(function ($byGS, $gsId) use ($gradeSubjects) {
                        $gs = $gradeSubjects->firstWhere('id', $gsId);
                        $componentMarks = $byGS->keyBy('component_id')->map(fn ($r) => (float) $r->total);
                        return $gs ? ($gs->calculateStudentSubjectTotal($componentMarks) ?? 0) : (float) $componentMarks->sum();
                    });
            });

        $seatNumbers = $this->seatAssignmentsFor($studentIds, $academicYear, $semester);

        $studentsByGrade = $students->groupBy('grade');

        $gradesData = [];
        foreach ($gradesInLevel as $g) {
            $gradeStudents = $studentsByGrade->get($g, collect());
            $maxScore = $maxScoreByGrade->get($g, 0);

            if ($gradeStudents->isEmpty() || $maxScore <= 0) {
                continue;
            }

            $gradeStudentEntries = $gradeStudents->map(function (Student $s) use ($marksByStudent, $seatNumbers) {
                return [
                    'name' => $s->full_name,
                    'seat_number' => $seatNumbers->get($s->id)?->assigned_number,
                    'classroom_name' => $s->classroom?->name,
                    'total_score' => $marksByStudent->get($s->id, 0),
                ];
            })->sortByDesc('total_score')->values();

            $rank = 0;
            $position = 0;
            $previousScore = null;

            $ranked = $gradeStudentEntries->map(function ($entry) use (&$rank, &$position, &$previousScore) {
                $position++;
                $isRepeated = $previousScore !== null && $entry['total_score'] === $previousScore;
                if (!$isRepeated) {
                    $rank = $position;
                }
                $previousScore = $entry['total_score'];

                return array_merge($entry, [
                    'rank' => $rank,
                    'is_repeated' => $isRepeated,
                ]);
            })->take(30);

            if ($ranked->isNotEmpty()) {
                $gradesData[] = [
                    'grade' => $g,
                    'grade_name' => $gradeModels->get($g)?->name,
                    'max_score' => $maxScore,
                    'students' => $ranked->toArray(),
                ];
            }
        }

        return [
            'academic_year' => $academicYear,
            'language' => $language,
            'semester' => $semester,
            'level' => $level,
            'grades' => $gradesData,
        ];
    }

    private function emptyClassroomStatsResponse(string $academicYear, int $grade, string $language, string $semester): array
    {
        return [
            'academic_year' => $academicYear,
            'grade_name' => Grade::where('grade', $grade)->value('name'),
            'grade' => $grade,
            'language' => $language,
            'semester' => $semester,
            'subjects' => [],
            'classrooms' => [],
            'totals' => [
                'classrooms_count' => 0,
                'subjects_count' => 0,
            ],
        ];
    }

    private function filterByScore(Collection $students, Collection $gsIds, string $academicYear, string $scoreFilter): Collection
    {
        $addedToTotalGS = GradeSubject::whereIn('id', $gsIds)
            ->where('added_to_total', true)
            ->get();

        if ($addedToTotalGS->isEmpty()) {
            return $students;
        }

        $addedToTotalIds = $addedToTotalGS->pluck('id');
        $maxTotal = (float) $addedToTotalGS->sum('total_marks');

        if ($maxTotal <= 0) {
            return $students;
        }

        $studentIds = $students->pluck('id');

        $totalsRaw = DB::table('marks')
            ->whereIn('student_id', $studentIds)
            ->whereIn('grade_subject_id', $addedToTotalIds)
            ->where('academic_year', $academicYear)
            ->where('round', 'first')
            ->select('student_id', 'grade_subject_id', 'component_id', DB::raw('COALESCE(SUM(marks), 0) as total'))
            ->groupBy('student_id', 'grade_subject_id', 'component_id')
            ->get();

        $totals = $totalsRaw->groupBy('student_id')
            ->map(function ($studentMarks) use ($addedToTotalGS) {
                return (float) $studentMarks->groupBy('grade_subject_id')
                    ->sum(function ($byGS, $gsId) use ($addedToTotalGS) {
                        $gs = $addedToTotalGS->firstWhere('id', $gsId);
                        $componentMarks = $byGS->keyBy('component_id')->map(fn ($r) => (float) $r->total);
                        return $gs ? ($gs->calculateStudentSubjectTotal($componentMarks) ?? 0) : (float) $componentMarks->sum();
                    });
            });

        return $students->filter(function (Student $s) use ($totals, $maxTotal, $scoreFilter) {
            $pct = $maxTotal > 0 ? ($totals->get($s->id, 0) / $maxTotal) * 100 : 0;
            return match ($scoreFilter) {
                '85+'      => $pct >= 85,
                '65+'      => $pct >= 65,
                '50+'      => $pct >= 50,
                'below_50' => $pct < 50,
                default    => true,
            };
        })->values();
    }

    private function filterByNote(Collection $students, string $noteFilter): Collection
    {
        return $students->filter(function (Student $s) use ($noteFilter) {
            if ($noteFilter === 'لا يوجد') {
                return empty($s->note);
            }
            return $s->note === $noteFilter;
        })->values();
    }

    private function markColor(?float $pct): string
    {
        if ($pct === null) return '#7f8c8d';
        return match (true) {
            $pct >= 85 => '#3498db',
            $pct >= 65 => '#2ecc71',
            $pct >= 50 => '#f39c12',
            default    => '#e74c3c',
        };
    }

    private function markColorName(string $color): string
    {
        return match ($color) {
            '#3498db' => 'أزرق',
            '#2ecc71' => 'أخضر',
            '#f39c12' => 'أصفر',
            '#e74c3c' => 'أحمر',
            default => 'رمادي',
        };
    }

    private function gradeLabelFromPct(?float $pct): string
    {
        return match (true) {
            $pct === null => '—',
            $pct >= 85 => 'ممتاز',
            $pct >= 65 => 'جيد جداً',
            $pct >= 50 => 'مقبول',
            default => 'ضعيف',
        };
    }

    private function emptyResponse(string $academicYear, int $grade, string $language, string $semester, bool $detailed = false): array
    {
        return [
            'academic_year' => $academicYear,
            'grade_name' => Grade::where('grade', $grade)->value('name'),
            'grade' => $grade,
            'language' => $language,
            'semester' => $semester,
            'subjects' => [],
            'students' => [],
            'totals' => [
                'students_count' => 0,
                'subjects_count' => 0,
                'columns_count' => 3,
            ],
        ];
    }

    private function emptyTopResponse(string $academicYear, string $language, string $semester, string $level): array
    {
        return [
            'academic_year' => $academicYear,
            'language' => $language,
            'semester' => $semester,
            'level' => $level,
            'grades' => [],
        ];
    }
}
