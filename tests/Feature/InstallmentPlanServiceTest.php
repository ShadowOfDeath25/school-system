<?php

use App\Enums\InstallmentGenerationMode;
use App\Enums\InstallmentScheduleType;
use App\Enums\InstallmentStatus;
use App\Enums\PaymentType;
use App\Models\AcademicYear;
use App\Models\InstallmentPaymentBatch;
use App\Models\InstallmentPlan;
use App\Models\Payment;
use App\Models\Student;
use App\Models\User;
use App\Services\Installment\InstallmentAllocationService;
use App\Services\Installment\InstallmentPlanService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\Sanctum;

uses(DatabaseTransactions::class);

function planTestStudent(array $attrs = []): Student
{
    return Student::factory()->create(array_merge([
        'language' => 'عربي',
        'level' => 'ابتدائي',
        'grade' => 6,
        'withdrawn' => false,
        'transferred_out' => false,
    ], $attrs));
}

function seedTuition(float $amount, string $year = '2098/2099'): void
{
    DB::table('payment_values')->insert([
        'type' => PaymentType::TUITION->value,
        'value' => $amount,
        'academic_year' => $year,
        'language' => 'عربي',
        'level' => 'ابتدائي',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
}

beforeEach(function () {
    $this->academicYear = AcademicYear::firstOrCreate(
        ['name' => '2098/2099'],
        ['active' => true]
    );
    AcademicYear::where('id', '!=', $this->academicYear->id)->update(['active' => false]);
    $this->academicYear->update(['active' => true]);
    Cache::forget('academic_year.active');

    $this->user = User::factory()->create(['email' => 'plan_'.uniqid().'@example.com']);
    Sanctum::actingAs($this->user);
});

it('creates a plan with immediate down payment and captures watermark after down payment rows', function () {
    $student = planTestStudent();
    seedTuition(1200);

    $service = app(InstallmentPlanService::class);
    $result = $service->createPlan($student, [
        'academic_year' => '2098/2099',
        'schedule_type' => InstallmentScheduleType::Monthly->value,
        'generation_mode' => InstallmentGenerationMode::Count->value,
        'first_payment_date' => '2026-10-01',
        'down_payment_amount' => 200,
        'down_payment_date' => '2026-09-15',
        'grace_days' => 5,
        'notes' => 'خطة تجريبية',
        'installments' => [
            ['due_date' => '2026-10-01', 'amount' => 500],
            ['due_date' => '2026-11-01', 'amount' => 500],
        ],
    ], $this->user);

    $plan = $result['plan'];
    $batch = $result['down_payment_batch'];

    expect($batch)->toBeInstanceOf(InstallmentPaymentBatch::class)
        ->and($batch->is_down_payment)->toBeTrue()
        ->and((float) $batch->total_amount)->toBe(200.0)
        ->and($plan->payments_watermark_id)->toBeGreaterThan(0);

    $summary = $service->getPlanSummary($student, '2098/2099', Carbon::parse('2026-09-20'));
    expect((float) $summary['actual_remaining'])->toBe(1000.0)
        ->and((float) $summary['active_plan']['scheduled_unpaid'])->toBe(1000.0)
        ->and((float) $summary['active_plan']['drift'])->toBe(0.0)
        ->and((float) $summary['active_plan']['installments'][0]['paid_amount'])->toBe(0.0)
        ->and((float) $summary['active_plan']['installments'][1]['paid_amount'])->toBe(0.0)
        ->and($summary['payment_batches'])->toHaveCount(1);
});

it('rejects duplicate active plans, mismatched sums, and excessive down payments', function () {
    $student = planTestStudent();
    seedTuition(1000);
    $service = app(InstallmentPlanService::class);

    // down payment >= remaining
    expect(fn () => $service->createPlan($student, [
        'academic_year' => '2098/2099',
        'schedule_type' => 'monthly',
        'generation_mode' => 'count',
        'first_payment_date' => '2026-10-01',
        'down_payment_amount' => 1000,
        'installments' => [['due_date' => '2026-10-01', 'amount' => 0]],
    ], $this->user))->toThrow(ValidationException::class);

    // mismatched sum
    expect(fn () => $service->createPlan($student, [
        'academic_year' => '2098/2099',
        'schedule_type' => 'monthly',
        'generation_mode' => 'count',
        'first_payment_date' => '2026-10-01',
        'down_payment_amount' => 0,
        'installments' => [
            ['due_date' => '2026-10-01', 'amount' => 450],
            ['due_date' => '2026-11-01', 'amount' => 450],
        ],
    ], $this->user))->toThrow(ValidationException::class);

    // valid first plan
    $service->createPlan($student, [
        'academic_year' => '2098/2099',
        'schedule_type' => 'monthly',
        'generation_mode' => 'count',
        'first_payment_date' => '2026-10-01',
        'down_payment_amount' => 0,
        'installments' => [
            ['due_date' => '2026-10-01', 'amount' => 500],
            ['due_date' => '2026-11-01', 'amount' => 500],
        ],
    ], $this->user);

    // duplicate active plan
    $caught = null;
    try {
        $service->createPlan($student, [
            'academic_year' => '2098/2099',
            'schedule_type' => 'weekly',
            'generation_mode' => 'count',
            'first_payment_date' => '2026-10-01',
            'down_payment_amount' => 0,
            'installments' => [['due_date' => '2026-10-01', 'amount' => 1000]],
        ], $this->user);
    } catch (ValidationException $e) {
        $caught = $e;
    }

    expect($caught)->not->toBeNull()
        ->and($caught->errors()['plan'][0])->toBe('توجد خطة تقسيط نشطة بالفعل لهذا الطالب في هذا العام الدراسي');
});

it('detects mid-year drift and rebalances with spread and append strategies', function () {
    $student = planTestStudent();
    seedTuition(1000);
    $service = app(InstallmentPlanService::class);
    $alloc = app(InstallmentAllocationService::class);

    ['plan' => $plan] = $service->createPlan($student, [
        'academic_year' => '2098/2099',
        'schedule_type' => 'monthly',
        'generation_mode' => 'count',
        'first_payment_date' => '2026-10-01',
        'down_payment_amount' => 0,
        'installments' => [
            ['due_date' => '2026-10-01', 'amount' => 500],
            ['due_date' => '2026-11-01', 'amount' => 500],
        ],
    ], $this->user);

    // Pay 200 (row 1 is partial: 200/500)
    $alloc->collectPayment($plan, 200, '2026-10-02');

    // Mid-year extra due of +300
    DB::table('extra_dues')->insert([
        'student_id' => $student->id,
        'value' => 300,
        'academic_year' => '2098/2099',
        'note' => 'رحلة',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $summary = $service->getPlanSummary($student, '2098/2099', Carbon::parse('2026-10-02'));
    expect((float) $summary['active_plan']['drift'])->toBe(300.0);

    // Append strategy
    $plan = $service->rebalancePlan($plan, 'append', '2027-03-01');
    $summary = $service->getPlanSummary($student, '2098/2099', Carbon::parse('2026-10-02'));
    expect((float) $summary['active_plan']['drift'])->toBe(0.0)
        ->and($summary['active_plan']['installments'])->toHaveCount(3)
        ->and($summary['active_plan']['installments'][2]['due_date'])->toBe('2027-03-01')
        ->and((float) $summary['active_plan']['installments'][2]['amount'])->toBe(300.0);

    // Append rejected when drift <= 0
    expect(fn () => $service->rebalancePlan($plan, 'append', '2027-04-01'))->toThrow(ValidationException::class);

    // Reduce fees by exemption of -900 -> drift = -900, leaving actual_remaining = 200 (paid 200 on row 1, so remaining total owed = 200)
    DB::table('exemptions')->insert([
        'student_id' => $student->id,
        'type' => 'خصم',
        'value' => 900,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    // Spread must never drop partial row #1 below its paid_amount (200)
    $plan = $service->rebalancePlan($plan, 'spread');
    $summary = $service->getPlanSummary($student, '2098/2099', Carbon::parse('2026-10-02'));
    expect((float) $summary['active_plan']['drift'])->toBe(0.0)
        ->and((float) $summary['active_plan']['installments'][0]['amount'])->toBeGreaterThanOrEqual(200.0);
});

it('validates inline installment edits and protects paid and partially paid rows', function () {
    $student = planTestStudent();
    seedTuition(1500);
    $service = app(InstallmentPlanService::class);
    $alloc = app(InstallmentAllocationService::class);

    ['plan' => $plan] = $service->createPlan($student, [
        'academic_year' => '2098/2099',
        'schedule_type' => 'monthly',
        'generation_mode' => 'count',
        'first_payment_date' => '2026-10-01',
        'down_payment_amount' => 0,
        'installments' => [
            ['due_date' => '2026-10-01', 'amount' => 500],
            ['due_date' => '2026-11-01', 'amount' => 500],
            ['due_date' => '2026-12-01', 'amount' => 500],
        ],
    ], $this->user);

    $alloc->collectPayment($plan, 700, '2026-10-02');
    $inst = $plan->fresh('installments')->installments;

    // Cannot drop fully paid row #1
    expect(fn () => $service->updateInstallments($plan, [
        ['id' => $inst[1]->id, 'due_date' => '2026-11-01', 'amount' => 500],
        ['id' => $inst[2]->id, 'due_date' => '2026-12-01', 'amount' => 500],
    ]))->toThrow(ValidationException::class);

    // Cannot lower partial row #2 below paid_amount (200)
    expect(fn () => $service->updateInstallments($plan, [
        ['id' => $inst[0]->id, 'due_date' => '2026-10-01', 'amount' => 500],
        ['id' => $inst[1]->id, 'due_date' => '2026-11-01', 'amount' => 150],
        ['id' => $inst[2]->id, 'due_date' => '2026-12-01', 'amount' => 850],
    ]))->toThrow(ValidationException::class);

    // Cannot submit duplicate installment IDs
    expect(fn () => $service->updateInstallments($plan, [
        ['id' => $inst[0]->id, 'due_date' => '2026-10-01', 'amount' => 500],
        ['id' => $inst[1]->id, 'due_date' => '2026-11-01', 'amount' => 500],
        ['id' => $inst[1]->id, 'due_date' => '2026-11-01', 'amount' => 500],
    ]))->toThrow(ValidationException::class);

    // Cannot move or add an editable row before the latest fully paid row's due_date (2026-10-01)
    expect(fn () => $service->updateInstallments($plan, [
        ['id' => $inst[0]->id, 'due_date' => '2026-10-01', 'amount' => 500],
        ['id' => $inst[1]->id, 'due_date' => '2026-09-15', 'amount' => 500],
        ['id' => $inst[2]->id, 'due_date' => '2026-12-01', 'amount' => 500],
    ]))->toThrow(ValidationException::class);

    // Valid edit: change due dates, split row #3 into two rows, update grace_days
    $updated = $service->updateInstallments($plan, [
        ['id' => $inst[0]->id, 'due_date' => '2026-10-01', 'amount' => 500],
        ['id' => $inst[1]->id, 'due_date' => '2026-11-15', 'amount' => 400],
        ['due_date' => '2026-12-10', 'amount' => 300],
        ['due_date' => '2027-01-10', 'amount' => 300],
    ], graceDays: 7, notes: 'تعديل يدوي');

    $rows = $updated->fresh('installments')->installments;
    expect($updated->grace_days)->toBe(7)
        ->and($rows)->toHaveCount(4)
        ->and($rows->pluck('sequence')->all())->toBe([1, 2, 3, 4])
        ->and($rows[2]->due_date->toDateString())->toBe('2026-12-10')
        ->and((float) $rows[1]->paid_amount)->toBe(200.0);
});

it('freezes paid rows, shrinks partial rows, and regenerates remaining balance', function () {
    $student = planTestStudent();
    seedTuition(1500);
    $service = app(InstallmentPlanService::class);
    $alloc = app(InstallmentAllocationService::class);

    ['plan' => $plan] = $service->createPlan($student, [
        'academic_year' => '2098/2099',
        'schedule_type' => 'monthly',
        'generation_mode' => 'count',
        'first_payment_date' => '2026-10-01',
        'down_payment_amount' => 0,
        'installments' => [
            ['due_date' => '2026-10-01', 'amount' => 500],
            ['due_date' => '2026-11-01', 'amount' => 500],
            ['due_date' => '2026-12-01', 'amount' => 500],
        ],
    ], $this->user);

    $alloc->collectPayment($plan, 700, '2026-10-02');

    // Reject regenerating with first_payment_date earlier than latest frozen/shrunk row (2026-11-01)
    expect(fn () => $service->regenerateRemaining($plan, [
        'schedule_type' => 'weekly',
        'generation_mode' => 'count',
        'first_payment_date' => '2026-10-15',
        'count' => 2,
    ]))->toThrow(ValidationException::class);

    $regen = $service->regenerateRemaining($plan, [
        'schedule_type' => 'weekly',
        'generation_mode' => 'count',
        'first_payment_date' => '2026-11-10',
        'count' => 2,
        'grace_days' => 3,
    ]);

    $rows = $regen->fresh('installments')->installments;
    expect($rows)->toHaveCount(4)
        ->and((float) $rows[0]->amount)->toBe(500.0)
        ->and((float) $rows[0]->paid_amount)->toBe(500.0)
        ->and((float) $rows[1]->amount)->toBe(200.0)
        ->and((float) $rows[1]->paid_amount)->toBe(200.0)
        ->and((float) $rows[2]->amount)->toBe(400.0)
        ->and($rows[2]->due_date->toDateString())->toBe('2026-11-10')
        ->and((float) $rows[3]->amount)->toBe(400.0)
        ->and($rows[3]->due_date->toDateString())->toBe('2026-11-17');
});

it('cancels a plan while preserving payment history and allowing a fresh plan, and marks withdrawn plans paused', function () {
    $student = planTestStudent(['withdrawn' => true]);
    seedTuition(1000);
    $service = app(InstallmentPlanService::class);
    $alloc = app(InstallmentAllocationService::class);

    ['plan' => $plan] = $service->createPlan($student, [
        'academic_year' => '2098/2099',
        'schedule_type' => 'monthly',
        'generation_mode' => 'count',
        'first_payment_date' => '2026-10-01',
        'down_payment_amount' => 0,
        'installments' => [['due_date' => '2026-10-01', 'amount' => 1000]],
    ], $this->user);

    $alloc->collectPayment($plan, 300, '2026-10-02');

    $summaryBeforeCancel = $service->getPlanSummary($student, '2098/2099');
    expect($summaryBeforeCancel['active_plan']['is_paused'])->toBeTrue();

    $cancelled = $service->cancelPlan($plan, $this->user);
    expect($cancelled->status)->toBe('cancelled')
        ->and($cancelled->active_scope)->toBeNull()
        ->and($cancelled->cancelled_at)->not->toBeNull()
        ->and($cancelled->cancelled_by)->toBe($this->user->id)
        ->and(Payment::where('student_id', $student->id)->count())->toBe(1);

    ['plan' => $newPlan] = $service->createPlan($student, [
        'academic_year' => '2098/2099',
        'schedule_type' => 'per_semester',
        'generation_mode' => 'count',
        'first_payment_date' => '2026-11-01',
        'down_payment_amount' => 0,
        'installments' => [
            ['due_date' => '2026-11-01', 'amount' => 350],
            ['due_date' => '2027-03-01', 'amount' => 350],
        ],
    ], $this->user);

    expect($newPlan->status)->toBe('active')
        ->and($newPlan->id)->not->toBe($cancelled->id);
});

it('prevents allocation theft on same-date reorders, partial rows, and backdated rebalance append', function () {
    $student = planTestStudent();
    seedTuition(1500);
    $service = app(InstallmentPlanService::class);
    $alloc = app(InstallmentAllocationService::class);

    ['plan' => $plan] = $service->createPlan($student, [
        'academic_year' => '2098/2099',
        'schedule_type' => 'monthly',
        'generation_mode' => 'count',
        'first_payment_date' => '2026-10-01',
        'down_payment_amount' => 0,
        'installments' => [
            ['due_date' => '2026-10-01', 'amount' => 500],
            ['due_date' => '2026-11-01', 'amount' => 500],
            ['due_date' => '2026-12-01', 'amount' => 500],
        ],
    ], $this->user);

    $alloc->collectPayment($plan, 700, '2026-10-02');
    $inst = $plan->fresh('installments')->installments;

    // 1. Same-date unpaid row placed BEFORE paid row must still sort AFTER paid row
    $updated = $service->updateInstallments($plan, [
        ['due_date' => '2026-11-01', 'amount' => 200],
        ['id' => $inst[0]->id, 'due_date' => '2026-10-01', 'amount' => 500],
        ['id' => $inst[1]->id, 'due_date' => '2026-11-01', 'amount' => 500],
        ['id' => $inst[2]->id, 'due_date' => '2026-12-01', 'amount' => 300],
    ]);
    $after = $updated->fresh('installments')->installments;
    expect($after->firstWhere('id', $inst[0]->id)->paid_amount)->toEqual(500.0)
        ->and($after->firstWhere('id', $inst[1]->id)->paid_amount)->toEqual(200.0);

    // 2. Unpaid row moved before partial row (2026-11-01) is rejected
    expect(fn () => $service->updateInstallments($plan, [
        ['id' => $inst[0]->id, 'due_date' => '2026-10-01', 'amount' => 500],
        ['id' => $inst[1]->id, 'due_date' => '2026-11-01', 'amount' => 500],
        ['id' => $inst[2]->id, 'due_date' => '2026-10-15', 'amount' => 500],
    ]))->toThrow(ValidationException::class);

    // 3. Rebalance append backdated earlier than partial/paid row is rejected
    DB::table('extra_dues')->insert([
        'student_id' => $student->id, 'value' => 200, 'academic_year' => '2098/2099',
        'note' => 'رحلة', 'created_at' => now(), 'updated_at' => now(),
    ]);
    expect(fn () => $service->rebalancePlan($plan, 'append', '2026-09-01'))
        ->toThrow(ValidationException::class);
});

it('rejects sub-piaster and 0.01 mismatch sums and forwards actor to down-payment batch', function () {
    $student = planTestStudent();
    seedTuition(1000);
    $service = app(InstallmentPlanService::class);
    $actor = User::factory()->create(['email' => 'actor_'.uniqid().'@example.com']);

    // 0.01 mismatch rejected in createPlan
    expect(fn () => $service->createPlan($student, [
        'academic_year' => '2098/2099',
        'schedule_type' => 'monthly',
        'generation_mode' => 'count',
        'first_payment_date' => '2026-10-01',
        'down_payment_amount' => 0,
        'installments' => [['due_date' => '2026-10-01', 'amount' => 999.99]],
    ], $actor))->toThrow(ValidationException::class);

    // Valid plan forwards explicit $actor to down_payment_batch
    ['plan' => $plan, 'down_payment_batch' => $batch] = $service->createPlan($student, [
        'academic_year' => '2098/2099',
        'schedule_type' => 'monthly',
        'generation_mode' => 'count',
        'first_payment_date' => '2026-10-01',
        'down_payment_amount' => 200,
        'installments' => [['due_date' => '2026-10-01', 'amount' => 800]],
    ], $actor);

    expect($batch->recipient_id)->toBe($actor->id);

    // regenerateRemaining rejects sub-piaster 0.004 row
    expect(fn () => $service->regenerateRemaining($plan, [
        'schedule_type' => 'monthly',
        'generation_mode' => 'count',
        'first_payment_date' => '2026-11-01',
        'installments' => [
            ['due_date' => '2026-11-01', 'amount' => 0.004],
            ['due_date' => '2026-12-01', 'amount' => 800],
        ],
    ]))->toThrow(ValidationException::class);
});
