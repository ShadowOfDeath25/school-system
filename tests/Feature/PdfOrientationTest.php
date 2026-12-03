<?php

use App\Enums\PaymentType;
use App\Models\AcademicYear;
use App\Models\Classroom;
use App\Models\Guardian;
use App\Models\Payment;
use App\Models\PaymentValue;
use App\Models\Student;
use App\Models\User;
use App\Services\BankAccountReportService;
use App\Services\MarksReportService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Spatie\LaravelPdf\Enums\Orientation;
use Spatie\LaravelPdf\Facades\Pdf;
use Spatie\LaravelPdf\PdfBuilder;
use Spatie\Permission\Models\Permission;

use function Pest\Laravel\mock;

uses(DatabaseTransactions::class);

beforeEach(function () {
    Pdf::fake();

    $this->academicYear = AcademicYear::firstOrCreate(
        ['name' => '2026-2027'],
        ['active' => true]
    );

    $this->user = User::factory()->create();
    foreach (['view student-reports', 'view financial-reports', 'view bank-accounts'] as $permName) {
        $perm = Permission::firstOrCreate(['name' => $permName, 'guard_name' => 'web']);
        $this->user->givePermissionTo($perm);
    }

    $this->actingAs($this->user);
});

test('chunkReportSubjects partitions subjects without splitting a single subject', function () {
    $subjects = [
        ['name' => 'عربي', 'components' => [1, 2, 3, 4]],
        ['name' => 'رياضيات', 'components' => [1, 2, 3, 4]],
        ['name' => 'علوم', 'components' => [1, 2, 3]],
        ['name' => 'دراسات', 'components' => [1, 2]],
    ];

    $chunks = chunkReportSubjects($subjects, fn (array $s) => count($s['components']), 10);

    expect($chunks)->toHaveCount(2)
        ->and($chunks[0]['offset'])->toBe(0)
        ->and($chunks[0]['length'])->toBe(8)
        ->and(array_column($chunks[0]['subjects'], 'name'))->toBe(['عربي', 'رياضيات'])
        ->and($chunks[1]['offset'])->toBe(8)
        ->and($chunks[1]['length'])->toBe(5)
        ->and(array_column($chunks[1]['subjects'], 'name'))->toBe(['علوم', 'دراسات']);

    $empty = chunkReportSubjects([], fn () => 1, 10);
    expect($empty)->toHaveCount(1)
        ->and($empty[0]['subjects'])->toBe([])
        ->and($empty[0]['length'])->toBe(0);
});

test('formatPdfDateRtl normalizes dates to Y/m/d for RTL reading order', function () {
    expect(formatPdfDateRtl('2024-09-01'))->toBe('2024/09/01')
        ->and(formatPdfDateRtl('01/09/2024'))->toBe('2024/09/01')
        ->and(formatPdfDateRtl('12/05/2018'))->toBe('2018/05/12')
        ->and(formatPdfDateRtl('2018/05/12'))->toBe('2018/05/12')
        ->and(formatPdfDateRtl(\Carbon\Carbon::create(2026, 10, 15)))->toBe('2026/10/15')
        ->and(formatPdfDateRtl(null))->toBe('—')
        ->and(formatPdfDateRtl(''))->toBe('—');
});

test('student report PDF endpoints use portrait orientation except behavior register', function (string $routeName, array $params, string $expectedView) {
    $classroom = Classroom::factory()->create([
        'academic_year' => $this->academicYear->name,
        'level' => 'ابتدائي',
        'grade' => 3,
        'language' => 'عربي',
    ]);

    $guardian = Guardian::factory()->create();
    Student::factory()->create([
        'classroom_id' => $classroom->id,
        'guardian_id' => $guardian->id,
        'level' => 'ابتدائي',
        'grade' => 3,
        'language' => 'عربي',
        'withdrawn' => false,
        'transferred_out' => false,
    ]);

    $query = array_merge([
        'academic_year' => $this->academicYear->name,
        'level' => 'ابتدائي',
        'grade' => 3,
    ], $params);

    $this->getJson(route($routeName, $query))->assertSuccessful();

    Pdf::assertSaved(function (PdfBuilder $pdf) use ($expectedView) {
        return $pdf->viewName === $expectedView
            && $pdf->orientation === Orientation::Portrait->value;
    });
})->with([
    'arrears ungrouped' => ['reports.students.payments.arrears', ['type' => PaymentType::TUITION->value], 'reports.arrears'],
    'arrears grouped' => ['reports.students.payments.arrears', ['type' => PaymentType::TUITION->value, 'grouped' => 1], 'reports.arrears_grouped'],
    'demographics' => ['reports.students.demographics', [], 'reports.demographics'],
    'student stats' => ['reports.students.stats', [], 'reports.student_stats'],
    'roster' => ['reports.students.roster', ['export' => 'pdf'], 'reports.roster'],
    'classroom roster' => ['reports.students.classroom-roster', [], 'reports.classroom_roster'],
    'exam candidates' => ['reports.students.exam-candidates', [], 'reports.exam_candidates'],
    'exam hall summary' => ['reports.students.exam-candidates.summary', [], 'reports.exam_hall_summary'],
]);

test('classroom roster view no longer forces CSS landscape size', function () {
    $classroom = Classroom::factory()->create([
        'academic_year' => $this->academicYear->name,
        'level' => 'ابتدائي',
        'grade' => 3,
        'language' => 'عربي',
    ]);

    $this->getJson(route('reports.students.classroom-roster', [
        'academic_year' => $this->academicYear->name,
        'level' => 'ابتدائي',
        'grade' => 3,
    ]))->assertSuccessful();

    Pdf::assertSaved(function (PdfBuilder $pdf) {
        return $pdf->viewName === 'reports.classroom_roster'
            && $pdf->orientation === Orientation::Portrait->value
            && ! str_contains($pdf->html, 'size: landscape');
    });
});

test('arrears and daily payments default to 18 rows per page while letters keeps 12', function () {
    $classroom = Classroom::factory()->create([
        'academic_year' => $this->academicYear->name,
        'level' => 'ابتدائي',
        'grade' => 3,
        'language' => 'عربي',
    ]);
    $guardian = Guardian::factory()->create();

    $paymentValue = PaymentValue::firstOrCreate([
        'academic_year' => $this->academicYear->name,
        'level' => 'ابتدائي',
        'type' => PaymentType::TUITION->value,
        'language' => 'عربي',
    ], [
        'value' => 4000,
    ]);

    $students = Student::factory()->count(20)->create([
        'classroom_id' => $classroom->id,
        'guardian_id' => $guardian->id,
        'tuition_id' => $paymentValue->id,
        'level' => 'ابتدائي',
        'grade' => 3,
        'language' => 'عربي',
        'withdrawn' => false,
        'transferred_out' => false,
    ]);

    foreach ($students as $student) {
        Payment::create([
            'student_id' => $student->id,
            'value' => 500,
            'date' => '2026-10-01',
            'academic_year' => $this->academicYear->name,
            'type' => PaymentType::TUITION->value,
            'level' => 'ابتدائي',
            'recipient_id' => $this->user->id,
        ]);
    }

    $this->getJson(route('reports.students.payments.arrears', [
        'academic_year' => $this->academicYear->name,
        'level' => 'ابتدائي',
        'grade' => 3,
        'classroom' => $classroom->id,
        'min' => 0,
        'type' => PaymentType::TUITION->value,
    ]))->assertSuccessful();

    Pdf::assertSaved(function (PdfBuilder $pdf) {
        if ($pdf->viewName !== 'reports.arrears') {
            return false;
        }

        $chunks = $pdf->viewData['classrooms'][0]['students'] ?? collect();

        return $pdf->orientation === Orientation::Portrait->value
            && $chunks->count() === 2
            && $chunks[0]->count() === 18
            && $chunks[1]->count() === 2;
    });

    $this->getJson('/api/reports/students/payments/daily?'.http_build_query([
        'date' => '2026-10-01',
        'type' => PaymentType::TUITION->value,
        'academic_year' => $this->academicYear->name,
    ]))->assertSuccessful();

    Pdf::assertSaved(function (PdfBuilder $pdf) {
        if ($pdf->viewName !== 'reports.daily_payments') {
            return false;
        }

        $recipientChunks = $pdf->viewData['payments']->first();

        return $pdf->orientation === Orientation::Portrait->value
            && $recipientChunks->count() === 2
            && $recipientChunks[0]->count() === 18
            && $recipientChunks[1]->count() === 2;
    });

    $this->postJson(route('reports.students.payments.letters'), [
        'academic_year' => $this->academicYear->name,
        'level' => 'ابتدائي',
        'grade' => 3,
        'classroom' => $classroom->id,
        'min' => 0,
        'type' => PaymentType::TUITION->value,
        'letter' => 'يرجى سرعة السداد',
    ])->assertSuccessful();

    Pdf::assertSaved(function (PdfBuilder $pdf) {
        if ($pdf->viewName !== 'reports.letters') {
            return false;
        }

        $chunks = $pdf->viewData['studentsByClassrooms'][0]['students'] ?? collect();

        return $pdf->orientation === Orientation::Portrait->value
            && $chunks->count() === 2
            && $chunks[0]->count() === 12
            && $chunks[1]->count() === 8;
    });
});

test('financial net income and bank accounts reports use portrait orientation', function () {
    $this->getJson(route('reports.financial.summary.print', [
        'start_date' => '2026-09-01',
        'end_date' => '2026-09-30',
    ]))->assertSuccessful();

    Pdf::assertSaved(function (PdfBuilder $pdf) {
        return $pdf->viewName === 'reports.net_income'
            && $pdf->orientation === Orientation::Portrait->value;
    });

    $bankService = mock(BankAccountReportService::class);
    $bankService->shouldReceive('getReportData')->once()->andReturn([
        'academic_year' => $this->academicYear->name,
        'transactions' => [],
        'totals' => ['deposits' => 0, 'withdrawals' => 0, 'net' => 0, 'treasury_net' => 0],
    ]);

    $this->getJson(route('reports.financial.bank-accounts', [
        'academic_year' => $this->academicYear->name,
        'export' => 'pdf',
    ]))->assertSuccessful();

    Pdf::assertSaved(function (PdfBuilder $pdf) {
        return $pdf->viewName === 'reports.bank_accounts'
            && $pdf->orientation === Orientation::Portrait->value;
    });
});

test('all marks reports use portrait orientation and split wide subject sets cleanly', function () {
    $subjects = [];
    $marks = [];
    for ($i = 1; $i <= 6; $i++) {
        $subjects[] = [
            'id' => $i,
            'name' => "مادة $i",
            'max' => 100,
            'components' => [
                ['id' => $i * 10 + 1, 'name' => 'تحريري', 'marks' => 70],
                ['id' => $i * 10 + 2, 'name' => 'أعمال', 'marks' => 30],
            ],
        ];
        $marks[] = ['value' => 60, 'display' => 60, 'color' => '#3498db', 'color_name' => 'أزرق'];
        $marks[] = ['value' => 25, 'display' => 25, 'color' => '#3498db', 'color_name' => 'أزرق'];
    }

    $marksPayload = [
        'academic_year' => $this->academicYear->name,
        'grade_name' => 'الصف الثالث الابتدائي',
        'grade' => 3,
        'language' => 'عربي',
        'semester' => 'الأول',
        'subjects' => $subjects,
        'students' => [[
            'id' => 1,
            'name' => 'طالب تجريبي',
            'seat_number' => 101,
            'classroom_name' => '1/1',
            'marks' => $marks,
        ]],
        'totals' => ['students_count' => 1, 'subjects_count' => 6, 'columns_count' => 15],
    ];

    $statsPayload = [
        'academic_year' => $this->academicYear->name,
        'grade_name' => 'الصف الثالث الابتدائي',
        'grade' => 3,
        'language' => 'عربي',
        'semester' => 'الأول',
        'subjects' => $subjects,
        'classrooms' => [[
            'name' => '1/1',
            'total_students' => 30,
            'subject_stats' => array_map(fn ($s) => [
                'subject_id' => $s['id'],
                'attempted' => 30,
                'succeeded' => 28,
                'percentage' => 93.3,
            ], $subjects),
        ]],
        'totals_row' => [
            'name' => 'الجملة',
            'total_students' => 30,
            'subject_stats' => array_map(fn ($s) => [
                'subject_id' => $s['id'],
                'attempted' => 30,
                'succeeded' => 28,
                'percentage' => 93.3,
            ], $subjects),
        ],
    ];

    $marksService = mock(MarksReportService::class);
    $marksService->shouldReceive('getClassReportData')->twice()->andReturn($marksPayload);
    $marksService->shouldReceive('getFinalExamReportData')->once()->andReturn($marksPayload);
    $marksService->shouldReceive('getYearWorkReportData')->once()->andReturn($marksPayload);
    $marksService->shouldReceive('getClassroomStatisticsData')->once()->andReturn($statsPayload);
    $marksService->shouldReceive('getTopStudentsData')->once()->andReturn([
        'academic_year' => $this->academicYear->name,
        'level' => 'ابتدائي',
        'language' => 'عربي',
        'semester' => 'الأول',
        'grades' => [],
    ]);

    $this->getJson(route('reports.students.marks.class', [
        'academic_year' => $this->academicYear->name,
        'grade' => 3,
        'language' => 'عربي',
        'semester' => 'الأول',
        'detailed' => 1,
        'export' => 'pdf',
    ]))->assertSuccessful();

    Pdf::assertSaved(function (PdfBuilder $pdf) {
        return $pdf->viewName === 'reports.student_marks'
            && $pdf->orientation === Orientation::Portrait->value
            && str_contains($pdf->html, 'مجموعة المواد (1 / 2)')
            && str_contains($pdf->html, 'مجموعة المواد (2 / 2)');
    });

    $this->getJson(route('reports.students.marks.class', [
        'academic_year' => $this->academicYear->name,
        'grade' => 3,
        'language' => 'عربي',
        'semester' => 'الأول',
        'detailed' => 1,
        'color_mode' => 'color_names',
        'export' => 'pdf',
    ]))->assertSuccessful();

    Pdf::assertSaved(function (PdfBuilder $pdf) {
        return $pdf->viewName === 'reports.student_marks'
            && $pdf->orientation === Orientation::Portrait->value
            && str_contains($pdf->html, 'مجموعة المواد (3 / 3)');
    });

    $this->getJson(route('reports.students.marks.final-exam', [
        'academic_year' => $this->academicYear->name,
        'grade' => 3,
        'language' => 'عربي',
        'semester' => 'الأول',
        'export' => 'pdf',
    ]))->assertSuccessful();

    Pdf::assertSaved(fn (PdfBuilder $pdf) => $pdf->viewName === 'reports.final_exam_marks' && $pdf->orientation === Orientation::Portrait->value);

    $this->getJson(route('reports.students.marks.year-work', [
        'academic_year' => $this->academicYear->name,
        'grade' => 3,
        'language' => 'عربي',
        'semester' => 'الأول',
        'export' => 'pdf',
    ]))->assertSuccessful();

    Pdf::assertSaved(fn (PdfBuilder $pdf) => $pdf->viewName === 'reports.year_work_marks' && $pdf->orientation === Orientation::Portrait->value);

    $this->getJson(route('reports.students.marks.classroom-statistics', [
        'academic_year' => $this->academicYear->name,
        'grade' => 3,
        'language' => 'عربي',
        'semester' => 'الأول',
        'export' => 'pdf',
    ]))->assertSuccessful();

    Pdf::assertSaved(function (PdfBuilder $pdf) {
        return $pdf->viewName === 'reports.classroom_statistics'
            && $pdf->orientation === Orientation::Portrait->value
            && str_contains($pdf->html, 'مجموعة المواد (1 / 2)')
            && str_contains($pdf->html, 'مجموعة المواد (2 / 2)');
    });

    $this->getJson(route('reports.students.marks.top-students', [
        'academic_year' => $this->academicYear->name,
        'level' => 'ابتدائي',
        'language' => 'عربي',
        'semester' => 'الأول',
        'export' => 'pdf',
    ]))->assertSuccessful();

    Pdf::assertSaved(fn (PdfBuilder $pdf) => $pdf->viewName === 'reports.top_students' && $pdf->orientation === Orientation::Portrait->value);
});

test('behavior register stays landscape and id cards preserve single CR80 and grid A4 portrait', function () {
    $classroom = Classroom::factory()->create([
        'academic_year' => $this->academicYear->name,
        'level' => 'ابتدائي',
        'grade' => 3,
        'language' => 'عربي',
    ]);
    $guardian = Guardian::factory()->create();
    $student = Student::factory()->create([
        'classroom_id' => $classroom->id,
        'guardian_id' => $guardian->id,
        'level' => 'ابتدائي',
        'grade' => 3,
        'language' => 'عربي',
        'withdrawn' => false,
        'transferred_out' => false,
    ]);

    $this->getJson(route('reports.students.behavior-register', [
        'academic_year' => $this->academicYear->name,
        'month' => 10,
        'level' => 'ابتدائي',
        'grade' => 3,
    ]))->assertSuccessful();

    Pdf::assertSaved(function (PdfBuilder $pdf) {
        return $pdf->viewName === 'reports.behavior_register'
            && $pdf->orientation === Orientation::Landscape->value;
    });

    $this->getJson(route('reports.students.coordination-roster', [
        'academic_year' => $this->academicYear->name,
        'level' => 'ابتدائي',
        'grade' => 3,
    ]))->assertSuccessful();

    Pdf::assertSaved(function (PdfBuilder $pdf) {
        return $pdf->viewName === 'reports.coordination_roster'
            && $pdf->orientation === Orientation::Landscape->value;
    });

    $this->getJson(route('reports.students.id-cards', [
        'student_id' => $student->id,
        'layout' => 'single',
    ]))->assertSuccessful();

    Pdf::assertSaved(function (PdfBuilder $pdf) {
        return $pdf->viewName === 'reports.id_cards'
            && $pdf->paperSize === ['width' => 85.6, 'height' => 54.0, 'unit' => 'mm'];
    });
});
