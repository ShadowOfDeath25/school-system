<?php

use App\Models\AcademicYear;
use App\Models\Guardian;
use App\Models\Student;
use App\Models\User;
use App\Services\GuardianDuesService;
use App\Services\StudentPaymentsService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;

uses(DatabaseTransactions::class);

function actingAsPaymentReporter2(): User
{
    $user = User::factory()->create(['email' => 'rep2_'.uniqid().'@example.com']);
    Permission::firstOrCreate(['name' => 'view payment-reports', 'guard_name' => 'web']);
    app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    $user->givePermissionTo('view payment-reports');
    Sanctum::actingAs($user);

    return $user;
}

function makeStudent(array $attrs = []): Student
{
    return Student::factory()->create(array_merge([
        'language' => 'عربي',
        'level' => 'ابتدائي',
        'grade' => 6,
        'withdrawn' => false,
    ], $attrs));
}

beforeEach(function () {
    $this->academicYear = AcademicYear::firstOrCreate(
        ['name' => '2098/2099'],
        ['active' => true]
    );
    AcademicYear::where('id', '!=', $this->academicYear->id)->update(['active' => false]);
    $this->academicYear->update(['active' => true]);
    Cache::forget('academic_year.active');
});

// ---- exemptions bug regression (Task 2 step 1) ----
// exemption.type holds the student's note category (see AddExemptions.jsx:
// purchaseParams.type = student.note); the service must match exemptions by
// student_id OR type == student->note, grouped, never leaking between students.

it('does not leak another students exemption of the same type', function () {
    $studentA = makeStudent(['note' => 'دمج']);
    $studentB = makeStudent(['note' => 'دمج']);

    // exemption attributed to B must not inflate A's exemptions even when
    // the exemption row's `type` equals A's note category
    DB::table('exemptions')->insert([
        'student_id' => $studentB->id,
        'type' => 'دمج',
        'value' => 500,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $payments = app(StudentPaymentsService::class)->getStudentPayments($studentA, '2098/2099');

    expect((float) ($payments['exemptions']['exemptions'] ?? 0))->toBe(0.0);
});

it('counts the students own exemption and global exemptions of their note type', function () {
    $student = makeStudent(['note' => 'دمج']);

    DB::table('exemptions')->insert([
        ['student_id' => $student->id, 'type' => 'دمج', 'value' => 300, 'created_at' => now(), 'updated_at' => now()],
        ['student_id' => null, 'type' => 'دمج', 'value' => 200, 'created_at' => now(), 'updated_at' => now()],
        ['student_id' => null, 'type' => 'يتيم', 'value' => 999, 'created_at' => now(), 'updated_at' => now()],
    ]);

    $payments = app(StudentPaymentsService::class)->getStudentPayments($student, '2098/2099');

    expect($payments['exemptions']['exemptions'] ?? 0)->toEqual(500.0);
});

// ---- GuardianDuesService (Task 2 core) ----

function addPaymentValue(string $type, float $value, string $year = '2098/2099', ?string $language = 'عربي', ?string $level = 'ابتدائي'): void
{
    DB::table('payment_values')->insert([
        'type' => $type, 'value' => $value, 'academic_year' => $year,
        'language' => $language, 'level' => $level,
        'created_at' => now(), 'updated_at' => now(),
    ]);
}

function linkChild(Guardian $guardian, Student $student): void
{
    DB::table('parent_student')->insert([
        'parent_id' => $guardian->id, 'student_id' => $student->id,
        'created_at' => now(), 'updated_at' => now(),
    ]);
}

it('aggregates per-child lines and grand total', function () {
    $guardian = Guardian::factory()->create();
    $child1 = makeStudent();
    $child2 = makeStudent();
    linkChild($guardian, $child1);
    linkChild($guardian, $child2);

    addPaymentValue('مصروفات دراسية', 1000);
    addPaymentValue('مصروفات ادارية', 200);
    DB::table('extra_dues')->insert([
        ['student_id' => $child1->id, 'value' => 50, 'academic_year' => '2098/2099', 'note' => '', 'created_at' => now(), 'updated_at' => now()],
    ]);
    DB::table('payments')->insert([
        ['student_id' => $child1->id, 'type' => 'مصروفات دراسية', 'value' => 400, 'academic_year' => '2098/2099', 'level' => 'ابتدائي', 'date' => now(), 'created_at' => now(), 'updated_at' => now()],
    ]);

    $dues = app(GuardianDuesService::class)->getGuardianDues($guardian, '2098/2099');

    expect(count($dues['children']))->toBe(2);

    $c1 = collect($dues['children'])->firstWhere('id', $child1->id);
    $tuitionLine = collect($c1['lines'])->firstWhere('type', 'مصروفات دراسية');
    expect($tuitionLine['required'])->toEqual(1000.0)
        ->and($tuitionLine['paid'])->toEqual(400.0)
        ->and($tuitionLine['remaining'])->toEqual(600.0)
        ->and($c1['total']['remaining'])->toEqual(850.0); // 1000-400 + 200 + 50

    $c2 = collect($dues['children'])->firstWhere('id', $child2->id);
    expect($c2['total']['remaining'])->toEqual(1200.0); // 1000 + 200

    expect($dues['total']['remaining'])->toEqual(2050.0)
        ->and($dues['total']['paid'])->toEqual(400.0);
});

it('includes withdrawn children marked as withdrawn', function () {
    $guardian = Guardian::factory()->create();
    $withdrawn = makeStudent(['withdrawn' => true]);
    linkChild($guardian, $withdrawn);
    addPaymentValue('مصروفات سحب الملف', 100, '2098/2099', null, null);
    addPaymentValue('مصروفات دراسية', 1000);

    $dues = app(GuardianDuesService::class)->getGuardianDues($guardian, '2098/2099');

    $child = $dues['children'][0];
    expect($child['withdrawn'])->toBeTrue()
        ->and($child['total']['remaining'])->toEqual(1100.0) // tuition + withdrawal fee
        ->and($dues['total']['remaining'])->toEqual(1100.0);
});

it('returns empty children and zero totals for guardian with no children', function () {
    $guardian = Guardian::factory()->create();

    $dues = app(GuardianDuesService::class)->getGuardianDues($guardian, '2098/2099');

    expect($dues['children'])->toBe([])
        ->and($dues['total']['remaining'])->toEqual(0.0);
});

it('only counts the given academic year', function () {
    $guardian = Guardian::factory()->create();
    $child = makeStudent();
    linkChild($guardian, $child);
    addPaymentValue('مصروفات دراسية', 1000, '2098/2099');
    addPaymentValue('مصروفات دراسية', 5000, '2099/2100');
    DB::table('payments')->insert([
        ['student_id' => $child->id, 'type' => 'مصروفات دراسية', 'value' => 5000, 'academic_year' => '2099/2100', 'level' => 'ابتدائي', 'date' => now(), 'created_at' => now(), 'updated_at' => now()],
    ]);

    $dues = app(GuardianDuesService::class)->getGuardianDues($guardian, '2098/2099');

    expect($dues['total']['remaining'])->toEqual(1000.0);
});

it('finds children linked only via guardian_id without pivot', function () {
    $guardian = Guardian::factory()->create();
    $child = makeStudent(['guardian_id' => $guardian->id]);
    addPaymentValue('مصروفات دراسية', 1000);

    $dues = app(GuardianDuesService::class)->getGuardianDues($guardian, '2098/2099');

    expect(count($dues['children']))->toBe(1)
        ->and($dues['total']['remaining'])->toEqual(1000.0)
        ->and($dues['children'][0]['installment_plan'])->toBeNull();
});

it('attaches batch-loaded active installment plan schedule alongside fee-type lines', function () {
    $guardian = Guardian::factory()->create();
    $childWithPlan = makeStudent(['guardian_id' => $guardian->id]);
    $childWithoutPlan = makeStudent(['guardian_id' => $guardian->id]);
    linkChild($guardian, $childWithPlan);
    linkChild($guardian, $childWithoutPlan);

    addPaymentValue('مصروفات دراسية', 1200);

    $plan = \App\Models\InstallmentPlan::create([
        'student_id' => $childWithPlan->id,
        'academic_year' => '2098/2099',
        'status' => 'active',
        'active_scope' => \App\Models\InstallmentPlan::activeScopeKey($childWithPlan->id, '2098/2099'),
        'schedule_type' => \App\Enums\InstallmentScheduleType::Monthly,
        'generation_mode' => \App\Enums\InstallmentGenerationMode::Count,
        'first_payment_date' => '2026-01-01',
        'down_payment_amount' => 0,
        'grace_days' => 0,
        'total_scheduled_amount' => 1000,
        'baseline_remaining_amount' => 1000,
    ]);
    \App\Models\Installment::create([
        'installment_plan_id' => $plan->id,
        'sequence' => 1,
        'due_date' => now()->subDays(10)->toDateString(),
        'amount' => 500,
        'paid_amount' => 100,
    ]);
    \App\Models\Installment::create([
        'installment_plan_id' => $plan->id,
        'sequence' => 2,
        'due_date' => now()->addDays(20)->toDateString(),
        'amount' => 500,
        'paid_amount' => 0,
    ]);

    $dues = app(GuardianDuesService::class)->getGuardianDues($guardian, '2098/2099');
    $cWith = collect($dues['children'])->firstWhere('id', $childWithPlan->id);
    $cWithout = collect($dues['children'])->firstWhere('id', $childWithoutPlan->id);

    expect($cWithout['installment_plan'])->toBeNull()
        ->and($cWith['lines'])->not->toBeEmpty()
        ->and($cWith['installment_plan'])->not->toBeNull()
        ->and($cWith['installment_plan']['id'])->toBe($plan->id)
        ->and($cWith['installment_plan']['overdue_count'])->toBe(1)
        ->and((float) $cWith['installment_plan']['overdue_amount'])->toBe(400.0)
        ->and((float) $cWith['installment_plan']['drift'])->toBe(300.0) // actual remaining 1200 - scheduled unpaid 900
        ->and($cWith['installment_plan']['installments'])->toHaveCount(2);
});

it('runs InstallmentSampleSeeder cleanly in testing env with valid Grade enum values', function () {
    \Illuminate\Support\Facades\DB::table('payment_values')->insert([
        ['type' => 'مصروفات دراسية', 'value' => 4000, 'academic_year' => '2098/2099', 'language' => 'عربي', 'level' => 'ابتدائي', 'created_at' => now(), 'updated_at' => now()],
        ['type' => 'مصروفات دراسية', 'value' => 6000, 'academic_year' => '2098/2099', 'language' => 'لغات', 'level' => 'ابتدائي', 'created_at' => now(), 'updated_at' => now()],
        ['type' => 'مصروفات دراسية', 'value' => 5000, 'academic_year' => '2098/2099', 'language' => 'عربي', 'level' => 'اعدادي', 'created_at' => now(), 'updated_at' => now()],
        ['type' => 'مصروفات ادارية', 'value' => 250, 'academic_year' => '2098/2099', 'language' => 'عربي', 'level' => 'ابتدائي', 'created_at' => now(), 'updated_at' => now()],
        ['type' => 'مصروفات ادارية', 'value' => 250, 'academic_year' => '2098/2099', 'language' => 'لغات', 'level' => 'ابتدائي', 'created_at' => now(), 'updated_at' => now()],
        ['type' => 'مصروفات ادارية', 'value' => 250, 'academic_year' => '2098/2099', 'language' => 'عربي', 'level' => 'اعدادي', 'created_at' => now(), 'updated_at' => now()],
        ['type' => 'سحب ملف', 'value' => 200, 'academic_year' => '2098/2099', 'language' => null, 'level' => null, 'created_at' => now(), 'updated_at' => now()],
    ]);

    app(\Database\Seeders\InstallmentSampleSeeder::class)->run();

    expect(\App\Models\Classroom::where('name', '4/1')->where('academic_year', '2098/2099')->first()->grade)->toBe(6)
        ->and(\App\Models\Classroom::where('name', '6/1')->where('academic_year', '2098/2099')->first()->grade)->toBe(8)
        ->and(\App\Models\Classroom::where('name', '1/1 إعدادي')->where('academic_year', '2098/2099')->first()->grade)->toBe(9)
        ->and(\App\Models\Guardian::where('nid', '29001011234567')->exists())->toBeTrue();
});
