<?php

use App\Models\AcademicYear;
use App\Models\Guardian;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;

uses(DatabaseTransactions::class);

function actingAsDuesReporter(): User
{
    $user = User::factory()->create(['email' => 'dues_'.uniqid().'@example.com']);
    Permission::firstOrCreate(['name' => 'view payment-reports', 'guard_name' => 'web']);
    app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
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

    $this->guardian = Guardian::factory()->create();
    $this->student = Student::factory()->create([
        'language' => 'عربي', 'level' => 'ابتدائي', 'grade' => 6, 'withdrawn' => false,
    ]);
    DB::table('parent_student')->insert([
        'parent_id' => $this->guardian->id, 'student_id' => $this->student->id,
        'created_at' => now(), 'updated_at' => now(),
    ]);
});

it('returns guardian and per-child dues as JSON', function () {
    actingAsDuesReporter();
    $this->getJson('/api/reports/payments/guardian-dues?guardian_id='.$this->guardian->id.'&academic_year=2098/2099')
        ->assertOk()
        ->assertJsonPath('parent.id', $this->guardian->id)
        ->assertJsonCount(1, 'children')
        ->assertJsonStructure(['children' => [['id', 'name', 'grade', 'classroom', 'withdrawn', 'lines', 'total', 'installment_plan']]]);
});

it('rejects unknown academic_year', function () {
    actingAsDuesReporter();
    $this->getJson('/api/reports/payments/guardian-dues?guardian_id='.$this->guardian->id.'&academic_year=1999/1900')
        ->assertUnprocessable()
        ->assertJsonValidationErrors('academic_year');
});

it('rejects missing guardian', function () {
    actingAsDuesReporter();
    $this->getJson('/api/reports/payments/guardian-dues?guardian_id=999999&academic_year=2098/2099')
        ->assertUnprocessable();
});

it('pdf export returns uuid and preview_url', function () {
    actingAsDuesReporter();
    $this->getJson('/api/reports/payments/guardian-dues?guardian_id='.$this->guardian->id.'&academic_year=2098/2099&export=pdf')
        ->assertOk()
        ->assertJsonStructure(['uuid', 'preview_url']);
});

it('requires authentication', function () {
    $this->getJson('/api/reports/payments/guardian-dues?guardian_id=1&academic_year=2098/2099')
        ->assertUnauthorized();
});
