<?php

use App\Models\AcademicYear;
use App\Models\Grade;
use App\Models\GradeSubject;
use App\Models\Marks;
use App\Models\Student;
use App\Models\Subject;
use App\Models\SubjectType;
use App\Services\Promotion\PromotionEligibilityService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

uses(TestCase::class, DatabaseTransactions::class);

beforeEach(function () {
    SubjectType::firstOrCreate(['name' => 'academic']);
    $this->service = new PromotionEligibilityService;
    $this->year = AcademicYear::firstOrCreate(
        ['name' => '2095-2096'],
        ['active' => true]
    );
    $this->grade5 = Grade::firstOrCreate(['grade' => 5], ['name' => 'الثالث الابتدائي']);
    $this->grade11 = Grade::firstOrCreate(['grade' => 11], ['name' => 'الثالث الاعدادي']);
    $this->subject = Subject::factory()->create(['name' => 'الرياضيات_اختبار', 'language' => 'عربي']);
    $this->gradeSubject = GradeSubject::create([
        'grade_id' => $this->grade5->id,
        'subject_id' => $this->subject->id,
        'min_marks' => 50,
        'max_marks' => 100,
        'language' => 'عربي',
        'semester' => 'الأول',
        'components' => [
            ['id' => 'final', 'name' => 'الامتحان النهائي', 'marks' => 100, 'is_final_exam' => true],
        ],
    ]);
    $this->grade11Subject = GradeSubject::create([
        'grade_id' => $this->grade11->id,
        'subject_id' => $this->subject->id,
        'min_marks' => 50,
        'max_marks' => 100,
        'language' => 'عربي',
        'semester' => 'الأول',
        'components' => [
            ['id' => 'final', 'name' => 'الامتحان النهائي', 'marks' => 100, 'is_final_exam' => true],
        ],
    ]);
});

it('evaluates a student who passed all subjects as passed', function () {
    $student = Student::factory()->create([
        'grade' => 5,
        'language' => 'عربي',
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
        'academic_year' => $this->year->name,
        'round' => 'first',
    ]);

    $result = $this->service->evaluateStudent($student, $this->year);

    expect($result['category'])->toBe('passed');
});

it('evaluates a student who failed one subject as دور_ثاني_eligible', function () {
    $student = Student::factory()->create([
        'grade' => 5,
        'language' => 'عربي',
        'status' => 'نشط',
        'withdrawn' => false,
    ]);

    Marks::factory()->create([
        'student_id' => $student->id,
        'grade_subject_id' => $this->gradeSubject->id,
        'exam_id' => null,
        'marks' => 30,
        'component_id' => 'final',
        'semester' => 'الأول',
        'academic_year' => $this->year->name,
        'round' => 'first',
    ]);

    $result = $this->service->evaluateStudent($student, $this->year);

    expect($result['category'])->toBe('دور_ثاني_eligible');
});

it('evaluates a grade 11 student who passed as graduated', function () {
    $student = Student::factory()->create([
        'grade' => 11,
        'language' => 'عربي',
        'status' => 'نشط',
        'withdrawn' => false,
    ]);

    Marks::factory()->create([
        'student_id' => $student->id,
        'grade_subject_id' => $this->grade11Subject->id,
        'exam_id' => null,
        'marks' => 90,
        'component_id' => 'final',
        'semester' => 'الأول',
        'academic_year' => $this->year->name,
        'round' => 'first',
    ]);

    $result = $this->service->evaluateStudent($student, $this->year);

    expect($result['category'])->toBe('graduated');
});

it('evaluates a student with no marks as دور_ثاني_eligible', function () {
    $student = Student::factory()->create([
        'grade' => 5,
        'language' => 'عربي',
        'status' => 'نشط',
        'withdrawn' => false,
    ]);

    $result = $this->service->evaluateStudent($student, $this->year);

    expect($result['category'])->toBe('دور_ثاني_eligible');
});

it('excludes withdrawn students from preview', function () {
    Student::factory()->create([
        'grade' => 5,
        'language' => 'عربي',
        'withdrawn' => true,
    ]);

    $results = $this->service->preview($this->year->name, 5, 'عربي');

    expect($results->where('student.withdrawn', true))->toHaveCount(0);
});

it('excludes already graduated students from preview', function () {
    Student::factory()->create([
        'grade' => 5,
        'language' => 'عربي',
        'withdrawn' => false,
        'status' => 'متخرج',
    ]);

    $results = $this->service->preview($this->year->name, 5, 'عربي');

    expect($results->where('student.status', 'متخرج'))->toHaveCount(0);
});

it('determines category correctly for various scenarios', function () {
    expect($this->service->determineCategory(5, [
        ['passed' => true], ['passed' => true], ['passed' => true],
    ]))->toBe('passed');

    expect($this->service->determineCategory(5, [
        ['passed' => true], ['passed' => false],
    ]))->toBe('دور_ثاني_eligible');

    expect($this->service->determineCategory(5, [
        ['passed' => false], ['passed' => false], ['passed' => false],
    ]))->toBe('دور_ثاني_eligible');

    expect($this->service->determineCategory(11, [
        ['passed' => true], ['passed' => true],
    ]))->toBe('graduated');
});

it('returns correct level for each grade', function () {
    expect($this->service->levelForGrade(1))->toBe('رياض أطفال');
    expect($this->service->levelForGrade(2))->toBe('رياض أطفال');
    expect($this->service->levelForGrade(3))->toBe('ابتدائي');
    expect($this->service->levelForGrade(8))->toBe('ابتدائي');
    expect($this->service->levelForGrade(9))->toBe('اعدادي');
    expect($this->service->levelForGrade(11))->toBe('اعدادي');
});

it('fails a student who passes total marks but fails the final exam gate', function () {
    $gatedSubject = Subject::factory()->create(['name' => 'علوم_بوابة', 'language' => 'عربي']);
    $gatedGS = GradeSubject::create([
        'grade_id' => $this->grade5->id,
        'subject_id' => $gatedSubject->id,
        'min_marks' => 50,
        'max_marks' => 100,
        'final_min_marks' => 30,
        'language' => 'عربي',
        'semester' => 'الأول',
        'components' => [
            ['id' => 'coursework', 'name' => 'أعمال السنة', 'marks' => 40, 'is_final_exam' => false],
            ['id' => 'final', 'name' => 'الامتحان النهائي', 'marks' => 60, 'is_final_exam' => true],
        ],
    ]);

    $student = Student::factory()->create([
        'grade' => 5,
        'language' => 'عربي',
        'status' => 'نشط',
        'withdrawn' => false,
    ]);

    // Pass original subject
    Marks::factory()->create([
        'student_id' => $student->id,
        'grade_subject_id' => $this->gradeSubject->id,
        'marks' => 80,
        'component_id' => 'final',
        'semester' => 'الأول',
        'academic_year' => $this->year->name,
        'round' => 'first',
    ]);

    // Gated subject: total = 35 + 20 = 55 >= 50, but final = 20 < 30
    Marks::factory()->create([
        'student_id' => $student->id,
        'grade_subject_id' => $gatedGS->id,
        'marks' => 35,
        'component_id' => 'coursework',
        'semester' => 'الأول',
        'academic_year' => $this->year->name,
        'round' => 'first',
    ]);
    Marks::factory()->create([
        'student_id' => $student->id,
        'grade_subject_id' => $gatedGS->id,
        'marks' => 20,
        'component_id' => 'final',
        'semester' => 'الأول',
        'academic_year' => $this->year->name,
        'round' => 'first',
    ]);

    $result = $this->service->evaluateStudent($student, $this->year);
    $detail = $result['subjects']->firstWhere('grade_subject_id', $gatedGS->id);

    expect($detail['passed'])->toBeFalse()
        ->and($detail['final_exam_score'])->toBe(20.0)
        ->and((float) $detail['final_min_marks'])->toBe(30.0)
        ->and($result['category'])->toBe('دور_ثاني_eligible')
        ->and($this->service->isSubjectPassed($student, $gatedGS, $this->year))->toBeFalse();
});

it('applies final gate to averaged semester finals on year-long subjects', function () {
    $ylSubject = Subject::factory()->create(['name' => 'دراسات_طوال_العام', 'language' => 'عربي']);
    $ylGS = GradeSubject::create([
        'grade_id' => $this->grade5->id,
        'subject_id' => $ylSubject->id,
        'min_marks' => 50,
        'max_marks' => 100,
        'final_min_marks' => 25,
        'language' => 'عربي',
        'semester' => 'طوال العام',
        'components' => [
            ['id' => 'cw_first_semester', 'name' => 'أعمال - الأول', 'marks' => 20, 'is_final_exam' => false],
            ['id' => 'final_first_semester', 'name' => 'نهائي - الأول', 'marks' => 30, 'is_final_exam' => true],
            ['id' => 'cw_second_semester', 'name' => 'أعمال - الثاني', 'marks' => 20, 'is_final_exam' => false],
            ['id' => 'final_second_semester', 'name' => 'نهائي - الثاني', 'marks' => 30, 'is_final_exam' => true],
        ],
    ]);

    $failingStudent = Student::factory()->create(['grade' => 5, 'language' => 'عربي', 'status' => 'نشط', 'withdrawn' => false]);
    $passingStudent = Student::factory()->create(['grade' => 5, 'language' => 'عربي', 'status' => 'نشط', 'withdrawn' => false]);

    foreach ([$failingStudent, $passingStudent] as $s) {
        Marks::factory()->create(['student_id' => $s->id, 'grade_subject_id' => $this->gradeSubject->id, 'marks' => 80, 'component_id' => 'final', 'semester' => 'الأول', 'academic_year' => $this->year->name, 'round' => 'first']);
        Marks::factory()->create(['student_id' => $s->id, 'grade_subject_id' => $ylGS->id, 'marks' => 20, 'component_id' => 'cw_first_semester', 'semester' => 'الأول', 'academic_year' => $this->year->name, 'round' => 'first']);
        Marks::factory()->create(['student_id' => $s->id, 'grade_subject_id' => $ylGS->id, 'marks' => 20, 'component_id' => 'cw_second_semester', 'semester' => 'الثاني', 'academic_year' => $this->year->name, 'round' => 'first']);
    }

    // Failing student: finals 20 & 24 -> avg 22 < 25 (total 84 >= 50)
    Marks::factory()->create(['student_id' => $failingStudent->id, 'grade_subject_id' => $ylGS->id, 'marks' => 20, 'component_id' => 'final_first_semester', 'semester' => 'الأول', 'academic_year' => $this->year->name, 'round' => 'first']);
    Marks::factory()->create(['student_id' => $failingStudent->id, 'grade_subject_id' => $ylGS->id, 'marks' => 24, 'component_id' => 'final_second_semester', 'semester' => 'الثاني', 'academic_year' => $this->year->name, 'round' => 'first']);

    // Passing student: finals 24 & 28 -> avg 26 >= 25
    Marks::factory()->create(['student_id' => $passingStudent->id, 'grade_subject_id' => $ylGS->id, 'marks' => 24, 'component_id' => 'final_first_semester', 'semester' => 'الأول', 'academic_year' => $this->year->name, 'round' => 'first']);
    Marks::factory()->create(['student_id' => $passingStudent->id, 'grade_subject_id' => $ylGS->id, 'marks' => 28, 'component_id' => 'final_second_semester', 'semester' => 'الثاني', 'academic_year' => $this->year->name, 'round' => 'first']);

    $failEval = $this->service->evaluateStudent($failingStudent, $this->year);
    $passEval = $this->service->evaluateStudent($passingStudent, $this->year);

    expect($failEval['subjects']->firstWhere('grade_subject_id', $ylGS->id)['passed'])->toBeFalse()
        ->and($failEval['subjects']->firstWhere('grade_subject_id', $ylGS->id)['final_exam_score'])->toBe(22.0)
        ->and($passEval['subjects']->firstWhere('grade_subject_id', $ylGS->id)['passed'])->toBeTrue()
        ->and($passEval['subjects']->firstWhere('grade_subject_id', $ylGS->id)['final_exam_score'])->toBe(26.0);
});

it('skips final gate when final_min_marks is null or zero and treats missing final marks as zero', function () {
    $unGatedSubject = Subject::factory()->create(['name' => 'بدون_بوابة', 'language' => 'عربي']);
    $unGatedGS = GradeSubject::create([
        'grade_id' => $this->grade5->id,
        'subject_id' => $unGatedSubject->id,
        'min_marks' => 50,
        'max_marks' => 100,
        'final_min_marks' => 0,
        'language' => 'عربي',
        'semester' => 'الأول',
        'components' => [
            ['id' => 'cw', 'name' => 'أعمال', 'marks' => 60, 'is_final_exam' => false],
            ['id' => 'final', 'name' => 'نهائي', 'marks' => 40, 'is_final_exam' => true],
        ],
    ]);

    $missingFinalSubject = Subject::factory()->create(['name' => 'نهائي_ناقص', 'language' => 'عربي']);
    $missingFinalGS = GradeSubject::create([
        'grade_id' => $this->grade5->id,
        'subject_id' => $missingFinalSubject->id,
        'min_marks' => 50,
        'max_marks' => 100,
        'final_min_marks' => 15,
        'language' => 'عربي',
        'semester' => 'الأول',
        'components' => [
            ['id' => 'cw', 'name' => 'أعمال', 'marks' => 60, 'is_final_exam' => false],
            ['id' => 'final', 'name' => 'نهائي', 'marks' => 40, 'is_final_exam' => true],
        ],
    ]);

    $student = Student::factory()->create(['grade' => 5, 'language' => 'عربي', 'status' => 'نشط', 'withdrawn' => false]);
    Marks::factory()->create(['student_id' => $student->id, 'grade_subject_id' => $this->gradeSubject->id, 'marks' => 80, 'component_id' => 'final', 'semester' => 'الأول', 'academic_year' => $this->year->name, 'round' => 'first']);
    Marks::factory()->create(['student_id' => $student->id, 'grade_subject_id' => $unGatedGS->id, 'marks' => 55, 'component_id' => 'cw', 'semester' => 'الأول', 'academic_year' => $this->year->name, 'round' => 'first']);
    Marks::factory()->create(['student_id' => $student->id, 'grade_subject_id' => $unGatedGS->id, 'marks' => 5, 'component_id' => 'final', 'semester' => 'الأول', 'academic_year' => $this->year->name, 'round' => 'first']);
    // Only coursework recorded for missingFinalGS (55 >= 50), final mark row absent
    Marks::factory()->create(['student_id' => $student->id, 'grade_subject_id' => $missingFinalGS->id, 'marks' => 55, 'component_id' => 'cw', 'semester' => 'الأول', 'academic_year' => $this->year->name, 'round' => 'first']);

    $eval = $this->service->evaluateStudent($student, $this->year);

    expect($eval['subjects']->firstWhere('grade_subject_id', $unGatedGS->id)['passed'])->toBeTrue()
        ->and($eval['subjects']->firstWhere('grade_subject_id', $missingFinalGS->id)['final_exam_score'])->toBe(0.0)
        ->and($eval['subjects']->firstWhere('grade_subject_id', $missingFinalGS->id)['passed'])->toBeFalse();
});

it('evaluates second-round marks using the round parameter and final gate', function () {
    $gatedSubject = Subject::factory()->create(['name' => 'دور_ثاني_بوابة', 'language' => 'عربي']);
    $gatedGS = GradeSubject::create([
        'grade_id' => $this->grade5->id,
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

    $student = Student::factory()->create(['grade' => 5, 'language' => 'عربي', 'status' => 'نشط', 'withdrawn' => false]);
    Marks::factory()->create(['student_id' => $student->id, 'grade_subject_id' => $gatedGS->id, 'marks' => 35, 'component_id' => 'cw', 'semester' => 'الأول', 'academic_year' => $this->year->name, 'round' => 'second']);
    Marks::factory()->create(['student_id' => $student->id, 'grade_subject_id' => $gatedGS->id, 'marks' => 32, 'component_id' => 'final', 'semester' => 'الأول', 'academic_year' => $this->year->name, 'round' => 'second']);

    $secondEval = $this->service->evaluateStudent($student, $this->year, 'second');

    expect($secondEval['subjects']->firstWhere('grade_subject_id', $gatedGS->id)['passed'])->toBeTrue()
        ->and($secondEval['subjects']->firstWhere('grade_subject_id', $gatedGS->id)['final_exam_score'])->toBe(32.0);
});
