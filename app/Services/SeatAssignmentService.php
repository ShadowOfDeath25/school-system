<?php

namespace App\Services;

use App\Enums\Semester;
use App\Models\SeatNumber;
use App\Models\Student;
use App\Models\StudentSeatAssignment;
use Illuminate\Support\Facades\DB;

class SeatAssignmentService
{
    public function assign(
        string $academicYear,
        ?string $level = null,
        ?int $grade = null,
        ?string $language = null,
        ?string $sorting = null,
    ): array {
        $configs = SeatNumber::where('academic_year', $academicYear);

        if ($level) {
            $configs->where('level', $level);
        }
        if ($grade !== null) {
            $configs->where('grade', (string) $grade);
        }
        if ($language) {
            $configs->where('language', $language);
        }

        $configs = $configs->get();

        $results = [
            'assigned' => [],
            'skipped' => 0,
            'errors' => [],
        ];

        foreach ($configs as $config) {
            // Determine the semester for this config
            $semester = $config->semester ?? Semester::YearLong;

            $students = Student::query()
                ->with('parents')
                ->where('level', $config->level)
                ->where('grade', (int) $config->grade)
                ->where('language', $config->language)
                ->where(fn ($q) => $q->whereNull('withdrawn')->orWhere('withdrawn', false))
                ->whereNotNull('classroom_id')
                ->get();

            if ($students->isEmpty()) {
                continue;
            }

            // Check for students who already have a seat in a conflicting scope
            $alreadyAssignedQuery = StudentSeatAssignment::where('academic_year', $academicYear)
                ->whereIn('student_id', $students->pluck('id'));

            if ($semester === Semester::YearLong) {
                // Year-long seats: only allow year-long, block per-semester
                $alreadyAssignedQuery->where('semester', Semester::YearLong);
            } else {
                // Per-semester seats: block both same semester and year-long
                $alreadyAssignedQuery->whereIn('semester', [$semester, Semester::YearLong]);
            }

            $alreadyAssigned = $alreadyAssignedQuery->pluck('student_id')->toArray();

            $results['skipped'] += count($alreadyAssigned);

            $studentsToAssign = $students->reject(
                fn (Student $s) => in_array($s->id, $alreadyAssigned)
            );

            if ($studentsToAssign->isEmpty()) {
                continue;
            }

            $sortedStudents = match ($sorting) {
                'males_first' => $studentsToAssign->sortBy([
                    fn ($s) => $s->gender === 'male' ? 0 : 1,
                    fn ($s) => $s->full_name,
                ]),
                'females_first' => $studentsToAssign->sortBy([
                    fn ($s) => $s->gender === 'female' ? 0 : 1,
                    fn ($s) => $s->full_name,
                ]),
                default => $studentsToAssign->sortBy(fn ($s) => $s->full_name),
            };

            $maxAssigned = StudentSeatAssignment::where('seat_number_id', $config->id)
                ->where('academic_year', $academicYear)
                ->where('semester', $semester)
                ->max('assigned_number');

            if ($maxAssigned !== null) {
                $currentNumber = $maxAssigned + 1;
                $availableSeats = $config->ends_at - $maxAssigned;
            } else {
                $currentNumber = $config->starts_at;
                $availableSeats = $config->ends_at - $config->starts_at + 1;
            }

            $needed = $sortedStudents->count();

            if ($needed > $availableSeats) {
                $results['errors'][] = [
                    'group' => "{$config->level}/G{$config->grade}/{$config->language}/{$semester->value}",
                    'message' => "تحتاج {$needed} مقاعد لكن المتاح {$availableSeats} فقط",
                ];

                continue;
            }

            $now = now();
            $assignments = [];

            foreach ($sortedStudents as $student) {
                $assignments[] = [
                    'student_id' => $student->id,
                    'seat_number_id' => $config->id,
                    'assigned_number' => $currentNumber,
                    'academic_year' => $academicYear,
                    'semester' => $semester,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
                $currentNumber++;
            }

            StudentSeatAssignment::insert($assignments);

            $results['assigned'][$config->id] = [
                'group' => "{$config->level}/G{$config->grade}/{$config->language}/{$semester->value}",
                'range' => "{$config->starts_at}-{$config->ends_at}",
                'count' => count($assignments),
            ];
        }

        return $results;
    }

    /**
     * Delete all seat assignments for a student in a given year.
     * This removes both year-long and per-semester assignments.
     */
    public function deleteStudentSeatAssignments(int $studentId, string $academicYear): void
    {
        StudentSeatAssignment::where('student_id', $studentId)
            ->where('academic_year', $academicYear)
            ->delete();
    }
}
