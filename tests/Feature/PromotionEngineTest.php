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

it('marks student as دور_ثاني when total passes but final exam gate fails', function () {
    $gatedSubject = Subject::factory()->create(['name' => 'علوم_ترقية_بوابة', 'language' => 'عربي']);
    $gatedGS = GradeSubject::create([
        'grade_id' => $this->gradeModel->id,
        'subject_id' => $gatedSubject->id,
        'min_marks' => 50,
        'max_marks' => 100,
        'final_min_marks' => 30,
        'language' => 'عربي',
        'semester' => 'الأول',
        'components' => [
            ['id' => 'cw', 'name' => 'أعمال', 'marks' => 40, 'is_final_exam' => false],
            ['id' => 'final', 'name' => 'نهائي', 'marks' => 60, 'is_final_exam' => true],
        ],
    ]);

    $student = Student::factory()->create([
        'grade' => 5, 'language' => 'عربي', 'level' => 'ابتدائي',
        'status' => 'نشط', 'withdrawn' => false,
    ]);

    Marks::factory()->create([
        'student_id' => $student->id, 'grade_subject_id' => $this->gradeSubject->id,
        'marks' => 80, 'component_id' => 'final', 'semester' => 'الأول', 'academic_year' => '2091/2092', 'round' => 'first',
    ]);
    Marks::factory()->create([
        'student_id' => $student->id, 'grade_subject_id' => $gatedGS->id,
        'marks' => 38, 'component_id' => 'cw', 'semester' => 'الأول', 'academic_year' => '2091/2092', 'round' => 'first',
    ]);
    Marks::factory()->create([
        'student_id' => $student->id, 'grade_subject_id' => $gatedGS->id,
        'marks' => 20, 'component_id' => 'final', 'semester' => 'الأول', 'academic_year' => '2091/2092', 'round' => 'first',
    ]);

    $batch = $this->engine->execute('2091/2092', 5, [$student->id], $this->user);

    $batchStudent = $batch->batchStudents()->where('student_id', $student->id)->firstOrFail();
    expect($batchStudent->decision)->toBe('دور_ثاني');
});

it('recomputes second round server-side preserving round-1 passed subjects and ignoring client passed flags', function () {
    $subjectB = Subject::factory()->create(['name' => 'بوابة_دور_ثاني', 'language' => 'عربي']);
    $gsB = GradeSubject::create([
        'grade_id' => $this->gradeModel->id,
        'subject_id' => $subjectB->id,
        'min_marks' => 50,
        'max_marks' => 100,
        'final_min_marks' => 30,
        'language' => 'عربي',
        'semester' => 'الأول',
        'components' => [
            ['id' => 'cw', 'name' => 'أعمال', 'marks' => 40, 'is_final_exam' => false],
            ['id' => 'final', 'name' => 'نهائي', 'marks' => 60, 'is_final_exam' => true],
        ],
    ]);

    $failingR2Student = Student::factory()->create(['grade' => 5, 'language' => 'عربي', 'level' => 'ابتدائي', 'status' => 'نشط', 'withdrawn' => false]);
    $passingR2Student = Student::factory()->create(['grade' => 5, 'language' => 'عربي', 'level' => 'ابتدائي', 'status' => 'نشط', 'withdrawn' => false]);

    foreach ([$failingR2Student, $passingR2Student] as $s) {
        // Passed subjectA in round 1; NO round-2 marks for subjectA
        Marks::factory()->create(['student_id' => $s->id, 'grade_subject_id' => $this->gradeSubject->id, 'marks' => 80, 'component_id' => 'final', 'semester' => 'الأول', 'academic_year' => '2091/2092', 'round' => 'first']);
        // Failed subjectB in round 1
        Marks::factory()->create(['student_id' => $s->id, 'grade_subject_id' => $gsB->id, 'marks' => 35, 'component_id' => 'cw', 'semester' => 'الأول', 'academic_year' => '2091/2092', 'round' => 'first']);
        Marks::factory()->create(['student_id' => $s->id, 'grade_subject_id' => $gsB->id, 'marks' => 15, 'component_id' => 'final', 'semester' => 'الأول', 'academic_year' => '2091/2092', 'round' => 'first']);
    }

    // Round-2 for failingR2Student: total 55 >= 50, final 20 < 30 (fails final gate)
    Marks::factory()->create(['student_id' => $failingR2Student->id, 'grade_subject_id' => $gsB->id, 'marks' => 35, 'component_id' => 'cw', 'semester' => 'الأول', 'academic_year' => '2091/2092', 'round' => 'second']);
    Marks::factory()->create(['student_id' => $failingR2Student->id, 'grade_subject_id' => $gsB->id, 'marks' => 20, 'component_id' => 'final', 'semester' => 'الأول', 'academic_year' => '2091/2092', 'round' => 'second']);

    // Round-2 for passingR2Student: total 65 >= 50, final 35 >= 30 (passes both gates)
    Marks::factory()->create(['student_id' => $passingR2Student->id, 'grade_subject_id' => $gsB->id, 'marks' => 30, 'component_id' => 'cw', 'semester' => 'الأول', 'academic_year' => '2091/2092', 'round' => 'second']);
    Marks::factory()->create(['student_id' => $passingR2Student->id, 'grade_subject_id' => $gsB->id, 'marks' => 35, 'component_id' => 'final', 'semester' => 'الأول', 'academic_year' => '2091/2092', 'round' => 'second']);

    $batch = $this->engine->execute('2091/2092', 5, [$failingR2Student->id, $passingR2Student->id], $this->user);

    // Client sends passed=true for failingR2Student -> server overrides to false
    $this->engine->resolveSecondRound($batch, $failingR2Student, [
        ['grade_subject_id' => $gsB->id, 'passed' => true],
    ]);
    $bsFail = $batch->batchStudents()->where('student_id', $failingR2Student->id)->firstOrFail();
    expect($bsFail->second_round_passed)->toBeFalse()
        ->and($bsFail->notes)->toBe('دور ثاني - رسب');

    // Client sends passed=false for passingR2Student -> server overrides to true (while subjectA has no round-2 marks)
    $this->engine->resolveSecondRound($batch, $passingR2Student, [
        ['grade_subject_id' => $gsB->id, 'passed' => false],
    ]);
    $bsPass = $batch->batchStudents()->where('student_id', $passingR2Student->id)->firstOrFail();
    expect($bsPass->second_round_passed)->toBeTrue()
        ->and($bsPass->notes)->toBe('دور ثاني - نجح');
});

it('recomputes promoteSecondRound and supplementary endpoints server-side', function () {
    foreach (['view promotion', 'update promotion'] as $perm) {
        \Spatie\Permission\Models\Permission::firstOrCreate(['name' => $perm, 'guard_name' => 'web']);
    }
    $this->user->givePermissionTo(['view promotion', 'update promotion']);
    \Laravel\Sanctum\Sanctum::actingAs($this->user);

    $subjectB = Subject::factory()->create(['name' => 'نهائي_رابط', 'language' => 'عربي']);
    $gsB = GradeSubject::create([
        'grade_id' => $this->gradeModel->id,
        'subject_id' => $subjectB->id,
        'min_marks' => 50,
        'max_marks' => 100,
        'final_min_marks' => 30,
        'language' => 'عربي',
        'semester' => 'الأول',
        'components' => [
            ['id' => 'cw', 'name' => 'أعمال', 'marks' => 40, 'is_final_exam' => false],
            ['id' => 'final', 'name' => 'نهائي', 'marks' => 60, 'is_final_exam' => true],
        ],
    ]);

    $sFail = Student::factory()->create(['grade' => 5, 'language' => 'عربي', 'level' => 'ابتدائي', 'status' => 'نشط', 'withdrawn' => false]);
    $sPass = Student::factory()->create(['grade' => 5, 'language' => 'عربي', 'level' => 'ابتدائي', 'status' => 'نشط', 'withdrawn' => false]);

    foreach ([$sFail, $sPass] as $s) {
        Marks::factory()->create(['student_id' => $s->id, 'grade_subject_id' => $this->gradeSubject->id, 'marks' => 80, 'component_id' => 'final', 'semester' => 'الأول', 'academic_year' => '2091/2092', 'round' => 'first']);
        Marks::factory()->create(['student_id' => $s->id, 'grade_subject_id' => $gsB->id, 'marks' => 35, 'component_id' => 'cw', 'semester' => 'الأول', 'academic_year' => '2091/2092', 'round' => 'first']);
        Marks::factory()->create(['student_id' => $s->id, 'grade_subject_id' => $gsB->id, 'marks' => 15, 'component_id' => 'final', 'semester' => 'الأول', 'academic_year' => '2091/2092', 'round' => 'first']);
    }

    // sFail round 2: total 55 >= 50, final 20 < 30 -> fail
    Marks::factory()->create(['student_id' => $sFail->id, 'grade_subject_id' => $gsB->id, 'marks' => 35, 'component_id' => 'cw', 'semester' => 'الأول', 'academic_year' => '2091/2092', 'round' => 'second']);
    Marks::factory()->create(['student_id' => $sFail->id, 'grade_subject_id' => $gsB->id, 'marks' => 20, 'component_id' => 'final', 'semester' => 'الأول', 'academic_year' => '2091/2092', 'round' => 'second']);

    // sPass round 2: total 65 >= 50, final 35 >= 30 -> pass
    Marks::factory()->create(['student_id' => $sPass->id, 'grade_subject_id' => $gsB->id, 'marks' => 30, 'component_id' => 'cw', 'semester' => 'الأول', 'academic_year' => '2091/2092', 'round' => 'second']);
    Marks::factory()->create(['student_id' => $sPass->id, 'grade_subject_id' => $gsB->id, 'marks' => 35, 'component_id' => 'final', 'semester' => 'الأول', 'academic_year' => '2091/2092', 'round' => 'second']);

    $batch = $this->engine->execute('2091/2092', 5, [$sFail->id, $sPass->id], $this->user);

    // promoteSecondRound must NOT blindly set true and returns second_round_passed
    $this->postJson("/api/marks/second-round/{$sFail->id}/promote")
        ->assertSuccessful()
        ->assertJsonPath('second_round_passed', false);
    expect($batch->batchStudents()->where('student_id', $sFail->id)->firstOrFail()->second_round_passed)->toBeFalse();

    // supplementarySubjects returns round-1 passed and server-resolved pass status
    $suppRes = $this->getJson("/api/promotion/batches/{$batch->id}/students/{$sPass->id}/supplementary-subjects")
        ->assertSuccessful();

    $subjA = collect($suppRes->json('subjects'))->firstWhere('grade_subject_id', $this->gradeSubject->id);
    $subjB = collect($suppRes->json('subjects'))->firstWhere('grade_subject_id', $gsB->id);

    expect($subjA['passed'])->toBeTrue()
        ->and($subjA['resolved_passed'])->toBeTrue()
        ->and($subjB['passed'])->toBeFalse()
        ->and($subjB['resolved_passed'])->toBeTrue()
        ->and((float) $subjB['second_round_marks'])->toBe(65.0);

    // resolve endpoint succeeds without results.*.passed
    $this->postJson('/api/promotion/supplementary-exam/resolve', [
        'promotion_batch_id' => $batch->id,
        'student_id' => $sPass->id,
        'results' => [
            ['grade_subject_id' => $gsB->id],
        ],
    ])->assertSuccessful();

    expect($batch->batchStudents()->where('student_id', $sPass->id)->firstOrFail()->second_round_passed)->toBeTrue();
});
