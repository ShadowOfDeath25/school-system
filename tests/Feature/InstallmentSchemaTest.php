<?php

use App\Enums\InstallmentGenerationMode;
use App\Enums\InstallmentScheduleType;
use App\Enums\InstallmentStatus;
use App\Enums\PaymentType;
use App\Models\AcademicYear;
use App\Models\Installment;
use App\Models\InstallmentAllocation;
use App\Models\InstallmentPaymentBatch;
use App\Models\InstallmentPlan;
use App\Models\Payment;
use App\Models\Student;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;

uses(DatabaseTransactions::class);

beforeEach(function () {
    $this->academicYear = AcademicYear::firstOrCreate(
        ['name' => '2098/2099'],
        ['active' => true]
    );
    AcademicYear::where('id', '!=', $this->academicYear->id)->update(['active' => false]);
    $this->academicYear->update(['active' => true]);
    Cache::forget('academic_year.active');

    $this->student = Student::factory()->create([
        'language' => 'عربي',
        'level' => 'ابتدائي',
        'grade' => 6,
        'withdrawn' => false,
    ]);
});

it('enforces a unique active installment plan per student and academic year', function () {
    $scopeKey = InstallmentPlan::activeScopeKey($this->student->id, '2098/2099');

    InstallmentPlan::create([
        'student_id' => $this->student->id,
        'academic_year' => '2098/2099',
        'status' => 'active',
        'active_scope' => $scopeKey,
        'schedule_type' => InstallmentScheduleType::Monthly,
        'generation_mode' => InstallmentGenerationMode::Count,
        'first_payment_date' => '2026-10-01',
        'down_payment_amount' => 0,
        'grace_days' => 5,
        'total_scheduled_amount' => 1000,
        'baseline_remaining_amount' => 1000,
    ]);

    expect(fn () => InstallmentPlan::create([
        'student_id' => $this->student->id,
        'academic_year' => '2098/2099',
        'status' => 'active',
        'active_scope' => $scopeKey,
        'schedule_type' => InstallmentScheduleType::Weekly,
        'generation_mode' => InstallmentGenerationMode::Count,
        'first_payment_date' => '2026-10-01',
        'down_payment_amount' => 0,
        'grace_days' => 0,
        'total_scheduled_amount' => 1000,
        'baseline_remaining_amount' => 1000,
    ]))->toThrow(QueryException::class);
});

it('allows creating a new active plan after cancelling the previous one', function () {
    $scopeKey = InstallmentPlan::activeScopeKey($this->student->id, '2098/2099');

    $first = InstallmentPlan::create([
        'student_id' => $this->student->id,
        'academic_year' => '2098/2099',
        'status' => 'active',
        'active_scope' => $scopeKey,
        'schedule_type' => InstallmentScheduleType::Monthly,
        'generation_mode' => InstallmentGenerationMode::Count,
        'first_payment_date' => '2026-10-01',
        'down_payment_amount' => 0,
        'grace_days' => 0,
        'total_scheduled_amount' => 1000,
        'baseline_remaining_amount' => 1000,
    ]);

    $first->update([
        'status' => 'cancelled',
        'active_scope' => null,
        'cancelled_at' => now(),
    ]);

    $second = InstallmentPlan::create([
        'student_id' => $this->student->id,
        'academic_year' => '2098/2099',
        'status' => 'active',
        'active_scope' => $scopeKey,
        'schedule_type' => InstallmentScheduleType::PerSemester,
        'generation_mode' => InstallmentGenerationMode::Count,
        'first_payment_date' => '2026-10-01',
        'down_payment_amount' => 0,
        'grace_days' => 3,
        'total_scheduled_amount' => 1000,
        'baseline_remaining_amount' => 1000,
    ]);

    expect($this->student->activeInstallmentPlanFor('2098/2099')->first()->id)->toBe($second->id)
        ->and($this->student->installmentPlans()->count())->toBe(2);
});

it('links payments to batches and cascades allocation deletion when a payment is deleted', function () {
    $plan = InstallmentPlan::create([
        'student_id' => $this->student->id,
        'academic_year' => '2098/2099',
        'status' => 'active',
        'active_scope' => InstallmentPlan::activeScopeKey($this->student->id, '2098/2099'),
        'schedule_type' => InstallmentScheduleType::Monthly,
        'generation_mode' => InstallmentGenerationMode::Count,
        'first_payment_date' => '2026-10-01',
        'down_payment_amount' => 0,
        'grace_days' => 0,
        'total_scheduled_amount' => 500,
        'baseline_remaining_amount' => 500,
    ]);

    $installment = Installment::create([
        'installment_plan_id' => $plan->id,
        'sequence' => 1,
        'due_date' => '2026-10-01',
        'amount' => 500,
        'paid_amount' => 0,
    ]);

    $batch = InstallmentPaymentBatch::create([
        'installment_plan_id' => $plan->id,
        'student_id' => $this->student->id,
        'academic_year' => '2098/2099',
        'total_amount' => 500,
        'payment_date' => '2026-10-02',
        'is_down_payment' => false,
    ]);

    $payment = Payment::withoutEvents(fn () => Payment::create([
        'academic_year' => '2098/2099',
        'type' => PaymentType::TUITION->value,
        'value' => 500,
        'student_id' => $this->student->id,
        'level' => 'ابتدائي',
        'date' => '2026-10-02',
        'installment_payment_batch_id' => $batch->id,
    ]));

    $allocation = InstallmentAllocation::create([
        'installment_plan_id' => $plan->id,
        'installment_id' => $installment->id,
        'payment_id' => $payment->id,
        'amount' => 500,
    ]);

    expect($payment->installmentPaymentBatch->id)->toBe($batch->id)
        ->and($batch->payments()->count())->toBe(1)
        ->and($allocation->installment->id)->toBe($installment->id);

    $payment->delete();

    expect(InstallmentAllocation::find($allocation->id))->toBeNull();
});

it('returns exact Arabic labels for installment enums', function () {
    expect(InstallmentScheduleType::Weekly->label())->toBe('أسبوعي')
        ->and(InstallmentScheduleType::Monthly->label())->toBe('شهري')
        ->and(InstallmentScheduleType::PerSemester->label())->toBe('فصلي (كل ترم)')
        ->and(InstallmentGenerationMode::Count->label())->toBe('حسب عدد الأقساط')
        ->and(InstallmentGenerationMode::FixedAmount->label())->toBe('حسب قيمة القسط الثابتة')
        ->and(InstallmentStatus::Paid->label())->toBe('مسدد')
        ->and(InstallmentStatus::Overdue->label())->toBe('متأخر')
        ->and(InstallmentStatus::DueToday->label())->toBe('مستحق اليوم')
        ->and(InstallmentStatus::WithinGrace->label())->toBe('ضمن فترة السماح')
        ->and(InstallmentStatus::Partial->label())->toBe('مسدد جزئياً')
        ->and(InstallmentStatus::Upcoming->label())->toBe('قادم');
});
