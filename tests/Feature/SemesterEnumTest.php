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

it('normalizes null semester to year long', function () {
    expect(Semester::normalize(null)->value)->toBe('طوال العام');
});

it('normalizes empty string to year long', function () {
    expect(Semester::normalize('')->value)->toBe('طوال العام');
});

it('normalizes "طوال العام" to year long', function () {
    expect(Semester::normalize('طوال العام')->value)->toBe('طوال العام');
});

it('normalizes legacy "الاول" to first', function () {
    expect(Semester::normalize('الاول')->value)->toBe('الأول');
});

it('normalizes "الأول" to first', function () {
    expect(Semester::normalize('الأول')->value)->toBe('الأول');
});

it('normalizes "الثاني" to second', function () {
    expect(Semester::normalize('الثاني')->value)->toBe('الثاني');
});

it('returns conflicting scopes for first semester', function () {
    $scopes = Semester::First->conflictingScopes();
    expect($scopes)->toContain(Semester::First, Semester::YearLong)->and($scopes)->toHaveCount(2);
});

it('returns conflicting scopes for second semester', function () {
    $scopes = Semester::Second->conflictingScopes();
    expect($scopes)->toContain(Semester::Second, Semester::YearLong)->and($scopes)->toHaveCount(2);
});

it('returns conflicting scopes for year long', function () {
    $scopes = Semester::YearLong->conflictingScopes();
    expect($scopes)->toContain(Semester::First, Semester::Second, Semester::YearLong)->and($scopes)->toHaveCount(3);
});
