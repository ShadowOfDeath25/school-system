<?php

use App\Models\AcademicYear;
use App\Models\Classroom;
use App\Models\Grade;
use App\Models\GradeSubject;
use App\Models\Marks;
use App\Models\PromotionBatch;
use App\Models\PromotionBatchStudent;
use App\Models\Student;
use App\Models\Subject;
use App\Models\SubjectType;
use App\Models\User;
use App\Services\CertificateService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;

uses(DatabaseTransactions::class);

beforeEach(function () {
    SubjectType::firstOrCreate(['name' => 'academic']);
    $this->service = app(CertificateService::class);
    $this->year = AcademicYear::firstOrCreate(['name' => '2096/2097'], ['active' => true]);
    AcademicYear::where('id', '!=', $this->year->id)->update(['active' => false]);
    Cache::forget('academic_year.active');

    $this->gradeModel = Grade::firstOrCreate(['grade' => 5], ['name' => 'الصف الخامس']);
    $this->classroom = Classroom::factory()->create([
        'grade' => 5,
        'language' => 'عربي',
        'level' => 'ابتدائي',
        'academic_year' => $this->year->name,
        'class_number' => 93,
    ]);
    $this->student = Student::factory()->create([
        'grade' => 5,
        'language' => 'عربي',
        'level' => 'ابتدائي',
        'classroom_id' => $this->classroom->id,
        'status' => 'نشط',
        'withdrawn' => false,
    ]);
});

it('shows failed final exam grade label when total passes but final gate fails in single-semester and both modes', function () {
    $subject = Subject::factory()->create(['name' => 'رياضيات_شهادة', 'language' => 'عربي']);
    $gs = GradeSubject::create([
        'grade_id' => $this->gradeModel->id,
        'subject_id' => $subject->id,
        'min_marks' => 50,
        'max_marks' => 100,
        'final_min_marks' => 30,
        'added_to_total' => true,
        'added_to_report' => true,
        'language' => 'عربي',
        'semester' => 'الأول',
        'components' => [
            ['id' => 'coursework', 'name' => 'أعمال السنة', 'marks' => 40, 'is_final_exam' => false],
            ['id' => 'final', 'name' => 'الامتحان النهائي', 'marks' => 60, 'is_final_exam' => true],
        ],
    ]);

    Marks::create(['student_id' => $this->student->id, 'grade_subject_id' => $gs->id, 'component_id' => 'coursework', 'semester' => 'الأول', 'marks' => 38, 'academic_year' => $this->year->name, 'round' => 'first']);
    Marks::create(['student_id' => $this->student->id, 'grade_subject_id' => $gs->id, 'component_id' => 'final', 'semester' => 'الأول', 'marks' => 20, 'academic_year' => $this->year->name, 'round' => 'first']);

    $sem1Cert = $this->service->getStudentCertificateData($this->student, $this->year->name, 'الأول');
    $sem1Subj = collect($sem1Cert['subjects'])->firstWhere('name', $subject->name);

    expect($sem1Subj['marks'])->toBe(58.0)
        ->and($sem1Subj['passed'])->toBeFalse()
        ->and($sem1Subj['grade_label'])->toBe('راسب في الامتحان النهائي')
        ->and($sem1Cert['category'])->toBe('دور_ثاني_eligible');

    $bothCert = $this->service->getStudentCertificateData($this->student, $this->year->name, 'both');
    $bothSubj = collect($bothCert['subjects'])->firstWhere('name', $subject->name);

    expect($bothSubj['passed'])->toBeFalse()
        ->and($bothSubj['grade_label'])->toBe('راسب في الامتحان النهائي')
        ->and($bothSubj['first']['passed'])->toBeFalse()
        ->and($bothSubj['first']['grade_label'])->toBe('راسب في الامتحان النهائي');
});

it('keeps percentage grade label when student fails total marks as well', function () {
    $subject = Subject::factory()->create(['name' => 'عربي_شهادة', 'language' => 'عربي']);
    $gs = GradeSubject::create([
        'grade_id' => $this->gradeModel->id,
        'subject_id' => $subject->id,
        'min_marks' => 50,
        'max_marks' => 100,
        'final_min_marks' => 30,
        'added_to_total' => true,
        'added_to_report' => true,
        'language' => 'عربي',
        'semester' => 'الأول',
        'components' => [
            ['id' => 'coursework', 'name' => 'أعمال السنة', 'marks' => 40, 'is_final_exam' => false],
            ['id' => 'final', 'name' => 'الامتحان النهائي', 'marks' => 60, 'is_final_exam' => true],
        ],
    ]);

    Marks::create(['student_id' => $this->student->id, 'grade_subject_id' => $gs->id, 'component_id' => 'coursework', 'semester' => 'الأول', 'marks' => 15, 'academic_year' => $this->year->name, 'round' => 'first']);
    Marks::create(['student_id' => $this->student->id, 'grade_subject_id' => $gs->id, 'component_id' => 'final', 'semester' => 'الأول', 'marks' => 15, 'academic_year' => $this->year->name, 'round' => 'first']);

    $cert = $this->service->getStudentCertificateData($this->student, $this->year->name, 'الأول');
    $subj = collect($cert['subjects'])->firstWhere('name', $subject->name);

    expect($subj['passed'])->toBeFalse()
        ->and($subj['grade_label'])->toBe('ضعيف');
});

it('applies final gate only to combined year-long certificate result and skips mid-year single-semester view', function () {
    $subject = Subject::factory()->create(['name' => 'انجليزي_طوال_العام', 'language' => 'عربي']);
    $gs = GradeSubject::create([
        'grade_id' => $this->gradeModel->id,
        'subject_id' => $subject->id,
        'min_marks' => 30,
        'max_marks' => 100,
        'final_min_marks' => 20,
        'added_to_total' => true,
        'added_to_report' => true,
        'language' => 'عربي',
        'semester' => 'طوال العام',
        'components' => [
            ['id' => 'cw_first_semester', 'name' => 'أعمال - الأول', 'marks' => 20, 'is_final_exam' => false],
            ['id' => 'final_first_semester', 'name' => 'نهائي - الأول', 'marks' => 30, 'is_final_exam' => true],
            ['id' => 'cw_second_semester', 'name' => 'أعمال - الثاني', 'marks' => 20, 'is_final_exam' => false],
            ['id' => 'final_second_semester', 'name' => 'نهائي - الثاني', 'marks' => 30, 'is_final_exam' => true],
        ],
    ]);

    // S1: 20 + 15 = 35/50 (70%, جيد جداً), S2: 20 + 15 = 35/50 (70%, جيد جداً), combined: 70 >= 50, final avg = 15 < 20
    Marks::create(['student_id' => $this->student->id, 'grade_subject_id' => $gs->id, 'component_id' => 'cw_first_semester', 'semester' => 'الأول', 'marks' => 20, 'academic_year' => $this->year->name, 'round' => 'first']);
    Marks::create(['student_id' => $this->student->id, 'grade_subject_id' => $gs->id, 'component_id' => 'final_first_semester', 'semester' => 'الأول', 'marks' => 15, 'academic_year' => $this->year->name, 'round' => 'first']);
    Marks::create(['student_id' => $this->student->id, 'grade_subject_id' => $gs->id, 'component_id' => 'cw_second_semester', 'semester' => 'الثاني', 'marks' => 20, 'academic_year' => $this->year->name, 'round' => 'first']);
    Marks::create(['student_id' => $this->student->id, 'grade_subject_id' => $gs->id, 'component_id' => 'final_second_semester', 'semester' => 'الثاني', 'marks' => 15, 'academic_year' => $this->year->name, 'round' => 'first']);

    $bothCert = $this->service->getStudentCertificateData($this->student, $this->year->name, 'both');
    $bothSubj = collect($bothCert['subjects'])->firstWhere('name', $subject->name);

    expect($bothSubj['passed'])->toBeFalse()
        ->and($bothSubj['grade_label'])->toBe('راسب في الامتحان النهائي')
        ->and($bothCert['category'])->toBe('دور_ثاني_eligible')
        ->and($bothSubj['first']['passed'])->toBeTrue()
        ->and($bothSubj['first']['grade_label'])->toBe('جيد جداً')
        ->and($bothSubj['second']['passed'])->toBeTrue()
        ->and($bothSubj['second']['grade_label'])->toBe('جيد جداً');

    // Mid-year semester 1 certificate skips whole-year gate
    $midYearCert = $this->service->getStudentCertificateData($this->student, $this->year->name, 'الأول');
    $midSubj = collect($midYearCert['subjects'])->firstWhere('name', $subject->name);

    expect($midSubj['passed'])->toBeTrue()
        ->and($midSubj['grade_label'])->not->toBe('راسب في الامتحان النهائي');
});

it('skips final gate in single-component certificate mode and clears failure when second round passed', function () {
    $subject = Subject::factory()->create(['name' => 'علوم_شهادة', 'language' => 'عربي']);
    $gs = GradeSubject::create([
        'grade_id' => $this->gradeModel->id,
        'subject_id' => $subject->id,
        'min_marks' => 50,
        'max_marks' => 100,
        'final_min_marks' => 30,
        'added_to_total' => true,
        'added_to_report' => true,
        'language' => 'عربي',
        'semester' => 'الأول',
        'components' => [
            ['id' => 'coursework', 'name' => 'أعمال السنة', 'marks' => 40, 'is_final_exam' => false],
            ['id' => 'final', 'name' => 'الامتحان النهائي', 'marks' => 60, 'is_final_exam' => true],
        ],
    ]);

    Marks::create(['student_id' => $this->student->id, 'grade_subject_id' => $gs->id, 'component_id' => 'coursework', 'semester' => 'الأول', 'marks' => 38, 'academic_year' => $this->year->name, 'round' => 'first']);
    Marks::create(['student_id' => $this->student->id, 'grade_subject_id' => $gs->id, 'component_id' => 'final', 'semester' => 'الأول', 'marks' => 20, 'academic_year' => $this->year->name, 'round' => 'first']);

    $compCert = $this->service->getStudentCertificateData($this->student, $this->year->name, 'الأول', 'أعمال السنة');
    $compSubj = collect($compCert['subjects'])->firstWhere('name', $subject->name);

    expect($compSubj['passed'])->toBeTrue()
        ->and($compSubj['grade_label'])->toBe('ممتاز')
        ->and($compCert['category'])->toBeNull();

    // Now simulate second round passed
    $user = User::factory()->create(['email' => 'cert_sr_' . uniqid() . '@example.com']);
    $batch = PromotionBatch::create([
        'from_academic_year' => $this->year->name,
        'to_academic_year' => '2097/2098',
        'grade' => 5,
        'status' => 'pending',
        'created_by' => $user->id,
    ]);
    PromotionBatchStudent::create([
        'promotion_batch_id' => $batch->id,
        'student_id' => $this->student->id,
        'from_grade' => 5,
        'decision' => 'دور_ثاني',
        'second_round_passed' => true,
    ]);
    Marks::create(['student_id' => $this->student->id, 'grade_subject_id' => $gs->id, 'component_id' => 'final', 'semester' => 'الأول', 'marks' => 40, 'academic_year' => $this->year->name, 'round' => 'second']);

    $afterSecondCert = $this->service->getStudentCertificateData($this->student, $this->year->name, 'الأول');
    $afterSubj = collect($afterSecondCert['subjects'])->firstWhere('name', $subject->name);

    expect($afterSubj['passed'])->toBeTrue()
        ->and($afterSubj['grade_label'])->not->toBe('راسب في الامتحان النهائي');
});

it('handles both-mode round-2 without inflating year-long marks or doubling single-semester max, and skips mid-year S1-only gate', function () {
    // 1. Single-semester subject with failed round-2 in 'both' mode must not fabricate S2 marks or double max
    $singleSubj = Subject::factory()->create(['name' => 'مفردة_دور2', 'language' => 'عربي']);
    $singleGS = GradeSubject::create([
        'grade_id' => $this->gradeModel->id,
        'subject_id' => $singleSubj->id,
        'min_marks' => 50,
        'max_marks' => 100,
        'final_min_marks' => 30,
        'added_to_total' => true,
        'added_to_report' => true,
        'language' => 'عربي',
        'semester' => 'الأول',
        'components' => [
            ['id' => 'cw', 'name' => 'أعمال', 'marks' => 40, 'is_final_exam' => false],
            ['id' => 'final', 'name' => 'نهائي', 'marks' => 60, 'is_final_exam' => true],
        ],
    ]);

    Marks::create(['student_id' => $this->student->id, 'grade_subject_id' => $singleGS->id, 'component_id' => 'cw', 'semester' => 'الأول', 'marks' => 38, 'academic_year' => $this->year->name, 'round' => 'first']);
    Marks::create(['student_id' => $this->student->id, 'grade_subject_id' => $singleGS->id, 'component_id' => 'final', 'semester' => 'الأول', 'marks' => 20, 'academic_year' => $this->year->name, 'round' => 'first']);
    Marks::create(['student_id' => $this->student->id, 'grade_subject_id' => $singleGS->id, 'component_id' => 'final', 'semester' => 'الأول', 'marks' => 25, 'academic_year' => $this->year->name, 'round' => 'second']);

    // 2. Year-long subject passed round-2 (entered only due to final_min_marks, S1=35, S2=35 >= min_marks/2=25)
    $ylSubj = Subject::factory()->create(['name' => 'طوال_دور2', 'language' => 'عربي']);
    $ylGS = GradeSubject::create([
        'grade_id' => $this->gradeModel->id,
        'subject_id' => $ylSubj->id,
        'min_marks' => 50,
        'max_marks' => 100,
        'final_min_marks' => 20,
        'added_to_total' => true,
        'added_to_report' => true,
        'language' => 'عربي',
        'semester' => 'طوال العام',
        'components' => [
            ['id' => 'cw_first_semester', 'name' => 'أعمال - الأول', 'marks' => 20, 'is_final_exam' => false],
            ['id' => 'final_first_semester', 'name' => 'نهائي - الأول', 'marks' => 30, 'is_final_exam' => true],
            ['id' => 'cw_second_semester', 'name' => 'أعمال - الثاني', 'marks' => 20, 'is_final_exam' => false],
            ['id' => 'final_second_semester', 'name' => 'نهائي - الثاني', 'marks' => 30, 'is_final_exam' => true],
        ],
    ]);

    Marks::create(['student_id' => $this->student->id, 'grade_subject_id' => $ylGS->id, 'component_id' => 'cw_first_semester', 'semester' => 'الأول', 'marks' => 20, 'academic_year' => $this->year->name, 'round' => 'first']);
    Marks::create(['student_id' => $this->student->id, 'grade_subject_id' => $ylGS->id, 'component_id' => 'final_first_semester', 'semester' => 'الأول', 'marks' => 15, 'academic_year' => $this->year->name, 'round' => 'first']);
    Marks::create(['student_id' => $this->student->id, 'grade_subject_id' => $ylGS->id, 'component_id' => 'cw_second_semester', 'semester' => 'الثاني', 'marks' => 20, 'academic_year' => $this->year->name, 'round' => 'first']);
    Marks::create(['student_id' => $this->student->id, 'grade_subject_id' => $ylGS->id, 'component_id' => 'final_second_semester', 'semester' => 'الثاني', 'marks' => 15, 'academic_year' => $this->year->name, 'round' => 'first']);
    Marks::create(['student_id' => $this->student->id, 'grade_subject_id' => $ylGS->id, 'component_id' => 'final_first_semester', 'semester' => 'الأول', 'marks' => 22, 'academic_year' => $this->year->name, 'round' => 'second']);
    Marks::create(['student_id' => $this->student->id, 'grade_subject_id' => $ylGS->id, 'component_id' => 'final_second_semester', 'semester' => 'الثاني', 'marks' => 22, 'academic_year' => $this->year->name, 'round' => 'second']);

    $user = User::factory()->create(['email' => 'cert_both_r2_' . uniqid() . '@example.com']);
    $batch = PromotionBatch::create([
        'from_academic_year' => $this->year->name,
        'to_academic_year' => '2097/2098',
        'grade' => 5,
        'status' => 'pending',
        'created_by' => $user->id,
    ]);
    PromotionBatchStudent::create([
        'promotion_batch_id' => $batch->id,
        'student_id' => $this->student->id,
        'from_grade' => 5,
        'decision' => 'دور_ثاني',
        'second_round_passed' => true,
    ]);

    // 3. Year-long subject with ONLY Semester 1 marks in 'both' mode (mid-year)
    $midSubj = Subject::factory()->create(['name' => 'نصف_عام_طوال', 'language' => 'عربي']);
    $midGS = GradeSubject::create([
        'grade_id' => $this->gradeModel->id,
        'subject_id' => $midSubj->id,
        'min_marks' => 50,
        'max_marks' => 100,
        'final_min_marks' => 20,
        'added_to_total' => true,
        'added_to_report' => true,
        'language' => 'عربي',
        'semester' => 'طوال العام',
        'components' => [
            ['id' => 'cw_first_semester', 'name' => 'أعمال - الأول', 'marks' => 20, 'is_final_exam' => false],
            ['id' => 'final_first_semester', 'name' => 'نهائي - الأول', 'marks' => 30, 'is_final_exam' => true],
            ['id' => 'cw_second_semester', 'name' => 'أعمال - الثاني', 'marks' => 20, 'is_final_exam' => false],
            ['id' => 'final_second_semester', 'name' => 'نهائي - الثاني', 'marks' => 30, 'is_final_exam' => true],
        ],
    ]);
    Marks::create(['student_id' => $this->student->id, 'grade_subject_id' => $midGS->id, 'component_id' => 'cw_first_semester', 'semester' => 'الأول', 'marks' => 20, 'academic_year' => $this->year->name, 'round' => 'first']);
    Marks::create(['student_id' => $this->student->id, 'grade_subject_id' => $midGS->id, 'component_id' => 'final_first_semester', 'semester' => 'الأول', 'marks' => 28, 'academic_year' => $this->year->name, 'round' => 'first']);

    $cert = $this->service->getStudentCertificateData($this->student, $this->year->name, 'both');
    $singleResult = collect($cert['subjects'])->firstWhere('name', $singleSubj->name);
    $ylResult = collect($cert['subjects'])->firstWhere('name', $ylSubj->name);
    $midResult = collect($cert['subjects'])->firstWhere('name', $midSubj->name);

    expect($singleResult['has_second'])->toBeFalse()
        ->and($singleResult['max'])->toBe(100.0)
        ->and($singleResult['min'])->toBe(50.0)
        ->and($ylResult['marks'])->toBe(70.0)
        ->and($ylResult['grade_label'])->toBe('جيد جداً')
        ->and($midResult['passed'])->toBeTrue()
        ->and($midResult['grade_label'])->toBe('ممتاز');
});
