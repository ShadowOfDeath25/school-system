<?php

use App\Models\AcademicYear;
use App\Models\Classroom;
use App\Models\Grade;
use App\Models\GradeSubject;
use App\Models\Marks;
use App\Models\Student;
use App\Models\Subject;
use App\Models\SubjectType;
use App\Models\User;
use App\Services\Promotion\PromotionEngineService;
use Illuminate\Support\Facades\Cache;

uses(\Illuminate\Foundation\Testing\DatabaseTransactions::class);

beforeEach(function () {
    SubjectType::firstOrCreate(['name' => 'academic']);
    $this->engine = app(PromotionEngineService::class);
    $this->user = User::factory()->create(['email' => 'promo_engine_' . uniqid() . '@example.com']);
    $this->fromYear = AcademicYear::firstOrCreate(['name' => '2091/2092'], ['active' => true]);
    $this->toYear = AcademicYear::firstOrCreate(['name' => '2092/2093'], ['active' => false]);
    AcademicYear::where('id', '!=', $this->fromYear->id)->update(['active' => false]);
    Cache::forget('academic_year.active');

    $this->gradeModel = Grade::firstOrCreate(['grade' => 5], ['name' => 'الصف الخامس']);
    $this->subject = Subject::factory()->create(['name' => 'الرياضيات_ترقية', 'language' => 'عربي']);
    $this->gradeSubject = GradeSubject::create([
        'grade_id' => $this->gradeModel->id,
        'subject_id' => $this->subject->id,
        'min_marks' => 50,
        'max_marks' => 100,
        'language' => 'عربي',
        'semester' => 'الأول',
        'components' => [
            ['id' => 'final', 'name' => 'الامتحان النهائي', 'marks' => 100, 'is_final_exam' => true],
        ],
    ]);
    Classroom::factory()->create([
        'grade' => 6,
        'language' => 'عربي',
        'level' => 'ابتدائي',
        'class_number' => 97,
        'max_capacity' => 30,
        'academic_year' => '2092/2093',
    ]);
});

it('executes promotion for passing students', function () {
    $student = Student::factory()->create([
        'grade' => 5,
        'language' => 'عربي',
        'level' => 'ابتدائي',
        'status' => 'نشط',
        'withdrawn' => false,
    ]);

    Marks::factory()->create([
        'student_id' => $student->id,
        'grade_subject_id' => $this->gradeSubject->id,
        'exam_id' => null,
        'marks' => 80,
        'component_id' => 'final',
        'semester' => 'الأول',
        'academic_year' => '2091/2092',
        'round' => 'first',
    ]);

    $batch = $this->engine->execute('2091/2092', 5, [$student->id], $this->user);
    $this->engine->finalize($batch);
    $batch->refresh();

    expect($batch->status)->toBe('completed');
    expect($batch->promoted_count)->toBe(1);
    expect($batch->total_students)->toBe(1);

    $student->refresh();
    expect($student->grade)->toBe(6);
    expect($student->status)->toBe('مستجد');
});

it('processes mixed results in a single batch', function () {
    $passingStudent = Student::factory()->create([
        'grade' => 5, 'language' => 'عربي', 'level' => 'ابتدائي',
        'status' => 'نشط', 'withdrawn' => false,
    ]);

    $failingStudent = Student::factory()->create([
        'grade' => 5, 'language' => 'عربي', 'level' => 'ابتدائي',
        'status' => 'نشط', 'withdrawn' => false,
    ]);

    Marks::factory()->create([
        'student_id' => $passingStudent->id,
        'grade_subject_id' => $this->gradeSubject->id,
        'exam_id' => null,
        'marks' => 80,
        'component_id' => 'final',
        'semester' => 'الأول',
        'academic_year' => '2091/2092',
        'round' => 'first',
    ]);

    Marks::factory()->create([
        'student_id' => $failingStudent->id,
        'grade_subject_id' => $this->gradeSubject->id,
        'exam_id' => null,
        'marks' => 20,
        'component_id' => 'final',
        'semester' => 'الأول',
        'academic_year' => '2091/2092',
        'round' => 'first',
    ]);

    $batch = $this->engine->execute('2091/2092', 5, [$passingStudent->id, $failingStudent->id], $this->user);

    expect($batch->batchStudents()->where('decision', 'promoted')->count())->toBe(1);
    expect($batch->batchStudents()->where('decision', 'دور_ثاني')->count())->toBe(1);
    expect($batch->total_students)->toBe(2);
});

it('prevents duplicate batch for same year pair', function () {
    $this->engine->execute('2091/2092', 5, [], $this->user);

    $this->expectException(\RuntimeException::class);
    $this->engine->execute('2091/2092', 5, [], $this->user);
});

it('rolls back a batch correctly', function () {
    $student = Student::factory()->create([
        'grade' => 5, 'language' => 'عربي', 'level' => 'ابتدائي',
        'status' => 'نشط', 'withdrawn' => false,
    ]);

    Marks::factory()->create([
        'student_id' => $student->id,
        'grade_subject_id' => $this->gradeSubject->id,
        'exam_id' => null,
        'marks' => 80,
        'component_id' => 'final',
        'semester' => 'الأول',
        'academic_year' => '2091/2092',
        'round' => 'first',
    ]);

    $batch = $this->engine->execute('2091/2092', 5, [$student->id], $this->user);

    $rollbackService = app(\App\Services\Promotion\RollbackService::class);
    $rollbackService->rollback($batch, $this->user);

    $student->refresh();
    expect($student->grade)->toBe(5);

    $batch->refresh();
    expect($batch->status)->toBe('rolled_back');
});
