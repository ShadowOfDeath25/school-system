<?php

use App\Models\AcademicYear;
use App\Models\Classroom;
use App\Models\Grade;
use App\Models\GradeSubject;
use App\Models\Marks;
use App\Models\Student;
use App\Models\Subject;
use App\Models\SubjectType;
use App\Services\MarksReportService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;

uses(DatabaseTransactions::class);

beforeEach(function () {
    SubjectType::firstOrCreate(['name' => 'academic']);
    $this->service = app(MarksReportService::class);
    $this->year = AcademicYear::firstOrCreate(['name' => '2096/2097'], ['active' => true]);
    AcademicYear::where('id', '!=', $this->year->id)->update(['active' => false]);
    Cache::forget('academic_year.active');

    $this->gradeModel = Grade::firstOrCreate(['grade' => 5], ['name' => 'الصف الخامس']);
    $this->classroom = Classroom::factory()->create([
        'grade' => 5,
        'language' => 'عربي',
        'level' => 'ابتدائي',
        'academic_year' => $this->year->name,
        'class_number' => 94,
    ]);

    $this->subject = Subject::factory()->create(['name' => 'مادة_تقرير_بوابة', 'language' => 'عربي']);
    $this->gs = GradeSubject::create([
        'grade_id' => $this->gradeModel->id,
        'subject_id' => $this->subject->id,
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
});

it('preserves mark value and color while marking passed=false and failed-final label in class report', function () {
    $failedFinalStudent = Student::factory()->create([
        'name_in_arabic' => 'طالب راسب نهائي',
        'grade' => 5,
        'language' => 'عربي',
        'level' => 'ابتدائي',
        'classroom_id' => $this->classroom->id,
        'status' => 'نشط',
        'withdrawn' => false,
    ]);

    $passingStudent = Student::factory()->create([
        'name_in_arabic' => 'طالب ناجح كامل',
        'grade' => 5,
        'language' => 'عربي',
        'level' => 'ابتدائي',
        'classroom_id' => $this->classroom->id,
        'status' => 'نشط',
        'withdrawn' => false,
    ]);

    // Total = 38 + 20 = 58 >= 50, final = 20 < 30
    Marks::create(['student_id' => $failedFinalStudent->id, 'grade_subject_id' => $this->gs->id, 'component_id' => 'coursework', 'semester' => 'الأول', 'marks' => 38, 'academic_year' => $this->year->name, 'round' => 'first']);
    Marks::create(['student_id' => $failedFinalStudent->id, 'grade_subject_id' => $this->gs->id, 'component_id' => 'final', 'semester' => 'الأول', 'marks' => 20, 'academic_year' => $this->year->name, 'round' => 'first']);

    // Total = 38 + 35 = 73 >= 50, final = 35 >= 30
    Marks::create(['student_id' => $passingStudent->id, 'grade_subject_id' => $this->gs->id, 'component_id' => 'coursework', 'semester' => 'الأول', 'marks' => 38, 'academic_year' => $this->year->name, 'round' => 'first']);
    Marks::create(['student_id' => $passingStudent->id, 'grade_subject_id' => $this->gs->id, 'component_id' => 'final', 'semester' => 'الأول', 'marks' => 35, 'academic_year' => $this->year->name, 'round' => 'first']);

    $report = $this->service->getClassReportData($this->year->name, 5, 'عربي', 'الأول', $this->classroom->id);
    $rows = collect($report['students'])->keyBy('id');

    $failCell = collect($rows->get($failedFinalStudent->id)['marks'])->first();
    $passCell = collect($rows->get($passingStudent->id)['marks'])->first();

    expect($failCell['value'])->toBe(58.0)
        ->and($failCell['display'])->toBe(58.0)
        ->and($failCell['color'])->toBe('#f39c12')
        ->and($failCell['passed'])->toBeFalse()
        ->and($failCell['grade_label'])->toBe('راسب في الامتحان النهائي')
        ->and($passCell['value'])->toBe(73.0)
        ->and($passCell['passed'])->toBeTrue()
        ->and($passCell['grade_label'])->toBe('جيد جداً');
});

it('excludes final-gate failures from classroom statistics succeeded count without distorting aggregate reports', function () {
    $failedFinalStudent = Student::factory()->create([
        'name_in_arabic' => 'طالب احصائيات راسب نهائي',
        'grade' => 5, 'language' => 'عربي', 'level' => 'ابتدائي',
        'classroom_id' => $this->classroom->id, 'status' => 'نشط', 'withdrawn' => false,
    ]);
    $passingStudent = Student::factory()->create([
        'name_in_arabic' => 'طالب احصائيات ناجح',
        'grade' => 5, 'language' => 'عربي', 'level' => 'ابتدائي',
        'classroom_id' => $this->classroom->id, 'status' => 'نشط', 'withdrawn' => false,
    ]);

    Marks::create(['student_id' => $failedFinalStudent->id, 'grade_subject_id' => $this->gs->id, 'component_id' => 'coursework', 'semester' => 'الأول', 'marks' => 38, 'academic_year' => $this->year->name, 'round' => 'first']);
    Marks::create(['student_id' => $failedFinalStudent->id, 'grade_subject_id' => $this->gs->id, 'component_id' => 'final', 'semester' => 'الأول', 'marks' => 20, 'academic_year' => $this->year->name, 'round' => 'first']);

    Marks::create(['student_id' => $passingStudent->id, 'grade_subject_id' => $this->gs->id, 'component_id' => 'coursework', 'semester' => 'الأول', 'marks' => 38, 'academic_year' => $this->year->name, 'round' => 'first']);
    Marks::create(['student_id' => $passingStudent->id, 'grade_subject_id' => $this->gs->id, 'component_id' => 'final', 'semester' => 'الأول', 'marks' => 35, 'academic_year' => $this->year->name, 'round' => 'first']);

    $stats = $this->service->getClassroomStatisticsData($this->year->name, 5, 'عربي', 'الأول');
    $classroomStat = collect($stats['classrooms'])->first()['subject_stats']->firstWhere('subject_id', $this->gs->id);

    expect($classroomStat['attempted'])->toBe(2)
        ->and($classroomStat['succeeded'])->toBe(1)
        ->and($classroomStat['percentage'])->toBe(50.0);

    // Numeric-only reports remain unchanged
    $top = $this->service->getTopStudentsData($this->year->name, 'عربي', 'الأول', 'ابتدائي', 5);
    $topStudents = collect(collect($top['grades'])->first()['students']);
    $passTop = $topStudents->firstWhere('name', $passingStudent->full_name);
    $failTop = $topStudents->firstWhere('name', $failedFinalStudent->full_name);

    expect($passTop['total_score'])->toBe(73.0)
        ->and($failTop['total_score'])->toBe(58.0)
        ->and($passTop['rank'])->toBeLessThan($failTop['rank']);

    $finalReport = $this->service->getFinalExamReportData($this->year->name, 5, 'عربي', 'الأول', $this->classroom->id);
    $yearWorkReport = $this->service->getYearWorkReportData($this->year->name, 5, 'عربي', 'الأول', $this->classroom->id);
    expect($finalReport['students'])->toHaveCount(2)
        ->and($yearWorkReport['students'])->toHaveCount(2);
});
