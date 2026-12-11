<?php

use App\Http\Resources\GradeSubjectResource;
use App\Models\Grade;
use App\Models\GradeSubject;
use App\Models\Subject;
use App\Models\SubjectType;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Tests\TestCase;

uses(TestCase::class, DatabaseTransactions::class);

it('computes single-semester final exam score summing only final components', function () {
    $gs = new GradeSubject([
        'semester' => 'الأول',
        'components' => [
            ['id' => 'coursework', 'name' => 'أعمال السنة', 'marks' => 20, 'is_final_exam' => false],
            ['id' => 'october', 'name' => 'أكتوبر', 'marks' => 10, 'is_final_exam' => false, 'is_monthly_exam' => true],
            ['id' => 'written_final', 'name' => 'تحريري', 'marks' => 50, 'is_final_exam' => true],
            ['id' => 'oral_final', 'name' => 'شفوي', 'marks' => 20, 'is_final_exam' => true],
        ],
    ]);

    expect($gs->getFinalExamScore([
        'coursework' => 20,
        'october' => 10,
        'written_final' => 35,
        'oral_final' => 12,
    ]))->toBe(47.0);

    // Missing final component counts as 0
    expect($gs->getFinalExamScore([
        'coursework' => 20,
        'written_final' => 30,
    ]))->toBe(30.0);

    // Empty marks returns 0.0
    expect($gs->getFinalExamScore([]))->toBe(0.0);
});

it('averages semester-1 and semester-2 final sums for year-long subjects', function () {
    $gs = new GradeSubject([
        'semester' => 'طوال العام',
        'components' => [
            ['id' => 'cw_first_semester', 'name' => 'أعمال - الأول', 'marks' => 20, 'is_final_exam' => false],
            ['id' => 'written_first_semester', 'name' => 'تحريري - الأول', 'marks' => 30, 'is_final_exam' => true],
            ['id' => 'oral_first_semester', 'name' => 'شفوي - الأول', 'marks' => 10, 'is_final_exam' => true],
            ['id' => 'cw_second_semester', 'name' => 'أعمال - الثاني', 'marks' => 20, 'is_final_exam' => false],
            ['id' => 'written_second_semester', 'name' => 'تحريري - الثاني', 'marks' => 30, 'is_final_exam' => true],
            ['id' => 'oral_second_semester', 'name' => 'شفوي - الثاني', 'marks' => 10, 'is_final_exam' => true],
        ],
    ]);

    // S1 final sum = 20 + 6 = 26, S2 final sum = 24 + 8 = 32 -> average = (26 + 32) / 2 = 29
    expect($gs->getFinalExamScore([
        'cw_first_semester' => 20,
        'written_first_semester' => 20,
        'oral_first_semester' => 6,
        'cw_second_semester' => 20,
        'written_second_semester' => 24,
        'oral_second_semester' => 8,
    ]))->toBe(29.0);

    expect($gs->maxFinalExamScore())->toBe(40.0);
});

it('computes maxFinalExamScore for single-semester subjects', function () {
    $gs = new GradeSubject([
        'semester' => 'الاول',
        'components' => [
            ['id' => 'cw', 'name' => 'أعمال', 'marks' => 40, 'is_final_exam' => false],
            ['id' => 'final', 'name' => 'نهائي', 'marks' => 60, 'is_final_exam' => true],
        ],
    ]);

    expect($gs->maxFinalExamScore())->toBe(60.0);
});

it('checks passedFinalGate for null, zero, positive thresholds, and subjects without finals', function () {
    $noGateNull = new GradeSubject([
        'final_min_marks' => null,
        'components' => [['id' => 'final', 'marks' => 60, 'is_final_exam' => true]],
    ]);
    expect($noGateNull->passedFinalGate(0.0))->toBeTrue();

    $noGateZero = new GradeSubject([
        'final_min_marks' => 0,
        'components' => [['id' => 'final', 'marks' => 60, 'is_final_exam' => true]],
    ]);
    expect($noGateZero->passedFinalGate(0.0))->toBeTrue();

    $gated = new GradeSubject([
        'final_min_marks' => 25,
        'components' => [['id' => 'final', 'marks' => 60, 'is_final_exam' => true]],
    ]);
    expect($gated->maxFinalExamScore())->toBe(60.0)
        ->and($gated->getFinalExamScore(['final' => 24.9]))->toBe(24.9)
        ->and($gated->passedFinalGate(24.9))->toBeFalse()
        ->and($gated->passedFinalGate(25.0))->toBeTrue()
        ->and($gated->passedFinalGate(40.0))->toBeTrue();

    $noFinals = new GradeSubject([
        'final_min_marks' => 25,
        'components' => [['id' => 'cw', 'marks' => 100, 'is_final_exam' => false]],
    ]);
    expect($noFinals->passedFinalGate(0.0))->toBeTrue();
});

it('persists final_min_marks on grade_subject and exposes it through pivots and GradeSubjectResource', function () {
    SubjectType::firstOrCreate(['name' => 'academic']);
    $grade = Grade::firstOrCreate(['grade' => 5], ['name' => 'الصف الخامس']);
    $subject = Subject::factory()->create(['name' => 'مادة اختبار بوابة النهائي', 'language' => 'عربي']);

    GradeSubject::create([
        'grade_id' => $grade->id,
        'subject_id' => $subject->id,
        'min_marks' => 50,
        'max_marks' => 100,
        'final_min_marks' => 25.5,
        'language' => 'عربي',
        'semester' => 'الأول',
        'components' => [
            ['id' => 'cw', 'name' => 'أعمال', 'marks' => 40, 'is_final_exam' => false],
            ['id' => 'final', 'name' => 'نهائي', 'marks' => 60, 'is_final_exam' => true],
        ],
    ]);

    $gradePivotSubject = $grade->subjects()->where('subjects.id', $subject->id)->first();
    $subjectPivotGrade = $subject->grades()->where('grades.id', $grade->id)->first();

    expect($gradePivotSubject->pivot->final_min_marks)->toBe(25.5)
        ->and($subjectPivotGrade->pivot->final_min_marks)->toBe(25.5);

    $resource = (new GradeSubjectResource($gradePivotSubject))->toArray(new Request);
    expect($resource['final_min_marks'])->toBe(25.5);
});
