<?php

use App\Enums\Semester;
use App\Models\SeatNumber;
use App\Models\SecretNumber;
use App\Models\Student;
use App\Models\StudentSeatAssignment;
use App\Models\StudentSecretAssignment;
use Illuminate\Foundation\Testing\DatabaseTransactions;

uses(DatabaseTransactions::class);

beforeEach(function () {
    $this->user = \App\Models\User::factory()->create();
    foreach (['seat-numbers', 'secret-numbers'] as $resource) {
        foreach (['view', 'create', 'update', 'delete'] as $action) {
            $this->user->givePermissionTo(\Spatie\Permission\Models\Permission::firstOrCreate(['name' => "$action $resource", 'guard_name' => 'web']));
        }
    }
    $this->year = \App\Models\AcademicYear::withoutEvents(fn () => \App\Models\AcademicYear::firstOrCreate(
        ['name' => '2098/2099'],
        ['active' => true]
    ));
    \App\Models\AcademicYear::where('id', '!=', $this->year->id)->update(['active' => false]);

    $this->gradeModel = \App\Models\Grade::firstOrCreate(['grade' => 6], ['name' => 'الرابع الابتدائي']);

    $this->classroom = \App\Models\Classroom::factory()->create([
        'grade' => 6,
        'language' => 'عربي',
        'level' => 'ابتدائي',
        'academic_year' => $this->year->name,
        'class_number' => 92,
    ]);

    $this->student1 = Student::factory()->create([
        'name_in_arabic' => 'أحمد طالب أول',
        'grade' => 6,
        'language' => 'عربي',
        'level' => 'ابتدائي',
        'classroom_id' => $this->classroom->id,
        'reg_number' => 'REG-101',
        'status' => 'نشط',
        'withdrawn' => false,
    ]);

    $this->student2 = Student::factory()->create([
        'name_in_arabic' => 'سارة طالبة ثانية',
        'grade' => 6,
        'language' => 'عربي',
        'level' => 'ابتدائي',
        'classroom_id' => $this->classroom->id,
        'reg_number' => 'REG-102',
        'status' => 'نشط',
        'withdrawn' => false,
    ]);
});

it('creates a year-long seat range', function () {
    $seat = SeatNumber::create([
        'level' => 'ابتدائي',
        'grade' => 6,
        'language' => 'عربي',
        'academic_year' => $this->year->name,
        'starts_at' => 1000,
        'ends_at' => 1099,
        'semester' => 'طوال العام',
    ]);

    expect($seat->semester->value)->toBe('طوال العام');
    expect($seat->starts_at)->toBe(1000);
    expect($seat->ends_at)->toBe(1099);
});

it('creates a per-semester seat range', function () {
    $seat = SeatNumber::create([
        'level' => 'ابتدائي',
        'grade' => 6,
        'language' => 'عربي',
        'academic_year' => $this->year->name,
        'starts_at' => 2000,
        'ends_at' => 2099,
        'semester' => 'الأول',
    ]);

    expect($seat->semester->value)->toBe('الأول');
});

it('rejects overlapping year-long and semester ranges in the same year', function () {
    SeatNumber::create([
        'level' => 'ابتدائي',
        'grade' => 6,
        'language' => 'عربي',
        'academic_year' => $this->year->name,
        'starts_at' => 1000,
        'ends_at' => 1099,
        'semester' => 'طوال العام',
    ]);

    $this->actingAs($this->user)->postJson('/api/seat-numbers', [
        'level' => 'ابتدائي',
        'grade' => 6,
        'language' => 'عربي',
        'academic_year' => $this->year->name,
        'starts_at' => 1050,
        'ends_at' => 1100,
        'semester' => 'الأول',
    ])
        ->assertStatus(422)
        ->assertJsonPath('message', 'نطاق أرقام الجلوس يتداخل مع نطاق موجود لنفس العام');
});

it('rejects overlapping semester ranges in the same year and semester', function () {
    SeatNumber::create([
        'level' => 'ابتدائي',
        'grade' => 6,
        'language' => 'عربي',
        'academic_year' => $this->year->name,
        'starts_at' => 1000,
        'ends_at' => 1099,
        'semester' => 'الأول',
    ]);

    $this->actingAs($this->user)->postJson('/api/seat-numbers', [
        'level' => 'ابتدائي',
        'grade' => 6,
        'language' => 'عربي',
        'academic_year' => $this->year->name,
        'starts_at' => 1050,
        'ends_at' => 1100,
        'semester' => 'الأول',
    ])
        ->assertStatus(422)
        ->assertJsonPath('message', 'نطاق أرقام الجلوس يتداخل مع نطاق موجود لنفس العام');
});

it('allows same range in different years', function () {
    $year2 = \App\Models\AcademicYear::withoutEvents(fn () => \App\Models\AcademicYear::firstOrCreate(
        ['name' => '2099/2100'],
        ['active' => false]
    ));

    SeatNumber::create([
        'level' => 'ابتدائي',
        'grade' => 6,
        'language' => 'عربي',
        'academic_year' => $this->year->name,
        'starts_at' => 1000,
        'ends_at' => 1099,
        'semester' => 'الأول',
    ]);

    $this->actingAs($this->user)->postJson('/api/seat-numbers', [
        'level' => 'ابتدائي',
        'grade' => 6,
        'language' => 'عربي',
        'academic_year' => $year2->name,
        'starts_at' => 1000,
        'ends_at' => 1099,
        'semester' => 'الأول',
    ])
        ->assertStatus(201);
});

it('allows same range in different semesters in the same year', function () {
    SeatNumber::create([
        'level' => 'ابتدائي',
        'grade' => 6,
        'language' => 'عربي',
        'academic_year' => $this->year->name,
        'starts_at' => 1000,
        'ends_at' => 1099,
        'semester' => 'الأول',
    ]);

    $this->actingAs($this->user)->postJson('/api/seat-numbers', [
        'level' => 'ابتدائي',
        'grade' => 6,
        'language' => 'عربي',
        'academic_year' => $this->year->name,
        'starts_at' => 1000,
        'ends_at' => 1099,
        'semester' => 'الثاني',
    ])
        ->assertStatus(201);
});

it('allows overlapping ranges across different grades levels and languages', function () {
    // Create a seat range in a different grade
    SeatNumber::create([
        'level' => 'ابتدائي',
        'grade' => 5,
        'language' => 'عربي',
        'academic_year' => $this->year->name,
        'starts_at' => 1000,
        'ends_at' => 1099,
        'semester' => 'الأول',
    ]);

    $this->actingAs($this->user)->postJson('/api/seat-numbers', [
        'level' => 'ابتدائي',
        'grade' => 6,
        'language' => 'عربي',
        'academic_year' => $this->year->name,
        'starts_at' => 1000,
        'ends_at' => 1099,
        'semester' => 'الأول',
    ])
        ->assertStatus(201);
});

it('rejects overlapping secret ranges for year-long and semester in same year', function () {
    SecretNumber::create([
        'seat_from' => 1000,
        'seat_to' => 1999,
        'secret_from' => 5000,
        'secret_to' => 5999,
        'academic_year' => $this->year->name,
        'semester' => 'طوال العام',
    ]);

    $this->actingAs($this->user)->postJson('/api/secret-numbers', [
        'seat_from' => 1000,
        'seat_to' => 1400,
        'secret_from' => 5500,
        'secret_to' => 5900,
        'academic_year' => $this->year->name,
        'semester' => 'الأول',
    ])
        ->assertStatus(422)
        ->assertJsonPath('message', 'نطاق الأرقام السرية يتداخل مع نطاق موجود لنفس العام');
});

it('rejects overlapping secret ranges for same semester in same year', function () {
    SecretNumber::create([
        'seat_from' => 1000,
        'seat_to' => 1999,
        'secret_from' => 5000,
        'secret_to' => 5999,
        'academic_year' => $this->year->name,
        'semester' => 'الأول',
    ]);

    $this->actingAs($this->user)->postJson('/api/secret-numbers', [
        'seat_from' => 1000,
        'seat_to' => 1400,
        'secret_from' => 5500,
        'secret_to' => 5900,
        'academic_year' => $this->year->name,
        'semester' => 'الأول',
    ])
        ->assertStatus(422)
        ->assertJsonPath('message', 'نطاق الأرقام السرية يتداخل مع نطاق موجود لنفس العام');
});

it('allows same secret range in different semesters in same year', function () {
    // Secret runs need a student seated on every seat in the range.
    $seat = SeatNumber::create([
        'level' => 'ابتدائي',
        'grade' => 6,
        'language' => 'عربي',
        'academic_year' => $this->year->name,
        'starts_at' => 1000,
        'ends_at' => 1001,
        'semester' => 'طوال العام',
    ]);
    foreach ([$this->student1, $this->student2] as $i => $student) {
        StudentSeatAssignment::create([
            'student_id' => $student->id,
            'seat_number_id' => $seat->id,
            'assigned_number' => 1000 + $i,
            'academic_year' => $this->year->name,
            'semester' => Semester::YearLong,
        ]);
    }

    SecretNumber::create([
        'seat_from' => 1000,
        'seat_to' => 1001,
        'secret_from' => 5000,
        'secret_to' => 5001,
        'academic_year' => $this->year->name,
        'semester' => 'الأول',
    ]);

    $this->actingAs($this->user)->postJson('/api/secret-numbers', [
        'seat_from' => 1000,
        'seat_to' => 1001,
        'secret_from' => 5000,
        'secret_to' => 5001,
        'academic_year' => $this->year->name,
        'semester' => 'الثاني',
    ])
        ->assertStatus(201);
});

it('skips students who already hold a year-long seat when assigning a per-semester range', function () {
    // Create year-long seat range
    SeatNumber::create([
        'level' => 'ابتدائي',
        'grade' => 6,
        'language' => 'عربي',
        'academic_year' => $this->year->name,
        'starts_at' => 1000,
        'ends_at' => 1099,
        'semester' => 'طوال العام',
    ]);

    $this->actingAs($this->user)->postJson('/api/seat-numbers/assign', [
        'academic_year' => $this->year->name,
    ]);

    // Now create a per-semester seat range and try to assign
    SeatNumber::create([
        'level' => 'ابتدائي',
        'grade' => 6,
        'language' => 'عربي',
        'academic_year' => $this->year->name,
        'starts_at' => 2000,
        'ends_at' => 2099,
        'semester' => 'الأول',
    ]);

    $this->actingAs($this->user)->postJson('/api/seat-numbers/assign', [
        'academic_year' => $this->year->name,
        'level' => 'ابتدائي',
        'grade' => 6,
        'language' => 'عربي',
    ])
        ->assertOk()
        ->assertJsonPath('assigned', [])
        ->assertJsonPath('errors', [])
        ->assertJsonPath('skipped', 4); // 2 students x 2 configs (year-long, الأول)

    $this->assertDatabaseMissing('student_seat_assignments', [
        'student_id' => $this->student1->id,
        'semester' => Semester::First->value,
    ]);
});

it('saves the sorting chosen when creating a seat range', function () {
    $this->student1->update(['gender' => 'male']);
    $this->student2->update(['gender' => 'female']);

    $this->actingAs($this->user)->postJson('/api/seat-numbers', [
        'level' => 'ابتدائي',
        'grade' => 6,
        'language' => 'عربي',
        'academic_year' => $this->year->name,
        'starts_at' => 1000,
        'ends_at' => 1099,
        'sorting' => 'females_first',
    ])
        ->assertStatus(201)
        ->assertJsonPath('data.sorting', 'females_first');

    expect(StudentSeatAssignment::where('student_id', $this->student2->id)->value('assigned_number'))->toBe(1000);
});

it('uses the range\'s locked sorting over the one sent with the assign request', function () {
    $this->student1->update(['gender' => 'male']);
    $this->student2->update(['gender' => 'female']);

    SeatNumber::create([
        'level' => 'ابتدائي',
        'grade' => 6,
        'language' => 'عربي',
        'academic_year' => $this->year->name,
        'starts_at' => 1000,
        'ends_at' => 1099,
        'semester' => 'طوال العام',
        'sorting' => 'females_first',
    ]);

    $this->actingAs($this->user)->postJson('/api/seat-numbers/assign', [
        'academic_year' => $this->year->name,
        'sorting' => 'males_first',
    ])->assertOk();

    expect(StudentSeatAssignment::where('student_id', $this->student2->id)->value('assigned_number'))->toBe(1000);
});

it('reports the shortfall and saves nothing when students exceed the seats', function () {
    $payload = [
        'level' => 'ابتدائي',
        'grade' => 6,
        'language' => 'عربي',
        'academic_year' => $this->year->name,
        'starts_at' => 1000,
        'ends_at' => 1000,
    ];

    $this->actingAs($this->user)->postJson('/api/seat-numbers', $payload)
        ->assertStatus(422)
        ->assertJsonPath('errors.0.needed', 2)
        ->assertJsonPath('errors.0.available', 1)
        ->assertJsonPath('errors.0.shortfall', 1);

    expect(SeatNumber::count())->toBe(0);
    expect(StudentSeatAssignment::count())->toBe(0);
});

it('seats the first students and keeps the range when continuing anyway', function () {
    $this->actingAs($this->user)->postJson('/api/seat-numbers', [
        'level' => 'ابتدائي',
        'grade' => 6,
        'language' => 'عربي',
        'academic_year' => $this->year->name,
        'starts_at' => 1000,
        'ends_at' => 1000,
        'allow_partial' => true,
    ])->assertStatus(201);

    expect(SeatNumber::count())->toBe(1);
    expect(StudentSeatAssignment::count())->toBe(1);
});

it('skips a full range and seats the leftover students in the new range', function () {
    $payload = [
        'level' => 'ابتدائي',
        'grade' => 6,
        'language' => 'عربي',
        'academic_year' => $this->year->name,
    ];

    $this->actingAs($this->user)->postJson('/api/seat-numbers', $payload + [
        'starts_at' => 1000,
        'ends_at' => 1000,
        'allow_partial' => true,
    ])->assertStatus(201);

    $this->actingAs($this->user)->postJson('/api/seat-numbers', $payload + [
        'starts_at' => 1001,
        'ends_at' => 1001,
    ])->assertStatus(201);

    expect(SeatNumber::count())->toBe(2);
    expect(StudentSeatAssignment::count())->toBe(2);
});
