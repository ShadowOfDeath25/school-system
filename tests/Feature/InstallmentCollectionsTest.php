<?php

use App\Enums\InstallmentGenerationMode;
use App\Enums\InstallmentScheduleType;
use App\Enums\InstallmentStatus;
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

function actingAsCollectionsReporter(): User
{
    $user = User::factory()->create(['email' => 'col_'.uniqid().'@example.com']);
    Permission::firstOrCreate(['name' => 'view payment-reports', 'guard_name' => 'web']);
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    $user->givePermissionTo('view payment-reports');
    Sanctum::actingAs($user);

    return $user;
}

function makeTrackedInstallment(Student $student, string $dueDate, float $amount, float $paidAmount = 0, int $graceDays = 0): Installment
{
    $plan = InstallmentPlan::firstOrCreate(
        ['student_id' => $student->id, 'academic_year' => '2098/2099', 'status' => 'active'],
        [
            'active_scope' => InstallmentPlan::activeScopeKey($student->id, '2098/2099'),
            'schedule_type' => InstallmentScheduleType::Monthly,
            'generation_mode' => InstallmentGenerationMode::Count,
            'first_payment_date' => $dueDate,
            'down_payment_amount' => 0,
            'grace_days' => $graceDays,
            'total_scheduled_amount' => $amount,
            'baseline_remaining_amount' => $amount,
        ]
    );

    return Installment::create([
        'installment_plan_id' => $plan->id,
        'sequence' => $plan->installments()->count() + 1,
        'due_date' => $dueDate,
        'amount' => $amount,
        'paid_amount' => $paidAmount,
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

    $this->classroom = Classroom::factory()->create([
        'name' => '6/1-test-'.uniqid(),
        'level' => 'ابتدائي',
        'grade' => 6,
        'language' => 'عربي',
        'academic_year' => '2098/2099',
        'max_capacity' => 40,
    ]);
});

it('requires authentication and view payment-reports permission', function () {
    $this->getJson('/api/reports/payments/installments/collections?academic_year=2098/2099')
        ->assertUnauthorized();

    $plainUser = User::factory()->create(['email' => 'nocol_'.uniqid().'@example.com']);
    Sanctum::actingAs($plainUser);

    $this->getJson('/api/reports/payments/installments/collections?academic_year=2098/2099')
        ->assertForbidden();
});

it('respects grace period boundary and groups installments into accurate buckets and summary', function () {
    actingAsCollectionsReporter();

    $guardian = Guardian::factory()->create(['phone_number' => '01099887766']);
    $studentGrace = Student::factory()->create([
        'classroom_id' => $this->classroom->id,
        'language' => 'عربي', 'level' => 'ابتدائي', 'grade' => 6,
        'withdrawn' => false, 'transferred_out' => false,
        'guardian_id' => $guardian->id,
    ]);
    DB::table('parent_student')->insert(['parent_id' => $guardian->id, 'student_id' => $studentGrace->id, 'created_at' => now(), 'updated_at' => now()]);
    makeTrackedInstallment($studentGrace, '2026-10-01', 500, 0, graceDays: 5);

    $studentToday = Student::factory()->create([
        'classroom_id' => $this->classroom->id,
        'language' => 'عربي', 'level' => 'ابتدائي', 'grade' => 6,
        'withdrawn' => false, 'transferred_out' => false,
    ]);
    makeTrackedInstallment($studentToday, '2026-10-06', 300, 100);

    $studentWeek = Student::factory()->create([
        'classroom_id' => $this->classroom->id,
        'language' => 'عربي', 'level' => 'ابتدائي', 'grade' => 6,
        'withdrawn' => false, 'transferred_out' => false,
    ]);
    makeTrackedInstallment($studentWeek, '2026-10-09', 400);

    $studentMonth = Student::factory()->create([
        'classroom_id' => $this->classroom->id,
        'language' => 'عربي', 'level' => 'ابتدائي', 'grade' => 6,
        'withdrawn' => false, 'transferred_out' => false,
    ]);
    makeTrackedInstallment($studentMonth, '2026-10-21', 600);

    // On 2026-10-06: due 2026-10-01 + 5 grace days = 2026-10-06 -> NOT overdue
    $resOct6 = $this->getJson('/api/reports/payments/installments/collections?academic_year=2098/2099&bucket=overdue&as_of=2026-10-06&classroom='.$this->classroom->id)
        ->assertOk()
        ->assertJsonCount(0, 'data')
        ->assertJsonPath('summary.overdue.count', 0)
        ->assertJsonPath('summary.due_today.count', 1)
        ->assertJsonPath('summary.due_today.amount', 200)
        ->assertJsonPath('summary.due_this_week.count', 2)
        ->assertJsonPath('summary.due_this_week.amount', 600)
        ->assertJsonPath('summary.due_this_month.count', 3)
        ->assertJsonPath('summary.due_this_month.amount', 1200);

    expect($resOct6->json('summary.overdue.amount'))->toEqual(0);

    // On 2026-10-07: due 2026-10-01 + 5 grace days < 2026-10-07 AND due 2026-10-06 + 0 grace days < 2026-10-07 -> both OVERDUE
    $resOct7 = $this->getJson('/api/reports/payments/installments/collections?academic_year=2098/2099&bucket=overdue&as_of=2026-10-07&classroom='.$this->classroom->id)
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.student_id', $studentGrace->id)
        ->assertJsonPath('data.0.status', InstallmentStatus::Overdue->value)
        ->assertJsonPath('data.1.student_id', $studentToday->id)
        ->assertJsonPath('summary.overdue.count', 2)
        ->assertJsonPath('summary.overdue.amount', 700);

    expect($resOct7->json('data.0.parent_phones'))->toContain('01099887766')
        ->and($resOct7->json('data.0.remaining'))->toEqual(500)
        ->and($resOct7->json('data.0.classroom_display'))->toBe("{$this->classroom->name} ابتدائي");
});

it('excludes withdrawn and transferred students unless include_inactive is true', function () {
    actingAsCollectionsReporter();

    $withdrawn = Student::factory()->create([
        'classroom_id' => $this->classroom->id,
        'language' => 'عربي', 'level' => 'ابتدائي', 'grade' => 6,
        'withdrawn' => true, 'transferred_out' => false,
    ]);
    makeTrackedInstallment($withdrawn, '2026-09-01', 400);

    $transferred = Student::factory()->create([
        'classroom_id' => $this->classroom->id,
        'language' => 'عربي', 'level' => 'ابتدائي', 'grade' => 6,
        'withdrawn' => false, 'transferred_out' => true,
    ]);
    makeTrackedInstallment($transferred, '2026-09-01', 350);

    $this->getJson('/api/reports/payments/installments/collections?academic_year=2098/2099&bucket=overdue&as_of=2026-10-07&classroom='.$this->classroom->id)
        ->assertOk()
        ->assertJsonCount(0, 'data');

    $this->getJson('/api/reports/payments/installments/collections?academic_year=2098/2099&bucket=overdue&as_of=2026-10-07&include_inactive=true&classroom='.$this->classroom->id)
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.is_paused', true)
        ->assertJsonPath('data.1.is_paused', true);
});

it('exports collections tracker as PDF and Excel', function () {
    actingAsCollectionsReporter();

    $student = Student::factory()->create([
        'classroom_id' => $this->classroom->id,
        'language' => 'عربي', 'level' => 'ابتدائي', 'grade' => 6,
        'withdrawn' => false, 'transferred_out' => false,
    ]);
    makeTrackedInstallment($student, '2026-09-01', 450);

    $pdfRes = $this->getJson('/api/reports/payments/installments/collections?academic_year=2098/2099&bucket=overdue&as_of=2026-10-07&classroom='.$this->classroom->id.'&export=pdf')
        ->assertOk()
        ->assertJsonStructure(['uuid', 'preview_url']);

    expect(file_exists(storage_path('app/reports/'.$pdfRes->json('uuid').'.pdf')))->toBeTrue();

    $excelRes = $this->get('/api/reports/payments/installments/collections?academic_year=2098/2099&bucket=overdue&as_of=2026-10-07&classroom='.$this->classroom->id.'&export=excel');
    $excelRes->assertOk();
    expect($excelRes->headers->get('content-type'))->toContain('application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
});

it('stores formula-like student names as plain strings in Excel exports', function () {
    actingAsCollectionsReporter();

    $student = Student::factory()->create([
        'name_in_arabic' => '=1+1',
        'classroom_id' => $this->classroom->id,
        'language' => 'عربي', 'level' => 'ابتدائي', 'grade' => 6,
        'withdrawn' => false, 'transferred_out' => false,
    ]);
    makeTrackedInstallment($student, '2026-09-01', 450);

    $excelRes = $this->get('/api/reports/payments/installments/collections?academic_year=2098/2099&bucket=overdue&as_of=2026-10-07&classroom='.$this->classroom->id.'&export=excel');
    $excelRes->assertOk();

    $tmpPath = tempnam(sys_get_temp_dir(), 'col_xlsx_');
    file_put_contents($tmpPath, $excelRes->getFile()->getContent());
    try {
        $spreadsheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($tmpPath);
        $cell = $spreadsheet->getActiveSheet()->getCell('C3');
        expect($cell->getDataType())->toBe(\PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
    } finally {
        @unlink($tmpPath);
    }
});
