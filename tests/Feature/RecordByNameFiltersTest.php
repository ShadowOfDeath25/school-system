<?php

use App\Models\AcademicYear;
use App\Models\Classroom;
use App\Models\Grade;
use App\Models\SecretNumber;
use App\Models\Student;
use App\Models\StudentSecretAssignment;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;

uses(DatabaseTransactions::class);

beforeEach(function () {
    $this->activeYear = AcademicYear::firstOrCreate(
        ['name' => '2098/2099'],
        ['active' => true]
    );
    $this->oldYear = AcademicYear::firstOrCreate(
        ['name' => '2097/2098'],
        ['active' => false]
    );
    AcademicYear::where('id', '!=', $this->activeYear->id)->update(['active' => false]);
    $this->activeYear->update(['active' => true]);
    Cache::forget('academic_year.active');

    Grade::firstOrCreate(['grade' => 3], ['name' => 'الاول الابتدائي']);
    Grade::firstOrCreate(['grade' => 6], ['name' => 'الرابع الابتدائي']);
    Grade::firstOrCreate(['grade' => 9], ['name' => 'الاول الاعدادي']);

    $this->activePrimaryClassroom = Classroom::factory()->create([
        'academic_year' => $this->activeYear->name,
        'level' => 'ابتدائي',
        'grade' => 6,
        'language' => 'عربي',
    ]);
    $this->activePrimaryFirstClassroom = Classroom::factory()->create([
        'academic_year' => $this->activeYear->name,
        'level' => 'ابتدائي',
        'grade' => 3,
        'language' => 'لغات',
    ]);
    $this->activePrepClassroom = Classroom::factory()->create([
        'academic_year' => $this->activeYear->name,
        'level' => 'اعدادي',
        'grade' => 9,
        'language' => 'عربي',
    ]);
    $this->oldClassroom = Classroom::factory()->create([
        'academic_year' => $this->oldYear->name,
        'level' => 'ابتدائي',
        'grade' => 6,
        'language' => 'عربي',
    ]);

    $user = User::factory()->create(['email' => 'record_by_name_'.uniqid().'@example.com']);
    foreach (['record-by-name marks', 'view marks'] as $perm) {
        Permission::firstOrCreate(['name' => $perm, 'guard_name' => 'web']);
    }
    $user->givePermissionTo(['record-by-name marks', 'view marks']);
    Sanctum::actingAs($user);
});

it('returns level, grade, and language options from active students in the active academic year', function () {
    Student::factory()->create([
        'level' => 'ابتدائي',
        'grade' => 6,
        'language' => 'عربي',
        'classroom_id' => $this->activePrimaryClassroom->id,
        'withdrawn' => false,
        'transferred_out' => false,
        'status' => 'مستجد',
    ]);
    Student::factory()->create([
        'level' => 'اعدادي',
        'grade' => 9,
        'language' => 'لغات',
        'classroom_id' => $this->activePrepClassroom->id,
        'withdrawn' => false,
        'transferred_out' => false,
        'status' => 'مستجد',
    ]);

    $response = $this->getJson('/api/marks/students-by-name/filters')
        ->assertSuccessful();

    $response->assertJsonStructure(['level', 'grade', 'language']);

    expect($response->json('level'))->toContain('ابتدائي', 'اعدادي');
    expect($response->json('language'))->toContain('عربي', 'لغات');
    expect(collect($response->json('grade'))->pluck('id')->all())->toContain(6, 9);
});

it('filters students-by-name by level, grade, and language as scalars or arrays', function () {
    $primaryArabic = Student::factory()->create([
        'name_in_arabic' => 'طالب ابتدائي عربي فريد',
        'level' => 'ابتدائي',
        'grade' => 6,
        'language' => 'عربي',
        'classroom_id' => $this->activePrimaryClassroom->id,
        'withdrawn' => false,
        'transferred_out' => false,
        'status' => 'مستجد',
    ]);
    $primaryLang = Student::factory()->create([
        'name_in_arabic' => 'طالب ابتدائي لغات فريد',
        'level' => 'ابتدائي',
        'grade' => 3,
        'language' => 'لغات',
        'classroom_id' => $this->activePrimaryFirstClassroom->id,
        'withdrawn' => false,
        'transferred_out' => false,
        'status' => 'مستجد',
    ]);
    $prepArabic = Student::factory()->create([
        'name_in_arabic' => 'طالب اعدادي عربي فريد',
        'level' => 'اعدادي',
        'grade' => 9,
        'language' => 'عربي',
        'classroom_id' => $this->activePrepClassroom->id,
        'withdrawn' => false,
        'transferred_out' => false,
        'status' => 'مستجد',
    ]);

    $levelRes = $this->getJson('/api/marks/students-by-name?search=فريد&level[]=ابتدائي')
        ->assertSuccessful();
    $levelIds = collect($levelRes->json('data'))->pluck('id')->all();
    expect($levelIds)->toContain($primaryArabic->id, $primaryLang->id)
        ->not->toContain($prepArabic->id);

    $scalarRes = $this->getJson('/api/marks/students-by-name?search=فريد&level=ابتدائي&language=عربي')
        ->assertSuccessful();
    $scalarIds = collect($scalarRes->json('data'))->pluck('id')->all();
    expect($scalarIds)->toBe([$primaryArabic->id]);

    $multiRes = $this->getJson('/api/marks/students-by-name?search=فريد&level[]=ابتدائي&level[]=اعدادي&grade[]=6&grade[]=9')
        ->assertSuccessful();
    $multiIds = collect($multiRes->json('data'))->pluck('id')->all();
    expect($multiIds)->toContain($primaryArabic->id, $prepArabic->id)
        ->not->toContain($primaryLang->id);
});

it('shows only active students in the active academic year on students-by-name', function () {
    $activeStudent = Student::factory()->create([
        'name_in_arabic' => 'طالب نشط بالعام الحالي مميز',
        'classroom_id' => $this->activePrimaryClassroom->id,
        'level' => 'ابتدائي',
        'grade' => 6,
        'language' => 'عربي',
        'withdrawn' => false,
        'transferred_out' => false,
        'status' => 'مستجد',
    ]);
    $oldYearStudent = Student::factory()->create([
        'name_in_arabic' => 'طالب عام سابق مميز',
        'classroom_id' => $this->oldClassroom->id,
        'level' => 'ابتدائي',
        'grade' => 6,
        'language' => 'عربي',
        'withdrawn' => false,
        'transferred_out' => false,
        'status' => 'مستجد',
    ]);
    $unassignedStudent = Student::factory()->create([
        'name_in_arabic' => 'طالب بدون فصل مميز',
        'classroom_id' => null,
        'level' => 'ابتدائي',
        'grade' => 6,
        'language' => 'عربي',
        'withdrawn' => false,
        'transferred_out' => false,
        'status' => 'مستجد',
    ]);
    $withdrawnStudent = Student::factory()->create([
        'name_in_arabic' => 'طالب مسحوب مميز',
        'classroom_id' => $this->activePrimaryClassroom->id,
        'level' => 'ابتدائي',
        'grade' => 6,
        'language' => 'عربي',
        'withdrawn' => true,
        'transferred_out' => false,
        'status' => 'مستجد',
    ]);
    $transferredStudent = Student::factory()->create([
        'name_in_arabic' => 'طالب محول مميز',
        'classroom_id' => $this->activePrimaryClassroom->id,
        'level' => 'ابتدائي',
        'grade' => 6,
        'language' => 'عربي',
        'withdrawn' => false,
        'transferred_out' => true,
        'status' => 'محول',
    ]);
    $graduatedStudent = Student::factory()->create([
        'name_in_arabic' => 'طالب متخرج مميز',
        'classroom_id' => $this->activePrimaryClassroom->id,
        'level' => 'ابتدائي',
        'grade' => 6,
        'language' => 'عربي',
        'withdrawn' => false,
        'transferred_out' => false,
        'status' => 'متخرج',
    ]);

    $response = $this->getJson('/api/marks/students-by-name?search=مميز')
        ->assertSuccessful();

    $ids = collect($response->json('data'))->pluck('id')->all();

    expect($ids)->toBe([$activeStudent->id]);
});

it('shows only active students on marks secret assignments', function () {
    $secretConfig = SecretNumber::create([
        'grade' => '6',
        'group_number' => '1',
        'group_capacity' => '50',
        'academic_year' => $this->activeYear->name,
        'semester' => 'الأول',
        'language' => 'عربي',
        'level' => 'ابتدائي',
        'starts_at' => '100',
        'ends_at' => '150',
    ]);

    $activeStudent = Student::factory()->create([
        'classroom_id' => $this->activePrimaryClassroom->id,
        'withdrawn' => false,
        'transferred_out' => false,
        'status' => 'مستجد',
    ]);
    $withdrawnStudent = Student::factory()->create([
        'classroom_id' => $this->activePrimaryClassroom->id,
        'withdrawn' => true,
        'transferred_out' => false,
        'status' => 'مستجد',
    ]);
    $transferredStudent = Student::factory()->create([
        'classroom_id' => $this->activePrimaryClassroom->id,
        'withdrawn' => false,
        'transferred_out' => true,
        'status' => 'محول',
    ]);
    $graduatedStudent = Student::factory()->create([
        'classroom_id' => $this->activePrimaryClassroom->id,
        'withdrawn' => false,
        'transferred_out' => false,
        'status' => 'متخرج',
    ]);

    StudentSecretAssignment::create([
        'student_id' => $activeStudent->id,
        'secret_number_id' => $secretConfig->id,
        'assigned_number' => 9991,
        'academic_year' => $this->activeYear->name,
        'semester' => 'الأول',
    ]);
    StudentSecretAssignment::create([
        'student_id' => $withdrawnStudent->id,
        'secret_number_id' => $secretConfig->id,
        'assigned_number' => 9992,
        'academic_year' => $this->activeYear->name,
        'semester' => 'الأول',
    ]);
    StudentSecretAssignment::create([
        'student_id' => $transferredStudent->id,
        'secret_number_id' => $secretConfig->id,
        'assigned_number' => 9993,
        'academic_year' => $this->activeYear->name,
        'semester' => 'الأول',
    ]);
    StudentSecretAssignment::create([
        'student_id' => $graduatedStudent->id,
        'secret_number_id' => $secretConfig->id,
        'assigned_number' => 9994,
        'academic_year' => $this->activeYear->name,
        'semester' => 'الأول',
    ]);

    $response = $this->getJson('/api/marks/secret-assignments?search=999')
        ->assertSuccessful();

    $studentIds = collect($response->json('data'))->pluck('student_id')->all();

    expect($studentIds)->toBe([$activeStudent->id]);
});
