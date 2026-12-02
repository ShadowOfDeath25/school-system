<?php

use App\Models\AcademicYear;
use App\Models\Classroom;
use App\Models\Guardian;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;

uses(DatabaseTransactions::class);

function actingAsStudentViewer(): User
{
    $user = User::factory()->create(['email' => 'viewer_'.uniqid().'@example.com']);
    Permission::firstOrCreate(['name' => 'view students', 'guard_name' => 'web']);
    $user->givePermissionTo('view students');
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
        'academic_year' => $this->academicYear->name,
        'level' => 'ابتدائي',
        'grade' => 6,
        'language' => 'عربي',
    ]);
});

it('requires authentication and view students permission', function () {
    $this->postJson('/api/students/by-parent', ['nid' => '29001011234567'])
        ->assertUnauthorized();

    $unauthorizedUser = User::factory()->create(['email' => 'no_perm_'.uniqid().'@example.com']);
    Sanctum::actingAs($unauthorizedUser);

    $this->postJson('/api/students/by-parent', ['nid' => '29001011234567'])
        ->assertForbidden();
});

it('validates the parent national id format in arabic', function (string $invalidNid) {
    actingAsStudentViewer();

    $response = $this->postJson('/api/students/by-parent', [
        'nid' => $invalidNid,
    ])->assertUnprocessable();

    $response->assertJsonValidationErrors('nid');
    expect($response->json('errors.nid.0'))->not->toMatch('/[A-Za-z]/');
})->with([
    'empty' => '',
    'too short' => '123456',
    'too long' => '123456789012345',
    'non numeric' => '2900101123456A',
]);

it('returns not found when no parent matches the national id', function () {
    actingAsStudentViewer();

    $response = $this->postJson('/api/students/by-parent', [
        'nid' => '29001019999999',
    ])->assertNotFound();

    expect($response->json('parent'))->toBeNull()
        ->and($response->json('students'))->toBeEmpty()
        ->and($response->json('message'))->toBe('لم يتم العثور على ولي أمر بهذا الرقم القومي');
});

it('normalizes arabic numerals and whitespace and returns active students for father, mother, or designated guardian', function () {
    actingAsStudentViewer();

    $father = Guardian::factory()->create([
        'name' => 'محمود حسن علي',
        'gender' => 'male',
        'nid' => '28505051234567',
        'phone_number' => '01012345678',
        'job' => 'مهندس',
    ]);

    $mother = Guardian::factory()->create([
        'name' => 'منى إبراهيم أحمد',
        'gender' => 'female',
        'nid' => '28808081234567',
        'phone_number' => '01112345678',
    ]);

    $otherGuardian = Guardian::factory()->create([
        'name' => 'سامي حسن علي',
        'gender' => 'male',
        'nid' => '27501011234567',
        'relationship' => 'العم',
    ]);

    $activePlaced = Student::factory()->create([
        'name_in_arabic' => 'أحمد',
        'classroom_id' => $this->classroom->id,
        'withdrawn' => false,
        'transferred_out' => false,
        'status' => 'مقيد',
        'guardian_id' => $father->id,
    ]);
    $activePlaced->parents()->sync([$father->id, $mother->id]);

    $activeUnplaced = Student::factory()->create([
        'name_in_arabic' => 'سارة',
        'classroom_id' => null,
        'withdrawn' => false,
        'transferred_out' => false,
        'status' => 'مستجد',
        'guardian_id' => $father->id,
    ]);
    $activeUnplaced->parents()->sync([$father->id, $mother->id]);

    $withdrawnStudent = Student::factory()->create([
        'name_in_arabic' => 'كريم',
        'classroom_id' => null,
        'withdrawn' => true,
        'transferred_out' => false,
        'status' => 'تم سحب ملفه',
        'guardian_id' => $father->id,
    ]);
    $withdrawnStudent->parents()->sync([$father->id, $mother->id]);

    $transferredStudent = Student::factory()->create([
        'name_in_arabic' => 'ليلى',
        'classroom_id' => null,
        'withdrawn' => false,
        'transferred_out' => true,
        'status' => 'محول',
        'guardian_id' => $father->id,
    ]);
    $transferredStudent->parents()->sync([$father->id, $mother->id]);

    $graduatedStudent = Student::factory()->create([
        'name_in_arabic' => 'عمر',
        'classroom_id' => $this->classroom->id,
        'withdrawn' => false,
        'transferred_out' => false,
        'status' => 'متخرج',
        'guardian_id' => $father->id,
    ]);
    $graduatedStudent->parents()->sync([$father->id, $mother->id]);

    $guardianOnlyStudent = Student::factory()->create([
        'name_in_arabic' => 'يوسف',
        'classroom_id' => $this->classroom->id,
        'withdrawn' => false,
        'transferred_out' => false,
        'status' => 'مقيد',
        'guardian_id' => $otherGuardian->id,
    ]);
    $guardianOnlyStudent->parents()->sync([]);

    // Father lookup using Arabic-Indic digits with spaces
    $fatherResponse = $this->postJson('/api/students/by-parent', [
        'nid' => ' ٢٨٥٠٥٠٥ ١٢٣٤٥٦٧ ',
    ])->assertSuccessful();

    expect($fatherResponse->json('parent.nid'))->toBe('28505051234567')
        ->and($fatherResponse->json('parent.name'))->toBe('محمود حسن علي')
        ->and($fatherResponse->json('counts.active'))->toBe(2)
        ->and($fatherResponse->json('counts.inactive'))->toBe(3)
        ->and($fatherResponse->json('counts.total'))->toBe(5)
        ->and(collect($fatherResponse->json('students'))->pluck('id')->all())
        ->toEqualCanonicalizing([$activePlaced->id, $activeUnplaced->id]);

    // Mother lookup also resolves the same children
    $motherResponse = $this->postJson('/api/students/by-parent', [
        'nid' => '28808081234567',
    ])->assertSuccessful();

    expect($motherResponse->json('parent.id'))->toBe($mother->id)
        ->and(collect($motherResponse->json('students'))->pluck('id')->all())
        ->toEqualCanonicalizing([$activePlaced->id, $activeUnplaced->id]);

    // Guardian-only student linked via guardian_id
    $otherResponse = $this->postJson('/api/students/by-parent', [
        'nid' => '27501011234567',
    ])->assertSuccessful();

    expect($otherResponse->json('parent.relationship'))->toBe('العم')
        ->and(collect($otherResponse->json('students'))->pluck('id')->all())
        ->toBe([$guardianOnlyStudent->id]);
});

it('includes withdrawn, transferred, and graduated students when include_inactive is true', function () {
    actingAsStudentViewer();

    $father = Guardian::factory()->create([
        'name' => 'طارق نبيل',
        'gender' => 'male',
        'nid' => '28003031234567',
    ]);

    $activeStudent = Student::factory()->create([
        'name_in_arabic' => 'زياد',
        'classroom_id' => $this->classroom->id,
        'withdrawn' => false,
        'transferred_out' => false,
        'status' => 'مقيد',
        'guardian_id' => $father->id,
    ]);
    $activeStudent->parents()->sync([$father->id]);

    $withdrawnStudent = Student::factory()->create([
        'name_in_arabic' => 'نور',
        'classroom_id' => null,
        'withdrawn' => true,
        'transferred_out' => false,
        'status' => 'تم سحب ملفه',
        'guardian_id' => $father->id,
    ]);
    $withdrawnStudent->parents()->sync([$father->id]);

    $response = $this->postJson('/api/students/by-parent', [
        'nid' => '28003031234567',
        'include_inactive' => true,
    ])->assertSuccessful();

    $students = collect($response->json('students'))->keyBy('id');

    expect($students)->toHaveCount(2)
        ->and($students[$activeStudent->id]['is_active'])->toBeTrue()
        ->and($students[$withdrawnStudent->id]['is_active'])->toBeFalse()
        ->and($students[$withdrawnStudent->id]['withdrawn'])->toBe('نعم');
});

it('strips dashes and directional marks and avoids per-student sibling N+1 queries', function () {
    actingAsStudentViewer();

    $father = Guardian::factory()->create([
        'name' => 'سمير عادل',
        'gender' => 'male',
        'nid' => '28104041234567',
    ]);

    $students = Student::factory()->count(5)->create([
        'classroom_id' => $this->classroom->id,
        'withdrawn' => false,
        'transferred_out' => false,
        'status' => 'مقيد',
        'guardian_id' => $father->id,
    ]);

    foreach ($students as $student) {
        $student->parents()->sync([$father->id]);
    }

    DB::flushQueryLog();
    DB::enableQueryLog();

    $response = $this->postJson('/api/students/by-parent', [
        'nid' => "\u{200F}28104-04123-4567\u{200E}",
    ])->assertSuccessful();

    $parentStudentQueries = collect(DB::getQueryLog())
        ->pluck('query')
        ->filter(fn (string $sql) => str_contains($sql, 'parent_student'))
        ->count();

    DB::disableQueryLog();

    // Expect 3 constant parent_student queries regardless of student count (orWhereHas + eager load + 1 batch sibling check), never 5+ per-row queries
    expect($response->json('students'))->toHaveCount(5)
        ->and(collect($response->json('students'))->every(fn (array $s) => $s['has_siblings'] === 'نعم'))->toBeTrue()
        ->and($parentStudentQueries)->toBe(3);
});
