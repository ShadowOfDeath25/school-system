<?php

use App\Enums\InstallmentGenerationMode;
use App\Enums\InstallmentScheduleType;
use App\Enums\InstallmentStatus;
use App\Services\Installment\InstallmentScheduleGenerator;
use Carbon\Carbon;

beforeEach(function () {
    $this->generator = new InstallmentScheduleGenerator;
});

it('clamps monthly dates to anchor day without permanent drift', function () {
    $rows = $this->generator->generate(
        totalAmount: 4000,
        firstPaymentDate: '2026-01-31',
        scheduleType: InstallmentScheduleType::Monthly,
        mode: InstallmentGenerationMode::Count,
        count: 4,
    );

    expect(array_column($rows, 'due_date'))->toBe([
        '2026-01-31',
        '2026-02-28',
        '2026-03-31',
        '2026-04-30',
    ])->and(array_column($rows, 'amount'))->toBe([1000.0, 1000.0, 1000.0, 1000.0])
        ->and(array_column($rows, 'sequence'))->toBe([1, 2, 3, 4]);
});

it('handles leap-year February clamping for monthly schedules', function () {
    $rows = $this->generator->generate(
        totalAmount: 2000,
        firstPaymentDate: '2028-01-31',
        scheduleType: InstallmentScheduleType::Monthly,
        mode: InstallmentGenerationMode::Count,
        count: 2,
    );

    expect(array_column($rows, 'due_date'))->toBe(['2028-01-31', '2028-02-29']);
});

it('splits amounts cent-exact with remainder on the last installment', function () {
    $rows = $this->generator->generate(
        totalAmount: 1000.00,
        firstPaymentDate: '2026-10-01',
        scheduleType: InstallmentScheduleType::Monthly,
        mode: InstallmentGenerationMode::Count,
        count: 3,
    );

    $amounts = array_column($rows, 'amount');
    expect($amounts)->toBe([333.33, 333.33, 333.34])
        ->and(round(array_sum($amounts), 2))->toBe(1000.0);
});

it('generates weekly dates spaced every 7 days', function () {
    $rows = $this->generator->generate(
        totalAmount: 300,
        firstPaymentDate: '2026-10-01',
        scheduleType: InstallmentScheduleType::Weekly,
        mode: InstallmentGenerationMode::Count,
        count: 3,
    );

    expect(array_column($rows, 'due_date'))->toBe([
        '2026-10-01',
        '2026-10-08',
        '2026-10-15',
    ]);
});

it('defaults per-semester schedules to 2 rows +4 months apart and respects override', function () {
    $defaultRows = $this->generator->generate(
        totalAmount: 2000,
        firstPaymentDate: '2026-09-15',
        scheduleType: InstallmentScheduleType::PerSemester,
        mode: InstallmentGenerationMode::Count,
    );

    expect(array_column($defaultRows, 'due_date'))->toBe(['2026-09-15', '2027-01-15'])
        ->and(array_column($defaultRows, 'amount'))->toBe([1000.0, 1000.0]);

    $overrideRows = $this->generator->generate(
        totalAmount: 2000,
        firstPaymentDate: '2026-09-15',
        scheduleType: InstallmentScheduleType::PerSemester,
        mode: InstallmentGenerationMode::Count,
        secondSemesterDate: '2027-02-01',
    );

    expect(array_column($overrideRows, 'due_date'))->toBe(['2026-09-15', '2027-02-01']);
});

it('generates fixed-amount rows with final remainder row', function () {
    $rows = $this->generator->generate(
        totalAmount: 1000,
        firstPaymentDate: '2026-10-01',
        scheduleType: InstallmentScheduleType::Monthly,
        mode: InstallmentGenerationMode::FixedAmount,
        fixedAmount: 300,
    );

    expect(count($rows))->toBe(4)
        ->and(array_column($rows, 'amount'))->toBe([300.0, 300.0, 300.0, 100.0])
        ->and(array_column($rows, 'due_date'))->toBe([
            '2026-10-01',
            '2026-11-01',
            '2026-12-01',
            '2027-01-01',
        ]);
});

it('enforces the 120-installment runaway guard and rejects invalid inputs', function () {
    expect(fn () => $this->generator->generate(
        totalAmount: 50000,
        firstPaymentDate: '2026-10-01',
        scheduleType: InstallmentScheduleType::Weekly,
        mode: InstallmentGenerationMode::FixedAmount,
        fixedAmount: 1,
    ))->toThrow(InvalidArgumentException::class);

    expect(fn () => $this->generator->generate(0, '2026-10-01', InstallmentScheduleType::Monthly, InstallmentGenerationMode::Count, count: 2))
        ->toThrow(InvalidArgumentException::class);

    expect(fn () => $this->generator->generate(1000, '2026-10-01', InstallmentScheduleType::Monthly, InstallmentGenerationMode::Count, count: 0))
        ->toThrow(InvalidArgumentException::class);

    expect(fn () => $this->generator->generate(1000, '2026-10-01', InstallmentScheduleType::Monthly, InstallmentGenerationMode::FixedAmount, fixedAmount: 0))
        ->toThrow(InvalidArgumentException::class);
});

it('computes nextDueDate cleanly for all schedule types', function () {
    expect($this->generator->nextDueDate('2026-10-01', InstallmentScheduleType::Weekly))->toBe('2026-10-08')
        ->and($this->generator->nextDueDate('2026-02-28', InstallmentScheduleType::Monthly, 31))->toBe('2026-03-31')
        ->and($this->generator->nextDueDate('2026-09-15', InstallmentScheduleType::PerSemester))->toBe('2027-01-15');
});

it('computes installment status across grace-period boundaries', function () {
    $due = Carbon::parse('2026-10-01');

    expect($this->generator->computeStatus(1000, 1000, $due, 5, Carbon::parse('2026-12-01')))->toBe(InstallmentStatus::Paid)
        ->and($this->generator->computeStatus(1000, 0, $due, 5, Carbon::parse('2026-09-30')))->toBe(InstallmentStatus::Upcoming)
        ->and($this->generator->computeStatus(1000, 200, $due, 5, Carbon::parse('2026-09-30')))->toBe(InstallmentStatus::Partial)
        ->and($this->generator->computeStatus(1000, 0, $due, 5, Carbon::parse('2026-10-01')))->toBe(InstallmentStatus::DueToday)
        ->and($this->generator->computeStatus(1000, 0, $due, 5, Carbon::parse('2026-10-06')))->toBe(InstallmentStatus::WithinGrace)
        ->and($this->generator->computeStatus(1000, 200, $due, 5, Carbon::parse('2026-10-06')))->toBe(InstallmentStatus::WithinGrace)
        ->and($this->generator->isPartiallyPaid(1000, 200))->toBeTrue()
        ->and($this->generator->computeStatus(1000, 0, $due, 5, Carbon::parse('2026-10-07')))->toBe(InstallmentStatus::Overdue)
        ->and($this->generator->computeStatus(1000, 200, $due, 5, Carbon::parse('2026-10-07')))->toBe(InstallmentStatus::Overdue)
        ->and($this->generator->isPartiallyPaid(1000, 0))->toBeFalse()
        ->and($this->generator->isPartiallyPaid(1000, 1000))->toBeFalse();
});

it('compares calendar dates accurately when asOf carries a timezone offset', function () {
    $due = Carbon::parse('2026-10-06');
    $offsetAsOf = Carbon::parse('2026-10-06T23:30:00-05:00');

    expect($this->generator->computeStatus(1000, 0, $due, 0, $offsetAsOf))
        ->toBe(InstallmentStatus::DueToday);
});
