<?php

use App\Enums\InstallmentGenerationMode;
use App\Enums\InstallmentScheduleType;
use App\Enums\PaymentType;
use App\Models\AcademicYear;
use App\Models\Classroom;
use App\Models\Installment;
use App\Models\InstallmentPlan;
use App\Models\PaymentValue;
use App\Models\Student;
use App\Models\User;
use App\Services\StudentReportService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

uses(DatabaseTransactions::class);

function actingAsStudentReporter(): User
{
    $user = User::factory()->create(['email' => 'sr_'.uniqid().'@example.com']);
    Permission::firstOrCreate(['name' => 'view student-reports', 'guard_name' => 'web']);
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    $user->givePermissionTo('view student-reports');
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
        'name' => '6/9-arrears-'.uniqid(),
        'level' => 'ابتدائي',
        'grade' => 6,
        'language' => 'عربي',
        'academic_year' => '2098/2099',
        'max_capacity' => 40,
    ]);

    $this->tuitionValue = PaymentValue::create([
        'type' => PaymentType::TUITION->value,
        'value' => 1000,
        'academic_year' => '2098/2099',
        'language' => 'عربي',
        'level' => 'ابتدائي',
    ]);

    // 1. Compliant active-plan student (owes 1000, installment due next month)
    $this->compliant = Student::factory()->create([
        'classroom_id' => $this->classroom->id,
        'language' => 'عربي', 'level' => 'ابتدائي', 'grade' => 6,
        'tuition_id' => $this->tuitionValue->id,
        'withdrawn' => false, 'transferred_out' => false,
    ]);
    $p1 = InstallmentPlan::create([
        'student_id' => $this->compliant->id,
        'academic_year' => '2098/2099',
        'status' => 'active',
        'active_scope' => InstallmentPlan::activeScopeKey($this->compliant->id, '2098/2099'),
        'schedule_type' => InstallmentScheduleType::Monthly,
        'generation_mode' => InstallmentGenerationMode::Count,
        'first_payment_date' => now()->addMonth()->toDateString(),
        'down_payment_amount' => 0,
        'grace_days' => 5,
        'total_scheduled_amount' => 1000,
        'baseline_remaining_amount' => 1000,
    ]);
    Installment::create([
        'installment_plan_id' => $p1->id,
        'sequence' => 1,
        'due_date' => now()->addMonth()->toDateString(),
        'amount' => 1000,
        'paid_amount' => 0,
    ]);

    // 2. Non-compliant active-plan student (owes 1000, 300 overdue past grace period)
    $this->overdue = Student::factory()->create([
        'classroom_id' => $this->classroom->id,
        'language' => 'عربي', 'level' => 'ابتدائي', 'grade' => 6,
        'tuition_id' => $this->tuitionValue->id,
        'withdrawn' => false, 'transferred_out' => false,
    ]);
    $p2 = InstallmentPlan::create([
        'student_id' => $this->overdue->id,
        'academic_year' => '2098/2099',
        'status' => 'active',
        'active_scope' => InstallmentPlan::activeScopeKey($this->overdue->id, '2098/2099'),
        'schedule_type' => InstallmentScheduleType::Monthly,
        'generation_mode' => InstallmentGenerationMode::Count,
        'first_payment_date' => now()->subDays(20)->toDateString(),
        'down_payment_amount' => 0,
        'grace_days' => 3,
        'total_scheduled_amount' => 1000,
        'baseline_remaining_amount' => 1000,
    ]);
    Installment::create([
        'installment_plan_id' => $p2->id,
        'sequence' => 1,
        'due_date' => now()->subDays(20)->toDateString(),
        'amount' => 300,
        'paid_amount' => 0,
    ]);
    Installment::create([
        'installment_plan_id' => $p2->id,
        'sequence' => 2,
        'due_date' => now()->addDays(15)->toDateString(),
        'amount' => 700,
        'paid_amount' => 0,
    ]);

    // 3. No-plan student (owes full 1000)
    $this->noPlan = Student::factory()->create([
        'classroom_id' => $this->classroom->id,
        'language' => 'عربي', 'level' => 'ابتدائي', 'grade' => 6,
        'tuition_id' => $this->tuitionValue->id,
        'withdrawn' => false, 'transferred_out' => false,
    ]);

    // 4. Withdrawn active-plan student with overdue installment
    $this->withdrawnOverdue = Student::factory()->create([
        'classroom_id' => $this->classroom->id,
        'language' => 'عربي', 'level' => 'ابتدائي', 'grade' => 6,
        'tuition_id' => $this->tuitionValue->id,
        'withdrawn' => true, 'transferred_out' => false,
    ]);
    $p4 = InstallmentPlan::create([
        'student_id' => $this->withdrawnOverdue->id,
        'academic_year' => '2098/2099',
        'status' => 'active',
        'active_scope' => InstallmentPlan::activeScopeKey($this->withdrawnOverdue->id, '2098/2099'),
        'schedule_type' => InstallmentScheduleType::Monthly,
        'generation_mode' => InstallmentGenerationMode::Count,
        'first_payment_date' => now()->subDays(20)->toDateString(),
        'down_payment_amount' => 0,
        'grace_days' => 0,
        'total_scheduled_amount' => 500,
        'baseline_remaining_amount' => 500,
    ]);
    Installment::create([
        'installment_plan_id' => $p4->id,
        'sequence' => 1,
        'due_date' => now()->subDays(20)->toDateString(),
        'amount' => 500,
        'paid_amount' => 0,
    ]);
});

it('suppresses compliant active-plan students and caps overdue active-plan students in per-type arrears', function () {
    $service = app(StudentReportService::class);
    $students = $service->getStudentsByClassrooms(
        academicYear: '2098/2099',
        classroom: $this->classroom->id,
        min: 0,
        type: PaymentType::TUITION->value,
        includePayments: true,
    )->keyBy('id');

    expect($students->has($this->compliant->id))->toBeFalse()
        ->and($students->has($this->overdue->id))->toBeTrue()
        ->and((float) $students->get($this->overdue->id)->total_sum)->toBe(1000.0)
        ->and((float) $students->get($this->overdue->id)->remaining_due)->toBe(300.0)
        ->and($students->get($this->overdue->id)->is_installment_capped)->toBeTrue()
        ->and($students->has($this->noPlan->id))->toBeTrue()
        ->and((float) $students->get($this->noPlan->id)->total_sum - (float) ($students->get($this->noPlan->id)->paid_sum ?? 0))->toBe(1000.0);

    $grouped = $service->getArrearsGroupedByGrade(
        academicYear: '2098/2099',
        classroom: $this->classroom->id,
        min: 0,
        type: PaymentType::TUITION->value,
    );
    // Active-plan overdue (1000/300) + noPlan (1000/1000) + withdrawnOverdue (1000/500) => required 3000, remaining 1800
    expect((float) $grouped->first()['totals']['required_sum'])->toBe(3000.0)
        ->and((float) $grouped->first()['totals']['remaining_sum'])->toBe(1800.0);
});

it('returns only overdue active-plan students in overdue installments mode and respects include_inactive', function () {
    $service = app(StudentReportService::class);

    $defaultGrouped = $service->getOverdueInstallmentStudentsGroupedByClassrooms(
        academicYear: '2098/2099',
        classroom: $this->classroom->id,
        min: 0,
    );
    $defaultIds = $defaultGrouped->flatMap(fn ($g) => $g['students']->flatten())->pluck('id')->all();

    expect($defaultIds)->toBe([$this->overdue->id]);

    $overdueRow = $defaultGrouped->first()['students']->first()->first();
    expect((float) $overdueRow->overdue_amount)->toBe(300.0)
        ->and((int) $overdueRow->overdue_count)->toBe(1);

    $withInactive = $service->getOverdueInstallmentStudentsGroupedByClassrooms(
        academicYear: '2098/2099',
        classroom: $this->classroom->id,
        min: 0,
        includeInactive: true,
    );
    $allIds = $withInactive->flatMap(fn ($g) => $g['students']->flatten())->pluck('id')->all();

    expect($allIds)->toContain($this->overdue->id)
        ->and($allIds)->toContain($this->withdrawnOverdue->id)
        ->and($allIds)->not->toContain($this->compliant->id)
        ->and($allIds)->not->toContain($this->noPlan->id);
});

it('serves overdue installments arrears PDF, grouped PDF, Excel, arrears-letters, and plain letters', function () {
    actingAsStudentReporter();

    $params = [
        'academic_year' => '2098/2099',
        'classroom' => $this->classroom->id,
        'type' => StudentReportService::OVERDUE_INSTALLMENTS_TYPE,
        'min' => 0,
    ];

    $this->getJson('/api/reports/students/payments/arrears?'.http_build_query($params))
        ->assertOk()
        ->assertJsonStructure(['uuid', 'preview_url']);

    $this->getJson('/api/reports/students/payments/arrears?'.http_build_query([...$params, 'grouped' => 1]))
        ->assertOk()
        ->assertJsonStructure(['uuid', 'preview_url']);

    $excelRes = $this->get('/api/reports/students/payments/arrears?'.http_build_query([...$params, 'export' => 'excel']));
    $excelRes->assertOk();
    expect($excelRes->headers->get('content-type'))->toContain('application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');

    $excelGroupedRes = $this->get('/api/reports/students/payments/arrears?'.http_build_query([...$params, 'grouped' => 1, 'export' => 'excel']));
    $excelGroupedRes->assertOk();

    // Arrears letters for overdue installments
    $this->postJson('/api/reports/students/payments/arrears-letters', [
        ...$params,
        'letter' => 'برجاء سداد القسط المتأخر',
    ])->assertOk()->assertJsonStructure(['uuid', 'preview_url']);

    // Arrears letters for per-type tuition (must also filter out compliant student)
    $this->postJson('/api/reports/students/payments/arrears-letters', [
        'academic_year' => '2098/2099',
        'classroom' => $this->classroom->id,
        'type' => PaymentType::TUITION->value,
        'letter' => 'برجاء سداد المصروفات',
    ])->assertOk()->assertJsonStructure(['uuid', 'preview_url']);

    // Plain letters still work without payment filtering
    $this->postJson('/api/reports/students/payments/letters', [
        'academic_year' => '2098/2099',
        'classroom' => $this->classroom->id,
        'letter' => 'إخطار عام',
    ])->assertOk()->assertJsonStructure(['uuid', 'preview_url']);

    // Plain letters with type=الأقساط المتأخرة does not fail or enter overdue-only branch
    $this->postJson('/api/reports/students/payments/letters', [
        'academic_year' => '2098/2099',
        'classroom' => $this->classroom->id,
        'type' => StudentReportService::OVERDUE_INSTALLMENTS_TYPE,
        'letter' => 'إخطار عام',
    ])->assertOk()->assertJsonStructure(['uuid', 'preview_url']);
});

it('drops fully paid fee types even when another fee type is overdue on the plan', function () {
    \App\Models\Payment::create([
        'academic_year' => '2098/2099',
        'type' => PaymentType::TUITION->value,
        'value' => 1000,
        'student_id' => $this->overdue->id,
        'level' => 'ابتدائي',
        'date' => now()->subDays(25)->toDateString(),
    ]);

    // Add extra due so plan still has overdue balance (300) if unpaid; here tuition is fully paid (remaining = 0)
    $service = app(StudentReportService::class);
    $students = $service->getStudentsByClassrooms(
        academicYear: '2098/2099',
        classroom: $this->classroom->id,
        min: 0,
        type: PaymentType::TUITION->value,
        includePayments: true,
    )->keyBy('id');

    expect($students->has($this->overdue->id))->toBeFalse();
});
