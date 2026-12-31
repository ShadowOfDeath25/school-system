<?php

use App\Enums\PaymentType;
use App\Models\AcademicYear;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

uses(DatabaseTransactions::class);

function actingAsPaymentsManager(): User
{
    $user = User::factory()->create(['email' => 'pm_'.uniqid().'@example.com']);
    Permission::firstOrCreate(['name' => 'update payments', 'guard_name' => 'web']);
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    $user->givePermissionTo('update payments');
    Sanctum::actingAs($user);

    return $user;
}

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

    DB::table('payment_values')->insert([
        ['type' => PaymentType::ADMINISTRATIVE->value, 'value' => 200, 'academic_year' => '2098/2099', 'language' => 'عربي', 'level' => 'ابتدائي', 'created_at' => now(), 'updated_at' => now()],
        ['type' => PaymentType::TUITION->value, 'value' => 1000, 'academic_year' => '2098/2099', 'language' => 'عربي', 'level' => 'ابتدائي', 'created_at' => now(), 'updated_at' => now()],
    ]);
});

it('requires authentication and update payments permission', function () {
    $this->getJson("/api/students/{$this->student->id}/installment-plan?academic_year=2098/2099")
        ->assertUnauthorized();

    $plainUser = User::factory()->create(['email' => 'plain_'.uniqid().'@example.com']);
    Sanctum::actingAs($plainUser);

    $this->getJson("/api/students/{$this->student->id}/installment-plan?academic_year=2098/2099")
        ->assertForbidden();
});

it('executes the full installment plan lifecycle via HTTP endpoints', function () {
    actingAsPaymentsManager();

    // 1. Preview
    $previewRes = $this->postJson("/api/students/{$this->student->id}/installment-plan/preview", [
        'academic_year' => '2098/2099',
        'schedule_type' => 'monthly',
        'generation_mode' => 'count',
        'first_payment_date' => '2026-10-01',
        'down_payment_amount' => 200,
        'count' => 2,
    ])->assertOk()
        ->assertJsonPath('actual_remaining', 1200)
        ->assertJsonPath('net_to_schedule', 1000)
        ->assertJsonCount(2, 'installments');

    // 2. Store (with down payment)
    $storeRes = $this->postJson("/api/students/{$this->student->id}/installment-plan", [
        'academic_year' => '2098/2099',
        'schedule_type' => 'monthly',
        'generation_mode' => 'count',
        'first_payment_date' => '2026-10-01',
        'down_payment_amount' => 200,
        'down_payment_date' => '2026-09-20',
        'grace_days' => 5,
        'notes' => 'اتفاقية أولية',
        'installments' => $previewRes->json('installments'),
    ])->assertCreated()
        ->assertJsonStructure(['plan', 'down_payment_batch']);

    $planId = $storeRes->json('plan.id');

    // 3. Show
    $showRes = $this->getJson("/api/students/{$this->student->id}/installment-plan?academic_year=2098/2099")
        ->assertOk()
        ->assertJsonPath('active_plan.id', $planId)
        ->assertJsonPath('active_plan.drift', 0)
        ->assertJsonCount(1, 'payment_batches');

    $installments = $showRes->json('active_plan.installments');

    // 4. Inline update
    $this->putJson("/api/installment-plans/{$planId}/installments", [
        'grace_days' => 7,
        'installments' => [
            ['id' => $installments[0]['id'], 'due_date' => '2026-10-05', 'amount' => 400],
            ['id' => $installments[1]['id'], 'due_date' => '2026-11-05', 'amount' => 600],
        ],
    ])->assertOk()
        ->assertJsonPath('grace_days', 7);

    // 5. Mid-year extra due + rebalance
    DB::table('extra_dues')->insert([
        'student_id' => $this->student->id,
        'value' => 200,
        'academic_year' => '2098/2099',
        'note' => 'رحلة',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $this->postJson("/api/installment-plans/{$planId}/rebalance", [
        'strategy' => 'append',
        'append_due_date' => '2026-12-05',
    ])->assertOk()
        ->assertJsonCount(3, 'installments');

    // 6. Collect unified payment
    $collectRes = $this->postJson("/api/installment-plans/{$planId}/payments", [
        'value' => 500,
        'date' => '2026-10-06',
        'notes' => 'سداد قسط',
    ])->assertCreated()
        ->assertJsonPath('total_amount', 500)
        ->assertJsonStructure(['id', 'installment_plan_id', 'total_amount', 'payment_date', 'recipient', 'student' => ['id', 'full_name', 'nid', 'classroom'], 'allocations']);

    $batchId = $collectRes->json('id');

    // 7. Fetch unified batch receipt
    $this->getJson("/api/installment-payment-batches/{$batchId}")
        ->assertOk()
        ->assertJsonPath('id', $batchId)
        ->assertJsonPath('total_amount', 500);

    // 8. Printable agreement PDF
    $pdfRes = $this->getJson("/api/installment-plans/{$planId}/pdf")
        ->assertOk()
        ->assertJsonStructure(['uuid', 'preview_url']);

    $pdfPath = storage_path('app/reports/'.$pdfRes->json('uuid').'.pdf');
    expect(file_exists($pdfPath))->toBeTrue();

    // 9. Regenerate remaining
    $this->postJson("/api/installment-plans/{$planId}/regenerate", [
        'schedule_type' => 'per_semester',
        'generation_mode' => 'count',
        'first_payment_date' => '2026-11-15',
        'count' => 2,
    ])->assertOk();

    // 10. Cancel plan
    $this->postJson("/api/installment-plans/{$planId}/cancel")
        ->assertOk()
        ->assertJsonPath('status', 'cancelled');
});

it('rejects overpayment and invalid schedule payloads with 422', function () {
    actingAsPaymentsManager();

    // Missing academic_year
    $this->getJson("/api/students/{$this->student->id}/installment-plan")
        ->assertUnprocessable()
        ->assertJsonValidationErrors('academic_year');

    // Invalid schedule_type & negative grace_days
    $this->postJson("/api/students/{$this->student->id}/installment-plan", [
        'academic_year' => '2098/2099',
        'schedule_type' => 'yearly',
        'generation_mode' => 'count',
        'first_payment_date' => '2026-10-01',
        'grace_days' => -2,
        'installments' => [['due_date' => '2026-10-01', 'amount' => 1200]],
    ])->assertUnprocessable()
        ->assertJsonValidationErrors(['schedule_type', 'grace_days']);

    // Create valid plan then try overpayment
    $planId = $this->postJson("/api/students/{$this->student->id}/installment-plan", [
        'academic_year' => '2098/2099',
        'schedule_type' => 'monthly',
        'generation_mode' => 'count',
        'first_payment_date' => '2026-10-01',
        'down_payment_amount' => 0,
        'installments' => [['due_date' => '2026-10-01', 'amount' => 1200]],
    ])->assertCreated()->json('plan.id');

    $this->postJson("/api/installment-plans/{$planId}/payments", [
        'value' => 1500,
        'date' => '2026-10-01',
    ])->assertUnprocessable()
        ->assertJsonPath('errors.value.0', 'المبلغ المدفوع يتجاوز إجمالي المتبقي على الطالب');
});
