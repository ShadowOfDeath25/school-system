<?php

use App\Enums\InstallmentGenerationMode;
use App\Enums\InstallmentScheduleType;
use App\Enums\InstallmentStatus;
use App\Enums\PaymentType;
use App\Models\AcademicYear;
use App\Models\Classroom;
use App\Models\Guardian;
use App\Models\Installment;
use App\Models\InstallmentPlan;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

uses(DatabaseTransactions::class);

function actingAsGuardianInstallmentsReporter(): User
{
    $user = User::factory()->create(['email' => 'gi_'.uniqid().'@example.com']);
    Permission::firstOrCreate(['name' => 'view payment-reports', 'guard_name' => 'web']);
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    $user->givePermissionTo('view payment-reports');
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

    $this->classroom = Classroom::factory()->create([
        'name' => '4/1-gi-'.uniqid(),
        'level' => 'ابتدائي',
        'grade' => 4,
        'language' => 'عربي',
        'academic_year' => '2098/2099',
        'max_capacity' => 40,
    ]);

    DB::table('payment_values')->insert([
        'type' => PaymentType::TUITION->value,
        'value' => 1000,
        'academic_year' => '2098/2099',
        'language' => 'عربي',
        'level' => 'ابتدائي',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
});

it('requires authentication and view payment-reports permission', function () {
    $guardian = Guardian::factory()->create();

    $this->getJson("/api/reports/payments/guardian-installments?guardian_id={$guardian->id}&academic_year=2098/2099")
        ->assertUnauthorized();

    $plain = User::factory()->create(['email' => 'nogi_'.uniqid().'@example.com']);
    Sanctum::actingAs($plain);

    $this->getJson("/api/reports/payments/guardian-installments?guardian_id={$guardian->id}&academic_year=2098/2099")
        ->assertForbidden();
});

it('validates required guardian_id and academic_year', function () {
    actingAsGuardianInstallmentsReporter();

    $this->getJson('/api/reports/payments/guardian-installments')
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['guardian_id', 'academic_year']);
});

it('returns unified chronological timeline, per-child rollups, summary KPIs, and status filtering', function () {
    actingAsGuardianInstallmentsReporter();

    $guardian = Guardian::factory()->create(['phone_number' => '01012345678']);

    $childA = Student::factory()->create([
        'classroom_id' => $this->classroom->id,
        'language' => 'عربي', 'level' => 'ابتدائي', 'grade' => 4,
        'withdrawn' => false, 'transferred_out' => false,
        'guardian_id' => $guardian->id,
    ]);
    DB::table('parent_student')->insert(['parent_id' => $guardian->id, 'student_id' => $childA->id, 'created_at' => now(), 'updated_at' => now()]);

    $childB = Student::factory()->create([
        'classroom_id' => $this->classroom->id,
        'language' => 'عربي', 'level' => 'ابتدائي', 'grade' => 4,
        'withdrawn' => true, 'transferred_out' => false,
        'guardian_id' => $guardian->id,
    ]);
    DB::table('parent_student')->insert(['parent_id' => $guardian->id, 'student_id' => $childB->id, 'created_at' => now(), 'updated_at' => now()]);

    $childNoPlan = Student::factory()->create([
        'classroom_id' => $this->classroom->id,
        'language' => 'عربي', 'level' => 'ابتدائي', 'grade' => 4,
        'withdrawn' => false, 'transferred_out' => false,
        'guardian_id' => $guardian->id,
    ]);
    DB::table('parent_student')->insert(['parent_id' => $guardian->id, 'student_id' => $childNoPlan->id, 'created_at' => now(), 'updated_at' => now()]);

    $planA = InstallmentPlan::create([
        'student_id' => $childA->id, 'academic_year' => '2098/2099', 'status' => 'active',
        'active_scope' => InstallmentPlan::activeScopeKey($childA->id, '2098/2099'),
        'schedule_type' => InstallmentScheduleType::Monthly, 'generation_mode' => InstallmentGenerationMode::Count,
        'first_payment_date' => '2026-09-01', 'down_payment_amount' => 0, 'grace_days' => 5,
        'total_scheduled_amount' => 1000, 'baseline_remaining_amount' => 1000,
    ]);
    Installment::create(['installment_plan_id' => $planA->id, 'sequence' => 1, 'due_date' => '2026-09-01', 'amount' => 400, 'paid_amount' => 400, 'paid_at' => '2026-09-01']);
    Installment::create(['installment_plan_id' => $planA->id, 'sequence' => 2, 'due_date' => '2026-10-01', 'amount' => 600, 'paid_amount' => 100]);

    $planB = InstallmentPlan::create([
        'student_id' => $childB->id, 'academic_year' => '2098/2099', 'status' => 'active',
        'active_scope' => InstallmentPlan::activeScopeKey($childB->id, '2098/2099'),
        'schedule_type' => InstallmentScheduleType::PerSemester, 'generation_mode' => InstallmentGenerationMode::Count,
        'first_payment_date' => '2026-09-15', 'down_payment_amount' => 0, 'grace_days' => 0,
        'total_scheduled_amount' => 800, 'baseline_remaining_amount' => 800,
    ]);
    Installment::create(['installment_plan_id' => $planB->id, 'sequence' => 1, 'due_date' => '2026-09-15', 'amount' => 300, 'paid_amount' => 0]);
    Installment::create(['installment_plan_id' => $planB->id, 'sequence' => 2, 'due_date' => '2026-11-15', 'amount' => 500, 'paid_amount' => 0]);

    // as_of = 2026-10-06: childA#1 paid (400), childB#1 overdue (300, paused), childA#2 within_grace (500 rem), childB#2 upcoming (500 rem)
    $res = $this->getJson("/api/reports/payments/guardian-installments?guardian_id={$guardian->id}&academic_year=2098/2099&as_of=2026-10-06")
        ->assertOk()
        ->assertJsonPath('parent.id', $guardian->id)
        ->assertJsonPath('summary.total_scheduled', 1800)
        ->assertJsonPath('summary.total_paid', 500)
        ->assertJsonPath('summary.total_remaining', 1300)
        ->assertJsonPath('summary.overdue_count', 1)
        ->assertJsonPath('summary.overdue_amount', 300)
        ->assertJsonPath('summary.upcoming_count', 2)
        ->assertJsonPath('summary.upcoming_amount', 1000)
        ->assertJsonPath('summary.next_due_date', '2026-09-15')
        ->assertJsonPath('summary.children_with_plan_count', 2)
        ->assertJsonPath('summary.children_without_plan_count', 1)
        ->assertJsonCount(4, 'installments')
        ->assertJsonCount(3, 'children');

    $dueDates = array_column($res->json('installments'), 'due_date');
    expect($dueDates)->toBe(['2026-09-01', '2026-09-15', '2026-10-01', '2026-11-15']);

    $rowB1 = $res->json('installments.1');
    expect($rowB1['is_paused'])->toBeTrue()
        ->and($rowB1['status'])->toBe(InstallmentStatus::Overdue->value)
        ->and($res->json('installments.0.classroom_display'))->toBe("{$this->classroom->name} ابتدائي")
        ->and($res->json('children.0.classroom_display'))->toBe("{$this->classroom->name} ابتدائي");

    // status=overdue keeps summary across all installments, filters timeline to overdue only
    $this->getJson("/api/reports/payments/guardian-installments?guardian_id={$guardian->id}&academic_year=2098/2099&as_of=2026-10-06&status=overdue")
        ->assertOk()
        ->assertJsonPath('summary.total_scheduled', 1800)
        ->assertJsonCount(1, 'installments')
        ->assertJsonPath('installments.0.student_id', $childB->id);

    // status=paid
    $this->getJson("/api/reports/payments/guardian-installments?guardian_id={$guardian->id}&academic_year=2098/2099&as_of=2026-10-06&status=paid")
        ->assertOk()
        ->assertJsonCount(1, 'installments')
        ->assertJsonPath('installments.0.student_id', $childA->id);

    // PDF & Excel exports
    $pdfRes = $this->getJson("/api/reports/payments/guardian-installments?guardian_id={$guardian->id}&academic_year=2098/2099&as_of=2026-10-06&export=pdf")
        ->assertOk()
        ->assertJsonStructure(['uuid', 'preview_url']);
    expect(file_exists(storage_path('app/reports/'.$pdfRes->json('uuid').'.pdf')))->toBeTrue();

    $excelRes = $this->get("/api/reports/payments/guardian-installments?guardian_id={$guardian->id}&academic_year=2098/2099&as_of=2026-10-06&export=excel");
    $excelRes->assertOk();
    expect($excelRes->headers->get('content-type'))->toContain('application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');

    // Filtered PDF/Excel views render filtered subtotal row
    $html = view('reports.guardian_installments', [
        ...$res->json(),
        'status_filter' => 'overdue',
        'title' => 'أقساط ولي الأمر',
        'installments' => [$res->json('installments.1')],
    ])->render();
    expect($html)->toContain('إجمالي المعروض');
});
