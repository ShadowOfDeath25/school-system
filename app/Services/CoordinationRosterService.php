<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\Grade;
use App\Models\Student;
use App\Services\Concerns\FiltersRosterStudents;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class CoordinationRosterService
{
    use FiltersRosterStudents;

    /**
     * Get students grouped by level and grade for the coordination roster report.
     *
     * @return Collection<int, array{
     *     level: string,
     *     grade: int,
     *     ordinal_grade: string,
     *     grade_label: string,
     *     students: Collection<int, array<string, mixed>>
     * }>
     */
    public function getData(
        string $academicYear,
        ?string $language = null,
        ?string $level = null,
        ?int $grade = null,
        ?int $classroomId = null,
        ?string $status = null,
        ?string $religion = null,
        ?string $gender = null,
        ?string $noteFilter = null,
        ?string $sorting = null,
    ): Collection {
        $startYear = academicYearStartYear($academicYear);
        $referenceDate = Carbon::create($startYear, 10, 1);

        $query = Student::query()
            ->with('classroom:id,name,level,grade,language,academic_year')
            ->whereHas('classroom', function ($q) use ($academicYear, $language, $level, $grade, $classroomId) {
                $q->where('academic_year', $academicYear)
                    ->when($language, fn ($sub) => $sub->where('language', $language))
                    ->when($level, fn ($sub) => $sub->where('level', $level))
                    ->when($grade, fn ($sub) => $sub->where('grade', $grade))
                    ->when($classroomId, fn ($sub) => $sub->where('id', $classroomId));
            });

        $this->applyStudentFilters($query, $status, $religion, $gender, $noteFilter, $sorting);

        $students = $query->get();

        $levelPriority = [
            'رياض أطفال' => 1,
            'ابتدائي' => 2,
            'اعدادي' => 3,
        ];

        return $students
            ->groupBy(fn (Student $student) => ($student->classroom?->level ?? $student->level).'|'.($student->classroom?->grade ?? $student->grade))
            ->sortBy(function (Collection $group) use ($levelPriority) {
                /** @var Student $first */
                $first = $group->first();
                $groupLevel = $first->classroom?->level ?? $first->level;
                $groupGrade = (int) ($first->classroom?->grade ?? $first->grade);

                return sprintf('%02d-%02d', $levelPriority[$groupLevel] ?? 99, $groupGrade);
            })
            ->values()
            ->map(function (Collection $group) use ($referenceDate) {
                /** @var Student $first */
                $first = $group->first();
                $groupLevel = (string) ($first->classroom?->level ?? $first->level);
                $groupGrade = (int) ($first->classroom?->grade ?? $first->grade);
                $gradeEnum = Grade::tryFrom($groupGrade);

                $formattedStudents = $group->values()->map(function (Student $student) use ($referenceDate) {
                    $birthDate = $student->birth_date ? Carbon::parse($student->birth_date) : null;
                    $ageDiff = ($birthDate && $birthDate->lte($referenceDate)) ? $referenceDate->diff($birthDate) : null;

                    return [
                        'id' => $student->id,
                        'name_in_arabic' => $student->full_name,
                        'birth_day' => $birthDate?->day ?? '—',
                        'birth_month' => $birthDate?->month ?? '—',
                        'birth_year' => $birthDate?->year ?? '—',
                        'age_days' => $ageDiff ? $ageDiff->d : '—',
                        'age_months' => $ageDiff ? $ageDiff->m : '—',
                        'age_years' => $ageDiff ? $ageDiff->y : '—',
                        'nationality' => $student->nationality ?: '—',
                        'religion' => $student->religion ?: '—',
                        'gender' => $student->gender === 'male' ? 'ذكر' : ($student->gender === 'female' ? 'أنثى' : ($student->gender ?: '—')),
                        'status' => $student->status ?: '—',
                        'address' => $student->birth_address ?: '—',
                        'nid' => $student->nid ?: '—',
                        'guardian_phone' => $student->parentPhonesDisplay(),
                    ];
                });

                return [
                    'level' => $groupLevel,
                    'grade' => $groupGrade,
                    'ordinal_grade' => $gradeEnum?->ordinalLabel() ?? (string) $groupGrade,
                    'grade_label' => $gradeEnum?->label() ?? (string) $groupGrade,
                    'students' => $formattedStudents,
                ];
            });
    }
}
