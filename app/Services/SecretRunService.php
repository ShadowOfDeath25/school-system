<?php

namespace App\Services;

use App\Enums\Semester;
use App\Models\SecretNumber;
use App\Models\Student;
use App\Models\StudentSeatAssignment;
use App\Models\StudentSecretAssignment;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SecretRunService
{
    protected NumberRangeGuard $rangeGuard;

    public function __construct(NumberRangeGuard $rangeGuard)
    {
        $this->rangeGuard = $rangeGuard;
    }

    /**
     * Create a new secret number run.
     *
     * @param array{academic_year: string, semester?: string, seat_from: int, seat_to: int, secret_from: int, secret_to: int} $data
     * @return SecretNumber
     * @throws ValidationException
     */
    public function create(array $data): SecretNumber
    {
        // Normalize semester
        $semester = Semester::normalize($data['semester'] ?? null);

        // Validate range lengths match
        $seatRangeLength = $data['seat_to'] - $data['seat_from'];
        $secretRangeLength = $data['secret_to'] - $data['secret_from'];

        if ($seatRangeLength !== $secretRangeLength) {
            throw ValidationException::withMessages([
                'seat_from' => ['نطاق أرقام الجلوس يجب أن يكون بنفس طول نطاق الأرقام السرية'],
                'secret_from' => ['نطاق أرقام الجلوس يجب أن يكون بنفس طول نطاق الأرقام السرية'],
            ]);
        }

        if ($data['seat_from'] > $data['seat_to'] || $data['secret_from'] > $data['secret_to']) {
            throw ValidationException::withMessages([
                'seat_from' => ['نطاق أرقام الجلوس غير صحيح (من يجب أن يكون أصغر من إلى)'],
                'seat_to' => ['نطاق أرقام الجلوس غير صحيح (من يجب أن يكون أصغر من إلى)'],
                'secret_from' => ['نطاق الأرقام السرية غير صحيح (من يجب أن يكون أصغر من إلى)'],
                'secret_to' => ['نطاق الأرقام السرية غير صحيح (من يجب أن يكون أصغر من إلى)'],
            ]);
        }

        // Check for overlapping secret ranges
        try {
            $this->rangeGuard->assertNoSecretOverlap(
                (string) $data['academic_year'],
                $semester,
                $data['secret_from'],
                $data['secret_to']
            );
        } catch (\Illuminate\Validation\ValidationException $e) {
            throw $e;
        }

        // Start transaction
        return DB::transaction(function () use ($data, $semester) {
            $year = (string) $data['academic_year'];
            $rangeLength = $data['seat_to'] - $data['seat_from'];
            $studentsToAssign = [];
            $conflicts = [];

            // Lock the relevant student_seat_assignments rows
            $lockedAssignments = StudentSeatAssignment::where('academic_year', $year)
                ->lockForUpdate()
                ->get()
                ->keyBy(fn ($a) => $a->student_id);

            // Lock the relevant student_secret_assignments rows
            $lockedSecrets = StudentSecretAssignment::where('academic_year', $year)
                ->lockForUpdate()
                ->get()
                ->keyBy(fn ($a) => $a->student_id);

            // For each seat number in the range, find the student
            for ($k = 0; $k <= $rangeLength; $k++) {
                $seatNumber = $data['seat_from'] + $k;
                $secretNumber = $data['secret_from'] + $k;

                // Find the seat assignment for this seat number
                $seatAssignment = StudentSeatAssignment::where('academic_year', $year)
                    ->where('assigned_number', $seatNumber)
                    ->lockForUpdate()
                    ->first();

                if (!$seatAssignment) {
                    // No student has this seat number
                    $conflicts[] = [
                        'seat_number' => $seatNumber,
                        'student_id' => null,
                        'reason' => 'seat_not_found',
                    ];
                    continue;
                }

                $studentId = $seatAssignment->student_id;

                // Check if student already has a secret in a conflicting scope
                $existingSecret = StudentSecretAssignment::where('student_id', $studentId)
                    ->where('academic_year', $year)
                    ->where('semester', '!=', Semester::YearLong->value)
                    ->first();

                if ($existingSecret && $semester !== Semester::YearLong) {
                    // Semester run - check if student has same semester or year-long secret
                    if ($existingSecret->semester === $semester->value || $existingSecret->semester === Semester::YearLong->value) {
                        $conflicts[] = [
                            'seat_number' => $seatNumber,
                            'student_id' => $studentId,
                            'reason' => 'already_has_secret',
                        ];
                        continue;
                    }
                } elseif ($existingSecret && $semester === Semester::YearLong) {
                    // Year-long run - check if student has any secret
                    if ($existingSecret) {
                        $conflicts[] = [
                            'seat_number' => $seatNumber,
                            'student_id' => $studentId,
                            'reason' => 'already_has_secret',
                        ];
                        continue;
                    }
                }

                // Check if secret number is already used in a conflicting scope
                $existingSecretByNumber = StudentSecretAssignment::where('academic_year', $year)
                    ->where('assigned_number', $secretNumber)
                    ->where('semester', '!=', Semester::YearLong->value)
                    ->first();

                if ($existingSecretByNumber && $semester !== Semester::YearLong) {
                    // Semester run - check if number is used in same semester or year-long
                    if ($existingSecretByNumber->semester === $semester->value || $existingSecretByNumber->semester === Semester::YearLong->value) {
                        $conflicts[] = [
                            'seat_number' => $seatNumber,
                            'student_id' => $studentId,
                            'reason' => 'secret_in_use',
                        ];
                        continue;
                    }
                } elseif ($existingSecretByNumber && $semester === Semester::YearLong) {
                    // Year-long run - check if number is used
                    if ($existingSecretByNumber) {
                        $conflicts[] = [
                            'seat_number' => $seatNumber,
                            'student_id' => $studentId,
                            'reason' => 'secret_in_use',
                        ];
                        continue;
                    }
                }

                $studentsToAssign[] = [
                    'student_id' => $studentId,
                    'secret_number_id' => null, // Will be set after creating the run
                    'assigned_number' => $secretNumber,
                    'academic_year' => $year,
                    'semester' => $semester->value,
                ];
            }

            // If there are conflicts, throw exception
            if (!empty($conflicts)) {
                throw ValidationException::withMessages($this->conflictMessages($conflicts, $data));
            }

            // Create the secret number run record
            $run = SecretNumber::create([
                'academic_year' => $year,
                'semester' => $semester->value,
                'group_number' => $data['group_number'] ?? null,
                'seat_from' => $data['seat_from'],
                'seat_to' => $data['seat_to'],
                'secret_from' => $data['secret_from'],
                'secret_to' => $data['secret_to'],
            ]);

            // Bulk insert the student secret assignments
            foreach ($studentsToAssign as &$assignment) {
                $assignment['secret_number_id'] = $run->id;
            }

            StudentSecretAssignment::insert($studentsToAssign);

            return $run;
        });
    }

    /**
     * Turn conflicts into per-field messages so the form can highlight the offending inputs.
     */
    private function conflictMessages(array $conflicts, array $data): array
    {
        $ranges = function (array $nums): string {
            $nums = array_values(array_unique($nums));
            sort($nums);
            $out = [];
            $start = $prev = null;
            foreach ($nums as $n) {
                if ($start === null) {
                    $start = $prev = $n;
                } elseif ($n === $prev + 1) {
                    $prev = $n;
                } else {
                    $out[] = $start === $prev ? (string) $start : "$start-$prev";
                    $start = $prev = $n;
                }
            }
            $out[] = $start === $prev ? (string) $start : "$start-$prev";

            return implode('، ', $out);
        };

        $by = collect($conflicts)->groupBy('reason');
        $errors = [];

        if ($by->has('seat_not_found')) {
            $msg = 'أرقام الجلوس التالية غير موجودة في هذا العام الدراسي: '.$ranges($by['seat_not_found']->pluck('seat_number')->all());
            $errors['seat_from'] = [$msg];
            $errors['seat_to'] = [$msg];
        }

        if ($by->has('already_has_secret')) {
            $errors['seat_from'] ??= ['أرقام الجلوس التالية لديها رقم سري بالفعل: '.$ranges($by['already_has_secret']->pluck('seat_number')->all())];
        }

        if ($by->has('secret_in_use')) {
            $secrets = $by['secret_in_use']->map(fn ($c) => $data['secret_from'] + $c['seat_number'] - $data['seat_from'])->all();
            $msg = 'الأرقام السرية التالية مستخدمة بالفعل: '.$ranges($secrets);
            $errors['secret_from'] = [$msg];
            $errors['secret_to'] = [$msg];
        }

        return $errors;
    }
}
