<?php

namespace App\Services;

use App\Enums\Semester;
use Illuminate\Support\Facades\DB;

class NumberRangeGuard
{
    /**
     * Check if a range overlaps with existing ranges in the database.
     *
     * @param string $table The table to check (seat_numbers or secret_numbers)
     * @param string $year The academic year
     * @param Semester $semester The semester
     * @param int $from The start of the range
     * @param int $to The end of the range
     * @param int|null $ignoreId An ID to ignore (for updates)
     * @return void
     * @throws \Illuminate\Validation\ValidationException
     */
    public function assertNoOverlap(string $table, string $year, Semester $semester, int $from, int $to, ?int $ignoreId = null): void
    {
        $conflictingScopes = $semester->conflictingScopes();

        // seat_numbers keeps starts_at/ends_at; secret_numbers stores runs as secret_from/secret_to
        [$fromColumn, $toColumn] = $table === 'secret_numbers'
            ? ['secret_from', 'secret_to']
            : ['starts_at', 'ends_at'];

        $query = DB::table($table)
            ->where('academic_year', $year)
            ->where($fromColumn, '<=', $to)
            ->where($toColumn, '>=', $from)
            ->whereIn('semester', $conflictingScopes);

        if ($ignoreId !== null) {
            $query->where('id', '!=', $ignoreId);
        }

        if ($query->exists()) {
            $message = match ($table) {
                'seat_numbers' => 'نطاق أرقام الجلوس يتداخل مع نطاق موجود لنفس العام',
                'secret_numbers' => 'نطاق الأرقام السرية يتداخل مع نطاق موجود لنفس العام',
                default => 'النطاق يتداخل مع نطاق موجود',
            };

            throw \Illuminate\Validation\ValidationException::withMessages([
                $fromColumn => $message,
                $toColumn => $message,
            ]);
        }
    }

    /**
     * Check if a secret range overlaps with existing ranges in the secret_numbers table.
     */
    public function assertNoSecretOverlap(string $year, Semester $semester, int $from, int $to, ?int $ignoreId = null): void
    {
        $this->assertNoOverlap('secret_numbers', $year, $semester, $from, $to, $ignoreId);
    }

    /**
     * Check if a seat range overlaps with existing ranges in the seat_numbers table.
     */
    public function assertNoSeatOverlap(string $year, Semester $semester, int $from, int $to, ?int $ignoreId = null): void
    {
        $this->assertNoOverlap('seat_numbers', $year, $semester, $from, $to, $ignoreId);
    }
}
