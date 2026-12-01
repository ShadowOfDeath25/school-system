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
use App\Services\CertificateService;
use App\Services\MarksReportService;
use App\Services\Promotion\PromotionEligibilityService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;

uses(DatabaseTransactions::class);

beforeEach(function () {
    SubjectType::firstOrCreate(['name' => 'academic']);

    $this->year = AcademicYear::firstOrCreate(
        ['name' => '2097/2098'],
        ['active' => true]
    );
    AcademicYear::where('id', '!=', $this->year->id)->update(['active' => false]);
    Cache::forget('academic_year.active');

    $this->gradeModel = Grade::firstOrCreate(['grade' => 5], ['name' => 'الثالث الابتدائي']);
    $this->subject = Subject::factory()->create(['name' => 'مادة اختبار فك الارتباط', 'language' => 'عربي']);

    $this->gradeSubject = GradeSubject::create([
        'grade_id' => $this->gradeModel->id,
        'subject_id' => $this->subject->id,
        'min_marks' => 50,
        'max_marks' => 100,
        'added_to_total' => true,
        'added_to_report' => true,
        'semester' => 'الأول',
        'language' => 'عربي',
        'components' => [
            ['id' => 'coursework', 'name' => 'أعمال السنة', 'marks' => 40, 'is_final_exam' => false],
            ['id' => 'final', 'name' => 'الامتحان النهائي', 'marks' => 60, 'is_final_exam' => true],
        ],
    ]);

    $this->classroom = Classroom::factory()->create([
        'grade' => 5,
        'language' => 'عربي',
        'level' => 'ابتدائي',
        'academic_year' => $this->year->name,
        'class_number' => 91,
    ]);

    $this->student = Student::factory()->create([
        'grade' => 5,
        'language' => 'عربي',
        'level' => 'ابتدائي',
        'classroom_id' => $this->classroom->id,
        'status' => 'نشط',
        'withdrawn' => false,
    ]);

    $this->user = User::factory()->create(['email' => 'marks_decouple_'.uniqid().'@example.com']);
    foreach (['view marks', 'create marks', 'update marks'] as $perm) {
        Permission::firstOrCreate(['name' => $perm, 'guard_name' => 'web']);
    }
    $this->user->givePermissionTo(['view marks', 'create marks', 'update marks']);
    Sanctum::actingAs($this->user);
});

it('lists grade subject components and records and updates marks without any exams', function () {
    $response = $this->getJson("/api/marks/student/{$this->student->id}/exams")
        ->assertSuccessful();

    $items = collect($response->json('exams'))->where('grade_subject_id', $this->gradeSubject->id)->values();
    expect($items)->toHaveCount(2);
    expect($items->pluck('component_id')->all())->toBe(['coursework', 'final']);

    // Create mark without exam_id
    $createRes = $this->postJson('/api/marks', [
        'student_id' => $this->student->id,
        'grade_subject_id' => $this->gradeSubject->id,
        'component_id' => 'final',
        'semester' => 'الأول',
        'marks' => 52.5,
        'academic_year' => $this->year->name,
        'round' => 'first',
    ])->assertSuccessful();

    $markId = $createRes->json('data.id') ?? $createRes->json('id');
    expect($markId)->not->toBeNull();

    $this->assertDatabaseHas('marks', [
        'id' => $markId,
        'student_id' => $this->student->id,
        'grade_subject_id' => $this->gradeSubject->id,
        'exam_id' => null,
        'component_id' => 'final',
        'semester' => 'الأول',
        'marks' => 52.5,
    ]);

    // Update mark without exam_id
    $this->putJson("/api/marks/{$markId}", [
        'marks' => 55,
    ])->assertSuccessful();

    $this->assertDatabaseHas('marks', [
        'id' => $markId,
        'marks' => 55.0,
    ]);

    // Reject mark exceeding component max
    $this->postJson('/api/marks', [
        'student_id' => $this->student->id,
        'grade_subject_id' => $this->gradeSubject->id,
        'component_id' => 'coursework',
        'semester' => 'الأول',
        'marks' => 45,
        'academic_year' => $this->year->name,
        'round' => 'first',
    ])->assertUnprocessable();
});

it('powers all marks reports, certificates, and promotion eligibility without exams', function () {
    Marks::create([
        'student_id' => $this->student->id,
        'grade_subject_id' => $this->gradeSubject->id,
        'exam_id' => null,
        'component_id' => 'coursework',
        'semester' => 'الأول',
        'marks' => 35,
        'academic_year' => $this->year->name,
        'round' => 'first',
    ]);
    Marks::create([
        'student_id' => $this->student->id,
        'grade_subject_id' => $this->gradeSubject->id,
        'exam_id' => null,
        'component_id' => 'final',
        'semester' => 'الأول',
        'marks' => 55,
        'academic_year' => $this->year->name,
        'round' => 'first',
    ]);

    /** @var MarksReportService $reportService */
    $reportService = app(MarksReportService::class);

    $classReport = $reportService->getClassReportData($this->year->name, 5, 'عربي', 'الأول', $this->classroom->id);
    expect($classReport['students'])->toHaveCount(1);

    $finalReport = $reportService->getFinalExamReportData($this->year->name, 5, 'عربي', 'الأول', $this->classroom->id);
    expect($finalReport['students'])->toHaveCount(1);

    $yearWorkReport = $reportService->getYearWorkReportData($this->year->name, 5, 'عربي', 'الأول', $this->classroom->id);
    expect($yearWorkReport['students'])->toHaveCount(1);

    $statsReport = $reportService->getClassroomStatisticsData($this->year->name, 5, 'عربي', 'الأول');
    expect($statsReport['classrooms'])->toHaveCount(1);

    $topStudents = $reportService->getTopStudentsData($this->year->name, 'عربي', 'الأول', 'ابتدائي', 5);
    expect($topStudents['grades'])->not->toBeEmpty();

    /** @var CertificateService $certService */
    $certService = app(CertificateService::class);
    $certData = $certService->getStudentCertificateData($this->student, $this->year->name, 'الأول');
    $certSubject = collect($certData['subjects'])->firstWhere('name', $this->subject->name);
    expect($certSubject['marks'])->toBe(90.0);

    /** @var PromotionEligibilityService $eligibility */
    $eligibility = app(PromotionEligibilityService::class);
    $eval = $eligibility->evaluateStudent($this->student, $this->year);
    $evalSubject = collect($eval['details'])->firstWhere('grade_subject_id', $this->gradeSubject->id);
    expect($evalSubject['total_marks'])->toBe(90.0)
        ->and($evalSubject['passed'])->toBeTrue();

    $missing = $eligibility->getStudentsWithMissingMarks(5, 'عربي', $this->year->name);
    expect($missing->pluck('id')->all())->not->toContain($this->student->id);
});
