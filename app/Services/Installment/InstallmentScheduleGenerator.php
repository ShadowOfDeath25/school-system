<?php

namespace App\Services\Installment;

use App\Enums\InstallmentGenerationMode;
use App\Enums\InstallmentScheduleType;
use App\Enums\InstallmentStatus;
use Carbon\Carbon;
use InvalidArgumentException;

class InstallmentScheduleGenerator
{
    public const MAX_INSTALLMENTS = 120;

    public const BUSINESS_TIMEZONE = 'Africa/Cairo';

    public function normalizeCalendarDate(Carbon|string|null $date = null): string
    {
        if ($date === null) {
            return now(self::BUSINESS_TIMEZONE)->toDateString();
        }

        if ($date instanceof Carbon) {
            return $date->toDateString();
        }

        return Carbon::parse($date)->toDateString();
    }

    /**
     * @return array<int, array{sequence: int, due_date: string, amount: float}>
     */
    public function generate(
        float $totalAmount,
        string $firstPaymentDate,
        InstallmentScheduleType $scheduleType,
        InstallmentGenerationMode $mode,
        ?int $count = null,
        ?float $fixedAmount = null,
        ?string $secondSemesterDate = null,
    ): array {
        $totalCents = (int) round($totalAmount * 100);
        if ($totalCents <= 0) {
            throw new InvalidArgumentException('يجب أن يكون إجمالي المبلغ أكبر من صفر.');
        }

        $amountsCents = match ($mode) {
            InstallmentGenerationMode::Count => $this->splitByCount(
                $totalCents,
                $count ?? ($scheduleType === InstallmentScheduleType::PerSemester ? 2 : 0)
            ),
            InstallmentGenerationMode::FixedAmount => $this->splitByFixedAmount($totalCents, $fixedAmount),
        };

        $dates = $this->generateDates(
            $firstPaymentDate,
            $scheduleType,
            count($amountsCents),
            $secondSemesterDate,
        );

        $rows = [];
        foreach ($amountsCents as $index => $cents) {
            $rows[] = [
                'sequence' => $index + 1,
                'due_date' => $dates[$index],
                'amount' => round($cents / 100, 2),
            ];
        }

        return $rows;
    }

    public function nextDueDate(string $lastDueDate, InstallmentScheduleType $scheduleType, ?int $anchorDay = null): string
    {
        $date = Carbon::parse($lastDueDate)->startOfDay();
        $anchor = $anchorDay ?? $date->day;

        return match ($scheduleType) {
            InstallmentScheduleType::Weekly => $date->copy()->addDays(7)->toDateString(),
            InstallmentScheduleType::Monthly => $this->clampAddMonths($date, 1, $anchor)->toDateString(),
            InstallmentScheduleType::PerSemester => $this->clampAddMonths($date, 4, $anchor)->toDateString(),
        };
    }

    public function computeStatus(
        float $amount,
        float $paidAmount,
        Carbon $dueDate,
        int $graceDays,
        ?Carbon $asOf = null,
    ): InstallmentStatus {
        if ($paidAmount + 0.001 >= $amount) {
            return InstallmentStatus::Paid;
        }

        $todayStr = $this->normalizeCalendarDate($asOf);
        $dueStr = $dueDate->toDateString();
        $graceEndStr = Carbon::createFromFormat('Y-m-d', $dueStr, 'UTC')
            ->addDays(max(0, $graceDays))
            ->toDateString();

        if ($todayStr > $graceEndStr) {
            return InstallmentStatus::Overdue;
        }

        if ($todayStr === $dueStr) {
            return InstallmentStatus::DueToday;
        }

        if ($todayStr > $dueStr) {
            return InstallmentStatus::WithinGrace;
        }

        if ($paidAmount > 0.001) {
            return InstallmentStatus::Partial;
        }

        return InstallmentStatus::Upcoming;
    }

    public function isPartiallyPaid(float $amount, float $paidAmount): bool
    {
        return $paidAmount > 0.001 && ($paidAmount + 0.001) < $amount;
    }

    /**
     * @return array<int, int>
     */
    private function splitByCount(int $totalCents, int $count): array
    {
        if ($count < 1 || $count > self::MAX_INSTALLMENTS) {
            throw new InvalidArgumentException('يجب أن يكون عدد الأقساط بين 1 و'.self::MAX_INSTALLMENTS.'.');
        }

        $base = intdiv($totalCents, $count);
        $remainder = $totalCents - ($base * $count);

        $chunks = array_fill(0, $count, $base);
        $chunks[$count - 1] += $remainder;

        return $chunks;
    }

    /**
     * @return array<int, int>
     */
    private function splitByFixedAmount(int $totalCents, ?float $fixedAmount): array
    {
        if ($fixedAmount === null) {
            throw new InvalidArgumentException('قيمة القسط الثابتة مطلوبة.');
        }

        $fixedCents = (int) round($fixedAmount * 100);
        if ($fixedCents <= 0) {
            throw new InvalidArgumentException('يجب أن تكون قيمة القسط الثابتة أكبر من صفر.');
        }

        $chunks = [];
        $remaining = $totalCents;

        while ($remaining > 0) {
            if (count($chunks) >= self::MAX_INSTALLMENTS) {
                throw new InvalidArgumentException('يتجاوز الجدول الحد الأقصى البالغ '.self::MAX_INSTALLMENTS.' قسطاً.');
            }
            $slice = min($fixedCents, $remaining);
            $chunks[] = $slice;
            $remaining -= $slice;
        }

        return $chunks;
    }

    /**
     * @return array<int, string>
     */
    private function generateDates(
        string $firstPaymentDate,
        InstallmentScheduleType $scheduleType,
        int $count,
        ?string $secondSemesterDate,
    ): array {
        $start = Carbon::parse($firstPaymentDate)->startOfDay();
        $anchorDay = $start->day;
        $dates = [];

        if ($scheduleType === InstallmentScheduleType::Weekly) {
            for ($i = 0; $i < $count; $i++) {
                $dates[] = $start->copy()->addDays(7 * $i)->toDateString();
            }

            return $dates;
        }

        if ($scheduleType === InstallmentScheduleType::Monthly) {
            for ($i = 0; $i < $count; $i++) {
                $dates[] = $this->clampAddMonths($start, $i, $anchorDay)->toDateString();
            }

            return $dates;
        }

        // PerSemester
        $dates[] = $start->toDateString();
        if ($count > 1) {
            $second = ($secondSemesterDate !== null && trim($secondSemesterDate) !== '')
                ? Carbon::parse($secondSemesterDate)->startOfDay()
                : $this->clampAddMonths($start, 4, $anchorDay);
            $dates[] = $second->toDateString();

            $subsequentAnchor = ($secondSemesterDate !== null && trim($secondSemesterDate) !== '')
                ? $second->day
                : $anchorDay;

            for ($i = 2; $i < $count; $i++) {
                $dates[] = $this->clampAddMonths($second, 4 * ($i - 1), $subsequentAnchor)->toDateString();
            }
        }

        return $dates;
    }

    private function clampAddMonths(Carbon $base, int $months, int $anchorDay): Carbon
    {
        $target = $base->copy()->startOfMonth()->addMonths($months);
        $day = min($anchorDay, $target->daysInMonth);

        return $target->day($day);
    }
}
