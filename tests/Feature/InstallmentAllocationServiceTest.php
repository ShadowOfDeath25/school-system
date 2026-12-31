<?php

use App\Enums\InstallmentGenerationMode;
use App\Enums\InstallmentScheduleType;
use App\Enums\PaymentType;
use App\Models\AcademicYear;
use App\Models\Installment;
use App\Models\InstallmentAllocation;
use App\Models\InstallmentPaymentBatch;
use App\Models\InstallmentPlan;
use App\Models\Payment;
use App\Models\Student;
use App\Models\User;
use App\Services\Installment\InstallmentAllocationService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\Sanctum;

uses(DatabaseTransactions::class);

function allocStudent(array $attrs = []): Student
{
    return Student::factory()->create(array_merge([
        'language' => 'عربي',
        'level' => 'ابتدائي',
        'grade' => 6,
        'withdrawn' => false,
    ], $attrs));
}

function allocPlan(Student $student, array $amounts, array $overrides = []): InstallmentPlan
{
    $total = array_sum($amounts);
    $plan = InstallmentPlan::create(array_merge([
        'student_id' => $student->id,
        'academic_year' => '2098/2099',
        'status' => 'active',
        'active_scope' => InstallmentPlan::activeScopeKey($student->id, '2098/2099'),
        'schedule_type' => InstallmentScheduleType::Monthly,
        'generation_mode' => InstallmentGenerationMode::Count,
        'first_payment_date' => '2026-10-01',
        'down_payment_amount' => 0,
        'grace_days' => 0,
        'total_scheduled_amount' => $total,
        'baseline_remaining_amount' => $total,
        'payments_watermark_id' => null,
    ], $overrides));

    foreach ($amounts as $i => $amount) {
        Installment::create([
            'installment_plan_id' => $plan->id,
            'sequence' => $i + 1,
            'due_date' => now()->setDate(2026, 10 + $i, 1)->toDateString(),
            'amount' => $amount,
            'paid_amount' => 0,
        ]);
    }

    return $plan->fresh('installments');
}

function seedStudentAllFees(Student $student): void
{
    DB::table('payment_values')->insert([
        ['type' => PaymentType::ADMINISTRATIVE->value, 'value' => 200, 'academic_year' => '2098/2099', 'language' => 'عربي', 'level' => 'ابتدائي', 'created_at' => now(), 'updated_at' => now()],
        ['type' => PaymentType::TUITION->value, 'value' => 1000, 'academic_year' => '2098/2099', 'language' => 'عربي', 'level' => 'ابتدائي', 'created_at' => now(), 'updated_at' => now()],
    ]);

    $bookId = DB::table('books')->insertGetId([
        'type' => 'عربي', 'level' => 'ابتدائي', 'imported_quantity' => 10, 'available_quantity' => 9,
        'grade' => 6, 'semester' => 'الأول', 'language' => 'عربي', 'academic_year' => '2098/2099',
        'buy_price' => 200, 'price' => 300, 'created_at' => now(), 'updated_at' => now(),
    ]);
    DB::table('book_purchases')->insert([
        'book_id' => $bookId, 'quantity' => 1, 'student_id' => $student->id, 'paid' => false,
        'created_at' => now(), 'updated_at' => now(),
    ]);

    $uniformId = DB::table('uniforms')->insertGetId([
        'type' => 'شتوي', 'size' => 'M', 'academic_year' => '2098/2099', 'imported_quantity' => 10,
        'available_quantity' => 9, 'level' => 'ابتدائي', 'piece' => 'قميص', 'buy_price' => 100,
        'sell_price' => 150, 'created_at' => now(), 'updated_at' => now(),
    ]);
    DB::table('uniform_purchases')->insert([
        'uniform_id' => $uniformId, 'quantity' => 1, 'student_id' => $student->id, 'paid' => false,
        'created_at' => now(), 'updated_at' => now(),
    ]);

    DB::table('extra_dues')->insert([
        'student_id' => $student->id, 'value' => 100, 'academic_year' => '2098/2099',
        'note' => 'نشاط', 'created_at' => now(), 'updated_at' => now(),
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

    $this->user = User::factory()->create(['email' => 'alloc_'.uniqid().'@example.com']);
    Sanctum::actingAs($this->user);
});

it('auto-splits unified payments across fee types in strict priority order', function () {
    $student = allocStudent();
    seedStudentAllFees($student); // Admin 200, Tuition 1000, Books 300, Uniform 150, Extra 100 = 1750
    $plan = allocPlan($student, [600, 600, 550]);

    $service = app(InstallmentAllocationService::class);
    $batch = $service->collectPayment($plan, 550, '2026-10-05', 'دفعة أولى');

    expect($batch)->toBeInstanceOf(InstallmentPaymentBatch::class)
        ->and((float) $batch->total_amount)->toBe(550.0)
        ->and($batch->recipient_id)->toBe($this->user->id);

    $payments = Payment::where('installment_payment_batch_id', $batch->id)->orderBy('id')->get();
    expect($payments)->toHaveCount(2)
        ->and($payments[0]->type)->toBe(PaymentType::ADMINISTRATIVE->value)
        ->and((float) $payments[0]->value)->toBe(200.0)
        ->and($payments[1]->type)->toBe(PaymentType::TUITION->value)
        ->and((float) $payments[1]->value)->toBe(350.0);
});

it('routes overflow to withdrawal fee only after all other fee types for withdrawn students', function () {
    $student = allocStudent(['withdrawn' => true]);
    DB::table('payment_values')->insert([
        ['type' => PaymentType::ADMINISTRATIVE->value, 'value' => 100, 'academic_year' => '2098/2099', 'language' => 'عربي', 'level' => 'ابتدائي', 'created_at' => now(), 'updated_at' => now()],
        ['type' => PaymentType::TUITION->value, 'value' => 200, 'academic_year' => '2098/2099', 'language' => 'عربي', 'level' => 'ابتدائي', 'created_at' => now(), 'updated_at' => now()],
        ['type' => PaymentType::WITHDRAWAL->value, 'value' => 150, 'academic_year' => '2098/2099', 'language' => null, 'level' => null, 'created_at' => now(), 'updated_at' => now()],
    ]);
    $plan = allocPlan($student, [450]);

    $batch = app(InstallmentAllocationService::class)->collectPayment($plan, 400, '2026-10-05');
    $payments = Payment::where('installment_payment_batch_id', $batch->id)->orderBy('id')->get();

    expect($payments->pluck('value', 'type')->map(fn ($v) => (float) $v)->all())->toBe([
        PaymentType::ADMINISTRATIVE->value => 100.0,
        PaymentType::TUITION->value => 200.0,
        PaymentType::WITHDRAWAL->value => 100.0,
    ]);
});

it('blocks overpayment exceeding live remaining balance with Arabic validation message', function () {
    $student = allocStudent();
    seedStudentAllFees($student); // total 1750
    $plan = allocPlan($student, [1750]);

    $service = app(InstallmentAllocationService::class);
    $caught = null;
    try {
        $service->collectPayment($plan, 1750.01, '2026-10-05');
    } catch (ValidationException $e) {
        $caught = $e;
    }

    expect($caught)->not->toBeNull()
        ->and($caught->errors()['value'][0])->toBe('المبلغ المدفوع يتجاوز إجمالي المتبقي على الطالب')
        ->and(InstallmentPaymentBatch::where('installment_plan_id', $plan->id)->count())->toBe(0)
        ->and(Payment::where('student_id', $student->id)->count())->toBe(0);
});

it('never double-counts pre-plan watermark payments or down-payment batches', function () {
    $student = allocStudent();
    DB::table('payment_values')->insert([
        ['type' => PaymentType::TUITION->value, 'value' => 1500, 'academic_year' => '2098/2099', 'language' => 'عربي', 'level' => 'ابتدائي', 'created_at' => now(), 'updated_at' => now()],
    ]);

    $prePlan = Payment::create([
        'academic_year' => '2098/2099',
        'type' => PaymentType::TUITION->value,
        'value' => 300,
        'student_id' => $student->id,
        'level' => 'ابتدائي',
        'date' => '2026-09-01',
    ]);

    $plan = allocPlan($student, [500, 500], ['payments_watermark_id' => $prePlan->id]);

    $service = app(InstallmentAllocationService::class);
    $service->collectPayment($plan, 200, '2026-09-15', 'مقدم', isDownPayment: true);
    $service->reconcilePlan($plan);

    $installments = $plan->fresh('installments')->installments;
    expect((float) $installments[0]->paid_amount)->toBe(0.0)
        ->and((float) $installments[1]->paid_amount)->toBe(0.0)
        ->and(InstallmentAllocation::where('installment_plan_id', $plan->id)->count())->toBe(0);
});

it('allocates FIFO with partial settlement and spillover across installments', function () {
    $student = allocStudent();
    DB::table('payment_values')->insert([
        ['type' => PaymentType::TUITION->value, 'value' => 1500, 'academic_year' => '2098/2099', 'language' => 'عربي', 'level' => 'ابتدائي', 'created_at' => now(), 'updated_at' => now()],
    ]);
    $plan = allocPlan($student, [500, 500, 500]);

    app(InstallmentAllocationService::class)->collectPayment($plan, 700, '2026-10-05');

    $installments = $plan->fresh('installments')->installments;
    expect((float) $installments[0]->paid_amount)->toBe(500.0)
        ->and($installments[0]->paid_at->toDateString())->toBe('2026-10-05')
        ->and((float) $installments[1]->paid_amount)->toBe(200.0)
        ->and($installments[1]->paid_at)->toBeNull()
        ->and((float) $installments[2]->paid_amount)->toBe(0.0)
        ->and(InstallmentAllocation::where('installment_plan_id', $plan->id)->orderBy('installment_id')->pluck('amount')->map(fn ($v) => (float) $v)->all())->toBe([500.0, 200.0]);
});

it('re-runs waterfall allocations via PaymentObserver on backdated create, edit, and delete', function () {
    $student = allocStudent();
    DB::table('payment_values')->insert([
        ['type' => PaymentType::TUITION->value, 'value' => 1500, 'academic_year' => '2098/2099', 'language' => 'عربي', 'level' => 'ابتدائي', 'created_at' => now(), 'updated_at' => now()],
    ]);
    $plan = allocPlan($student, [500, 500, 500]);

    $laterPayment = Payment::create([
        'academic_year' => '2098/2099',
        'type' => PaymentType::TUITION->value,
        'value' => 300,
        'student_id' => $student->id,
        'level' => 'ابتدائي',
        'date' => '2026-10-05',
    ]);

    $backdated = Payment::create([
        'academic_year' => '2098/2099',
        'type' => PaymentType::TUITION->value,
        'value' => 500,
        'student_id' => $student->id,
        'level' => 'ابتدائي',
        'date' => '2026-09-20',
    ]);

    // Backdated payment (2026-09-20) fills Installment #1 completely with paid_at = 2026-09-20
    $inst = $plan->fresh('installments')->installments;
    expect((float) $inst[0]->paid_amount)->toBe(500.0)
        ->and($inst[0]->paid_at->toDateString())->toBe('2026-09-20')
        ->and((float) $inst[1]->paid_amount)->toBe(300.0);

    // Edit value down
    $backdated->update(['value' => 100]);
    $inst = $plan->fresh('installments')->installments;
    expect((float) $inst[0]->paid_amount)->toBe(400.0)
        ->and($inst[0]->paid_at)->toBeNull()
        ->and((float) $inst[1]->paid_amount)->toBe(0.0);

    // Delete backdated payment
    $backdated->delete();
    $inst = $plan->fresh('installments')->installments;
    expect((float) $inst[0]->paid_amount)->toBe(300.0)
        ->and(InstallmentAllocation::where('installment_plan_id', $plan->id)->count())->toBe(1);

    // Delete remaining payment
    $laterPayment->delete();
    $inst = $plan->fresh('installments')->installments;
    expect((float) $inst[0]->paid_amount)->toBe(0.0)
        ->and(InstallmentAllocation::where('installment_plan_id', $plan->id)->count())->toBe(0);
});

it('reconciles both old and new plans when a payment moves across academic years', function () {
    AcademicYear::firstOrCreate(['name' => '2099/2100'], ['active' => false]);
    $student = allocStudent();
    $planOld = allocPlan($student, [500], ['academic_year' => '2098/2099', 'active_scope' => InstallmentPlan::activeScopeKey($student->id, '2098/2099')]);
    $planNew = allocPlan($student, [500], ['academic_year' => '2099/2100', 'active_scope' => InstallmentPlan::activeScopeKey($student->id, '2099/2100')]);

    $payment = Payment::create([
        'academic_year' => '2098/2099',
        'type' => PaymentType::TUITION->value,
        'value' => 250,
        'student_id' => $student->id,
        'level' => 'ابتدائي',
        'date' => '2026-10-05',
    ]);

    expect((float) $planOld->fresh('installments')->installments[0]->paid_amount)->toBe(250.0)
        ->and((float) $planNew->fresh('installments')->installments[0]->paid_amount)->toBe(0.0);

    $payment->update(['academic_year' => '2099/2100']);

    expect((float) $planOld->fresh('installments')->installments[0]->paid_amount)->toBe(0.0)
        ->and((float) $planNew->fresh('installments')->installments[0]->paid_amount)->toBe(250.0);
});

it('suppresses PaymentObserver during withoutObserverReconciliation', function () {
    $student = allocStudent();
    $plan = allocPlan($student, [500]);
    $service = app(InstallmentAllocationService::class);

    $service->withoutObserverReconciliation(function () use ($student) {
        expect(InstallmentAllocationService::isObserverSuppressed())->toBeTrue();
        Payment::create([
            'academic_year' => '2098/2099',
            'type' => PaymentType::TUITION->value,
            'value' => 200,
            'student_id' => $student->id,
            'level' => 'ابتدائي',
            'date' => '2026-10-05',
        ]);
    });

    expect(InstallmentAllocationService::isObserverSuppressed())->toBeFalse()
        ->and((float) $plan->fresh('installments')->installments[0]->paid_amount)->toBe(0.0);
});

it('caps collection against net total remaining when a post-payment exemption makes tuition negative', function () {
    $student = allocStudent();
    DB::table('payment_values')->insert([
        ['type' => PaymentType::TUITION->value, 'value' => 1000, 'academic_year' => '2098/2099', 'language' => 'عربي', 'level' => 'ابتدائي', 'created_at' => now(), 'updated_at' => now()],
    ]);
    DB::table('extra_dues')->insert([
        'student_id' => $student->id, 'value' => 300, 'academic_year' => '2098/2099',
        'note' => 'نشاط', 'created_at' => now(), 'updated_at' => now(),
    ]);
    // Student paid 500 tuition, then received 800 exemption -> TUITION remaining = -300, EXTRA_DUES remaining = +300 -> net = 0
    Payment::create([
        'academic_year' => '2098/2099',
        'type' => PaymentType::TUITION->value,
        'value' => 500,
        'student_id' => $student->id,
        'level' => 'ابتدائي',
        'date' => '2026-09-01',
    ]);
    DB::table('exemptions')->insert([
        'student_id' => $student->id, 'type' => 'خصم', 'value' => 800,
        'created_at' => now(), 'updated_at' => now(),
    ]);
    $plan = allocPlan($student, [300]);

    expect(fn () => app(InstallmentAllocationService::class)->collectPayment($plan, 100, '2026-10-05'))
        ->toThrow(ValidationException::class);
});

it('syncs batch total_amount and plan down_payment_amount when batch-linked payments are edited or deleted', function () {
    $student = allocStudent();
    seedStudentAllFees($student);
    $plan = allocPlan($student, [1500], ['down_payment_amount' => 0]);

    $service = app(InstallmentAllocationService::class);
    $downBatch = $service->collectPayment($plan, 300, '2026-09-15', 'مقدم', isDownPayment: true);
    $plan->forceFill(['down_payment_amount' => 300])->save();

    $downPayments = Payment::where('installment_payment_batch_id', $downBatch->id)->orderBy('id')->get();
    $downPayments[0]->update(['value' => 150]); // Admin 200 -> 150

    expect((float) $downBatch->fresh()->total_amount)->toBe(250.0)
        ->and((float) $plan->fresh()->down_payment_amount)->toBe(250.0);

    $regularBatch = $service->collectPayment($plan, 200, '2026-10-05');
    $regPayments = Payment::where('installment_payment_batch_id', $regularBatch->id)->orderBy('id')->get();
    $regPayments[0]->delete(); // deletes Admin 50 slice, leaving Tuition 150 slice
    expect((float) $regularBatch->fresh()->total_amount)->toBe(150.0);

    $regPayments[1]->delete(); // deletes last slice, removing empty batch
    expect(InstallmentPaymentBatch::find($regularBatch->id))->toBeNull();
});

it('blocks moving batch-linked payments via API, detaches on direct move, and keeps batch alive when sum is zero', function () {
    $studentA = allocStudent();
    $studentB = allocStudent();
    seedStudentAllFees($studentA);
    $planA = allocPlan($studentA, [1500]);

    $service = app(InstallmentAllocationService::class);
    $batch = $service->collectPayment($planA, 300, '2026-10-05'); // Admin 200 + Tuition 100
    $rows = Payment::where('installment_payment_batch_id', $batch->id)->orderBy('id')->get();

    // Grant update payments permission for HTTP PUT
    \Spatie\Permission\Models\Permission::firstOrCreate(['name' => 'update payments', 'guard_name' => 'web']);
    app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    $this->user->givePermissionTo('update payments');

    $this->putJson("/api/payments/{$rows[0]->id}", [
        'student_id' => $studentB->id,
    ])->assertUnprocessable()->assertJsonValidationErrors('student_id');

    // Editing values to sum to 0 keeps the batch alive while rows exist
    $rows[0]->update(['value' => 0]);
    $rows[1]->update(['value' => 0]);
    expect(InstallmentPaymentBatch::find($batch->id))->not->toBeNull()
        ->and((float) $batch->fresh()->total_amount)->toBe(0.0);

    // Direct model move detaches installment_payment_batch_id and removes old batch when empty
    $rows[0]->update(['student_id' => $studentB->id]);
    expect($rows[0]->fresh()->installment_payment_batch_id)->toBeNull()
        ->and(InstallmentPaymentBatch::find($batch->id))->not->toBeNull();
});
