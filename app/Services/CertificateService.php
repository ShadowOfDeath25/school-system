<?php

namespace App\Services;

use App\Enums\Semester;
use App\Models\Grade;
use App\Models\GradeSubject;
use App\Models\PromotionBatch;
use App\Models\PromotionBatchStudent;
use App\Models\Student;
use App\Models\StudentSeatAssignment;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class CertificateService
{
    public function getCertificatesData(array $filters): array
    {
        $semester = $filters['semester'] ?? 'both';
        $componentName = $filters['component_name'] ?? null;

        if ($batchId = $filters['promotion_batch_id'] ?? null) {
            $batch = PromotionBatch::with('batchStudents')->findOrFail($batchId);
            $academicYear = $batch->from_academic_year;

            $studentRows = $batch->batchStudents
                ->filter(fn ($bs) => !$bs->rolled_back)
                ->map(fn ($batchStudent) => $this->getStudentCertificateDataFromBatch($batchStudent, $academicYear, $semester, $componentName))
                ->filter()
                ->values();

            return ['students' => $studentRows->all()];
        }

        $academicYear = $filters['academic_year'];

        $query = Student::query()
            ->with(['classroom', 'parents'])
            ->where(fn ($q) => $q->whereNull('withdrawn')->orWhere('withdrawn', false));

        if ($studentId = $filters['student_id'] ?? null) {
            $query->where('id', $studentId);
        }
        if ($grade = $filters['grade'] ?? null) {
            $query->where('grade', $grade);
        }
        if ($language = $filters['language'] ?? null) {
            $query->where('language', $language);
        }
        if ($level = $filters['level'] ?? null) {
            $query->where('level', $level);
        }
        if ($classroomId = $filters['classroom_id'] ?? null) {
            $query->where('classroom_id', $classroomId);
        }

        $students = $query->get();

        if ($students->isEmpty()) {
            return ['students' => []];
        }

        $studentRows = $students->map(fn (Student $student) => $this->getStudentCertificateData($student, $academicYear, $semester, $componentName))
            ->filter()
            ->values();

        return ['students' => $studentRows->all()];
    }

    public function getStudentCertificateData(
        Student $student,
        string $academicYear,
        string $semester = 'both',
        ?string $componentName = null,
        ?Collection $componentMarksByGSId = null,
    ): ?array {
        $gradeSubjects = GradeSubject::with('subject')
            ->whereHas('grade', fn ($q) => $q->where('grade', $student->grade))
            ->where('language', $student->language)
            ->when($semester !== 'both', fn ($q) => $q->whereIn('semester', array_merge(GradingComponentService::semesterQueryValues($semester), ['طوال العام'])))
            ->get();

        if ($componentName) {
            $gradeSubjects = $gradeSubjects->filter(function (GradeSubject $gs) use ($componentName) {
                return collect($gs->components ?? [])->contains(fn ($c) => ($c['name'] ?? '') === $componentName);
            })->values();
        }

        if ($gradeSubjects->isEmpty()) {
            return null;
        }

        $componentMap = null;
        if ($componentName) {
            $componentMap = $gradeSubjects->mapWithKeys(function (GradeSubject $gs) use ($componentName) {
                $comp = collect($gs->components ?? [])->firstWhere('name', $componentName);
                return [$gs->id => $comp];
            });
        }

        $targetSemester = $semester === 'both' ? Semester::YearLong : Semester::normalize($semester);
        $seatAssignment = StudentSeatAssignment::forScope($academicYear, $targetSemester)
            ->where('student_id', $student->id)
            ->first();

        $gsIds = $gradeSubjects->pluck('id');

        $firstRoundRaw = DB::table('marks')
            ->where('student_id', $student->id)
            ->whereIn('grade_subject_id', $gsIds)
            ->where('academic_year', $academicYear)
            ->where('round', 'first')
            ->when($semester !== 'both', fn ($q) => $q->whereIn('semester', GradingComponentService::semesterQueryValues($semester)))
            ->when($componentMap, function ($q) use ($componentMap) {
                $validComponentIds = $componentMap->pluck('id')->unique()->values()->all();
                $q->whereIn('component_id', $validComponentIds);
            })
            ->select('grade_subject_id', 'semester', 'component_id', DB::raw('COALESCE(SUM(marks), 0) as total'))
            ->groupBy('grade_subject_id', 'semester', 'component_id')
            ->get();

        $firstRoundMarks = $firstRoundRaw->groupBy(fn ($r) => $r->grade_subject_id . '|' . GradingComponentService::normalizeSemester($r->semester))
            ->map(function ($group, $key) use ($gradeSubjects) {
                [$gsId] = explode('|', $key);
                $gs = $gradeSubjects->firstWhere('id', (int) $gsId);
                $componentMarks = $group->keyBy('component_id')->map(fn ($r) => (float) $r->total);
                return $gs ? $gs->calculateStudentSubjectTotal($componentMarks) : (float) $componentMarks->sum();
            });

        $componentMarksByGSId ??= $firstRoundRaw
            ->groupBy('grade_subject_id')
            ->map(fn ($group) => $group
                ->groupBy('component_id')
                ->map(fn ($rows) => (float) $rows->sum('total'))
                ->all());

        $secondRoundGS = DB::table('marks')
            ->where('student_id', $student->id)
            ->whereIn('grade_subject_id', $gsIds)
            ->where('academic_year', $academicYear)
            ->where('round', 'second')
            ->when($componentMap, function ($q) use ($componentMap) {
                $validComponentIds = $componentMap->pluck('id')->unique()->values()->all();
                $q->whereIn('component_id', $validComponentIds);
            })
            ->select('grade_subject_id')
            ->distinct()
            ->get()
            ->pluck('grade_subject_id');

        $passedSecondRound = PromotionBatchStudent::where('student_id', $student->id)
            ->where('decision', 'دور_ثاني')
            ->where('second_round_passed', true)
            ->whereHas('batch', fn ($q) => $q->where('from_academic_year', $academicYear))
            ->where('rolled_back', false)
            ->exists();

        if ($semester === 'both') {
            $subjects = $gradeSubjects->map(function (GradeSubject $gs) use ($firstRoundMarks, $secondRoundGS, $passedSecondRound, $componentMap, $componentMarksByGSId) {
                $compMarks = $componentMap ? (float) ($componentMap[$gs->id]['marks'] ?? 0) : null;
                $gsCompMarks = $componentMarksByGSId->get($gs->id, []);
                $firstData = $this->computeSubjectData($gs, $firstRoundMarks, $secondRoundGS, $passedSecondRound, 'الأول', $compMarks, $gsCompMarks);
                $secondData = $this->computeSubjectData($gs, $firstRoundMarks, $secondRoundGS, $passedSecondRound, 'الثاني', $compMarks, $gsCompMarks);

                $hasFirst = $firstData['marks'] !== null;
                $hasSecond = $secondData['marks'] !== null;

                // Whole-year subjects have components split across semesters,
                // so per-semester max/min is half of the total (gate applies only to combined whole-year result).
                $isWholeYear = Semester::normalize($gs->semester) === Semester::YearLong;
                $firstMax = $isWholeYear ? $firstData['max'] / 2 : $firstData['max'];
                $secondMax = $isWholeYear ? $secondData['max'] / 2 : $secondData['max'];
                $firstMin = $isWholeYear ? $firstData['min'] / 2 : $firstData['min'];
                $secondMin = $isWholeYear ? $secondData['min'] / 2 : $secondData['min'];

                if ($isWholeYear) {
                    if ($hasFirst) {
                        $firstPct = $firstMax > 0 ? (($firstData['marks'] ?? 0) / $firstMax) * 100 : null;
                        $firstData['color'] = $this->markColor($firstPct);
                        $firstData['color_name'] = $this->markColorName($firstData['color']);
                        $firstData['grade_label'] = $this->gradeLabelFromPct($firstPct);
                        $firstData['passed'] = ($firstData['marks'] ?? 0) >= $firstMin;
                    }
                    if ($hasSecond) {
                        $secondPct = $secondMax > 0 ? (($secondData['marks'] ?? 0) / $secondMax) * 100 : null;
                        $secondData['color'] = $this->markColor($secondPct);
                        $secondData['color_name'] = $this->markColorName($secondData['color']);
                        $secondData['grade_label'] = $this->gradeLabelFromPct($secondPct);
                        $secondData['passed'] = ($secondData['marks'] ?? 0) >= $secondMin;
                    }
                }

                if ($hasFirst && $hasSecond) {
                    $combinedMax = $firstMax + $secondMax;
                    $combinedMin = $firstMin + $secondMin;
                    $combinedMarks = ((float) ($firstData['marks'] ?? 0)) + ((float) ($secondData['marks'] ?? 0));
                } elseif ($hasFirst) {
                    $combinedMax = $firstMax;
                    $combinedMin = $firstMin;
                    $combinedMarks = $firstData['marks'];
                } elseif ($hasSecond) {
                    $combinedMax = $secondMax;
                    $combinedMin = $secondMin;
                    $combinedMarks = $secondData['marks'];
                } else {
                    $combinedMax = $firstMax;
                    $combinedMin = $firstMin;
                    $combinedMarks = null;
                }

                $pct = $combinedMax > 0 && $combinedMarks !== null ? ($combinedMarks / $combinedMax) * 100 : null;
                $color = $this->markColor($pct);
                $minThreshold = $combinedMax > 0 ? min($combinedMin, $combinedMax) : $combinedMin;
                $totalPassed = $combinedMarks !== null && $combinedMarks >= $minThreshold;
                $hasSecondRound = $secondRoundGS->contains($gs->id);
                $applyCombinedFinalGate = $compMarks === null && (! $isWholeYear || ($hasFirst && $hasSecond));

                if ($applyCombinedFinalGate) {
                    $finalScore = $gs->getFinalExamScore($gsCompMarks);
                    $finalPassed = ($passedSecondRound && $hasSecondRound) || $gs->passedFinalGate($finalScore);
                } else {
                    $finalPassed = true;
                }

                $passed = $totalPassed && $finalPassed;
                $gradeLabel = ($totalPassed && ! $finalPassed)
                    ? 'راسب في الامتحان النهائي'
                    : $this->gradeLabelFromPct($pct);

                $emptySub = ['max' => 0, 'min' => 0, 'marks' => null, 'color' => '#999', 'color_name' => 'رمادي', 'grade_label' => '—', 'passed' => false];
                $firstSub = $hasFirst ? array_merge($firstData, ['max' => $firstMax, 'min' => $firstMin]) : $emptySub;
                $secondSub = $hasSecond ? array_merge($secondData, ['max' => $secondMax, 'min' => $secondMin]) : $emptySub;

                return [
                    'name' => $gs->subject?->name,
                    'max' => $combinedMax,
                    'min' => $combinedMin,
                    'marks' => $combinedMarks,
                    'color' => $color,
                    'color_name' => $this->markColorName($color),
                    'grade_label' => $gradeLabel,
                    'passed' => $passed,
                    'added_to_total' => $gs->added_to_total,
                    'first' => $firstSub,
                    'second' => $secondSub,
                    'has_first' => $hasFirst,
                    'has_second' => $hasSecond,
                ];
            });
        } else {
            $subjects = $gradeSubjects->map(function (GradeSubject $gs) use ($firstRoundMarks, $secondRoundGS, $passedSecondRound, $semester, $componentMap, $componentMarksByGSId) {
                $compMarks = $componentMap ? (float) ($componentMap[$gs->id]['marks'] ?? 0) : null;
                $gsCompMarks = $componentMarksByGSId->get($gs->id, []);
                return $this->computeSubjectData($gs, $firstRoundMarks, $secondRoundGS, $passedSecondRound, $semester, $compMarks, $gsCompMarks) + [
                    'name' => $gs->subject?->name,
                    'added_to_total' => $gs->added_to_total,
                ];
            });
        }

        if ($componentName) {
            $category = null;
        } else {
            $category = $this->determineCategory($student, $subjects, $academicYear);
        }

        $totalMax = $subjects->where('added_to_total', true)->sum('max');
        $totalMin = $componentName ? 0 : $subjects->where('added_to_total', true)->sum('min');
        $totalMarks = $subjects->where('added_to_total', true)->sum(fn ($s) => (float) ($s['marks'] ?? 0));
        $totalColor = $this->markColor($totalMax > 0 ? ($totalMarks / $totalMax) * 100 : null);

        return [
            'id' => $student->id,
            'name' => $student->full_name,
            'grade' => $student->grade,
            'grade_name' => Grade::where('grade', $student->grade)->value('name'),
            'language' => $student->language,
            'classroom_name' => $student->classroom?->name,
            'seat_number' => $seatAssignment?->assigned_number,
            'academic_year' => $academicYear,
            'subjects' => $subjects->values()->all(),
            'total_max' => $totalMax,
            'total_min' => $totalMin,
            'total_marks' => $totalMarks,
            'total_color' => $totalColor,
            'total_color_name' => $this->markColorName($totalColor),
            'grade_label' => $this->calculateGradeLabel($totalMarks, $totalMax),
            'category' => $category,
            'category_text' => $category ? $this->getCategoryText($category, $student->grade) : null,
            'component_name' => $componentName,
        ];
    }

    public function getStudentCertificateDataFromBatch(PromotionBatchStudent $batchStudent, string $academicYear, string $semester, ?string $componentName = null): ?array
    {
        $student = Student::find($batchStudent->student_id);
        if (!$student) return null;

        $data = $this->getStudentCertificateData($student, $academicYear, $semester, $componentName);
        if (!$data) return null;

        $fromGrade = (int) $batchStudent->from_grade;
        $category = $this->mapBatchDecision($batchStudent);

        $data['grade'] = $fromGrade;
        $data['grade_name'] = Grade::where('grade', $fromGrade)->value('name');
        $data['category'] = $category;
        $data['category_text'] = $this->getCategoryText($category, $fromGrade);

        return $data;
    }

    private function mapBatchDecision(PromotionBatchStudent $batchStudent): string
    {
        return match ($batchStudent->decision) {
            'promoted' => 'passed',
            'graduated' => 'graduated',
            'repeated' => 'repeat',
            'دور_ثاني' => match ($batchStudent->second_round_passed) {
                true => 'second_round_passed',
                false => 'second_round_failed',
                default => 'دور_ثاني_eligible',
            },
            default => 'repeat',
        };
    }

    private function computeSubjectData(
        GradeSubject $gs,
        Collection $firstRoundMarks,
        Collection $secondRoundGS,
        bool $passedSecondRound,
        string $semester,
        ?float $componentMarks = null,
        array $gsComponentMarks = [],
    ): array {
        $key = $gs->id . '|' . $semester;
        $firstTotal = (float) ($firstRoundMarks->get($key, 0));
        $hasAnyMark = $firstRoundMarks->has($key);
        $isWholeYear = filled($gs->semester) && Semester::normalize($gs->semester) === Semester::YearLong;
        $subjectMatchesSemester = ! filled($gs->semester) || $isWholeYear || Semester::normalize($gs->semester) === Semester::normalize($semester);
        $hasSecond = $subjectMatchesSemester && $secondRoundGS->contains($gs->id);
        $maxMarks = $componentMarks !== null ? $componentMarks : (float) $gs->total_marks;
        $minMarks = $componentMarks !== null ? 0 : (float) $gs->min_marks;
        $applyFinalGate = $componentMarks === null && ! $isWholeYear;

        if (!$hasAnyMark && !$hasSecond) {
            $effective = null;
            $totalPassed = false;
            $finalPassed = true;
            $passed = false;
        } else {
            $effective = $firstTotal;
            $round2Min = $isWholeYear ? $minMarks / 2 : $minMarks;
            if ($passedSecondRound && $hasSecond && $firstTotal < $round2Min) {
                $effective = $round2Min;
            }
            $minThreshold = $maxMarks > 0 ? min($minMarks, $maxMarks) : $minMarks;
            $totalPassed = $effective >= $minThreshold;

            if ($applyFinalGate) {
                $finalScore = $gs->getFinalExamScore($gsComponentMarks);
                $finalPassed = ($passedSecondRound && $hasSecond) || $gs->passedFinalGate($finalScore);
            } else {
                $finalPassed = true;
            }

            $passed = $totalPassed && $finalPassed;
        }

        $pct = ($maxMarks > 0 && $effective !== null) ? ($effective / $maxMarks) * 100 : null;
        $color = $this->markColor($pct);
        $gradeLabel = ($totalPassed && ! $finalPassed)
            ? 'راسب في الامتحان النهائي'
            : $this->gradeLabelFromPct($pct);

        return [
            'max' => $maxMarks,
            'min' => $minMarks,
            'marks' => $effective,
            'color' => $color,
            'color_name' => $this->markColorName($color),
            'grade_label' => $gradeLabel,
            'passed' => $passed,
        ];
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

    private function markColor(?float $pct): string
    {
        return match (true) {
            $pct === null => '#999',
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

    private function calculateGradeLabel(float $totalMarks, float $totalMax): string
    {
        if ($totalMax <= 0) return '—';
        $pct = ($totalMarks / $totalMax) * 100;
        return match (true) {
            $pct >= 85 => 'ممتاز',
            $pct >= 65 => 'جيد جداً',
            $pct >= 50 => 'مقبول',
            default    => 'ضعيف',
        };
    }

    private function determineCategory(Student $student, Collection $subjects, string $academicYear): string
    {
        $batchRecord = PromotionBatchStudent::where('student_id', $student->id)
            ->whereHas('batch', fn ($q) => $q->where('from_academic_year', $academicYear))
            ->where('rolled_back', false)
            ->first();

        if ($batchRecord) {
            if ($batchRecord->decision === 'promoted') return 'passed';
            if ($batchRecord->decision === 'graduated') return 'graduated';
            if ($batchRecord->decision === 'repeated') return 'repeat';
            if ($batchRecord->decision === 'دور_ثاني') {
                if ($batchRecord->second_round_passed === true) return 'second_round_passed';
                if ($batchRecord->second_round_passed === false) return 'second_round_failed';
                return 'دور_ثاني_eligible';
            }
        }

        $failedCount = $subjects->where('passed', false)->count();

        if ($student->grade === 11 && $failedCount === 0) return 'graduated';
        if ($failedCount === 0) return 'passed';
        if ($failedCount <= 2) return 'دور_ثاني_eligible';
        return 'repeat';
    }

    private function getCategoryText(string $category, int $grade): string
    {
        $nextGradeName = Grade::where('grade', $grade + 1)->value('name');

        return match ($category) {
            'passed' => "ناجح و منقول للصف {$nextGradeName}",
            'graduated' => 'متخرج - ألف مبروك',
            'repeat' => 'يعيد السنة الدراسية',
            'دور_ثاني_eligible' => 'مؤهل لدور ثاني',
            'second_round_passed' => "نجاح دور ثاني - منقول للصف {$nextGradeName}",
            'second_round_failed' => 'رسوب دور ثاني - يعيد السنة الدراسية',
            default => '',
        };
    }
}
