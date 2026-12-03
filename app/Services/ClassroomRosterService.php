<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\Grade;
use App\Models\Classroom;
use App\Models\Student;
use App\Services\Concerns\FiltersRosterStudents;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

class ClassroomRosterService
{
    use FiltersRosterStudents;

    /**
     * Get classrooms with their students formatted for roster reporting.
     *
     * @return Collection<int, array{
     *     classroom: Classroom,
     *     ordinal_grade: string,
     *     grade_label: string,
     *     students: Collection<int, array<string, mixed>>,
     *     students_count: int,
     *     male_count: int,
     *     female_count: int,
     *     muslim_count: int,
     *     christian_count: int,
     *     male_muslim_count: int,
     *     female_muslim_count: int,
     *     male_christian_count: int,
     *     female_christian_count: int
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

        $classroomQuery = Classroom::query()
            ->where('academic_year', $academicYear)
            ->when($language, fn ($q) => $q->where('language', $language))
            ->when($level, fn ($q) => $q->where('level', $level))
            ->when($grade, fn ($q) => $q->where('grade', $grade))
            ->when($classroomId, fn ($q) => $q->where('id', $classroomId))
            ->orderByRaw($this->levelOrderSql())
            ->orderByRaw('CAST(grade AS UNSIGNED)')
            ->orderBy('class_number');

        $classroomQuery->with(['students' => function (HasMany $query) use ($status, $religion, $gender, $noteFilter, $sorting) {
            $this->applyStudentFilters($query, $status, $religion, $gender, $noteFilter, $sorting);
        }]);

        $classrooms = $classroomQuery->get();

        return $classrooms->map(function (Classroom $classroom) use ($referenceDate) {
            $formattedStudents = $classroom->students->map(function (Student $student) use ($referenceDate) {
                $birthDate = $student->birth_date ? Carbon::parse($student->birth_date) : null;
                $ageDiff = $birthDate ? $referenceDate->diff($birthDate) : null;
                $guardian = $student->guardian;

                return [
                    'id' => $student->id,
                    'reg_number' => $student->reg_number,
                    'name_in_arabic' => $student->full_name,
                    'name_in_english' => $student->name_in_english,
                    'nid' => $student->nid,
                    'raw_gender' => $student->gender,
                    'gender' => $student->gender === 'male' ? 'ذكر' : ($student->gender === 'female' ? 'أنثى' : $student->gender),
                    'religion' => $student->religion,
                    'status' => $student->status,
                    'birth_date_display' => $birthDate ? $birthDate->format('d/m/Y') : '—',
                    'age_display' => $ageDiff ? "{$ageDiff->y}س {$ageDiff->m}ش {$ageDiff->d}ي" : '—',
                    'guardian_name' => $guardian?->name ?? '—',
                    'guardian_phone' => $student->parentPhonesDisplay(),
                    'note' => $student->note ?? '',
                ];
            });

            $gradeEnum = Grade::tryFrom((int) $classroom->grade);
            $students = $classroom->students;

            return [
                'classroom' => $classroom,
                'ordinal_grade' => $gradeEnum?->ordinalLabel() ?? (string) $classroom->grade,
                'grade_label' => $gradeEnum?->label() ?? (string) $classroom->grade,
                'students' => $formattedStudents,
                'students_count' => $formattedStudents->count(),
                'male_count' => $students->where('gender', 'male')->count(),
                'female_count' => $students->where('gender', 'female')->count(),
                'muslim_count' => $students->where('religion', 'مسلم')->count(),
                'christian_count' => $students->where('religion', 'مسيحي')->count(),
                'male_muslim_count' => $students->where('gender', 'male')->where('religion', 'مسلم')->count(),
                'female_muslim_count' => $students->where('gender', 'female')->where('religion', 'مسلم')->count(),
                'male_christian_count' => $students->where('gender', 'male')->where('religion', 'مسيحي')->count(),
                'female_christian_count' => $students->where('gender', 'female')->where('religion', 'مسيحي')->count(),
            ];
        });
    }
}
