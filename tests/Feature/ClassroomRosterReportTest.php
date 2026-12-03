<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Exports\ClassroomRosterExport;
use App\Models\AcademicYear;
use App\Models\Classroom;
use App\Models\Guardian;
use App\Models\Student;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Maatwebsite\Excel\Facades\Excel;
use Spatie\LaravelPdf\Enums\Orientation;
use Spatie\LaravelPdf\Facades\Pdf;
use Spatie\LaravelPdf\PdfBuilder;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class ClassroomRosterReportTest extends TestCase
{
    use DatabaseTransactions;
    private User $user;
    private AcademicYear $academicYear;
    private Classroom $classroom1;
    private Classroom $classroom2;

    protected function setUp(): void
    {
        parent::setUp();

        $this->academicYear = AcademicYear::firstOrCreate(
            ['name' => '2026-2027'],
            ['active' => true]
        );

        $this->classroom1 = Classroom::factory()->create([
            'name' => '1/1 ابتدائي',
            'academic_year' => $this->academicYear->name,
            'level' => 'ابتدائي',
            'grade' => 3,
            'language' => 'عربي',
            'class_number' => 1,
            'max_capacity' => 30,
        ]);

        $this->classroom2 = Classroom::factory()->create([
            'name' => '1/2 ابتدائي',
            'academic_year' => $this->academicYear->name,
            'level' => 'ابتدائي',
            'grade' => 3,
            'language' => 'عربي',
            'class_number' => 2,
            'max_capacity' => 30,
        ]);

        $guardian = Guardian::factory()->create([
            'name' => 'أحمد محمود',
            'phone_number' => fake()->unique()->numerify('010########'),
            'gender' => 'male',
        ]);

        Student::factory()->create([
            'name_in_arabic' => 'محمد أحمد',
            'classroom_id' => $this->classroom1->id,
            'guardian_id' => $guardian->id,
            'level' => 'ابتدائي',
            'grade' => 3,
            'language' => 'عربي',
            'gender' => 'male',
            'religion' => 'مسلم',
            'status' => 'مستجد',
            'withdrawn' => false,
            'transferred_out' => false,
        ]);

        Student::factory()->create([
            'name_in_arabic' => 'سارة أحمد',
            'classroom_id' => $this->classroom2->id,
            'guardian_id' => $guardian->id,
            'level' => 'ابتدائي',
            'grade' => 3,
            'language' => 'عربي',
            'gender' => 'female',
            'religion' => 'مسلم',
            'status' => 'مقيد',
            'withdrawn' => false,
            'transferred_out' => false,
        ]);

        $permission = Permission::firstOrCreate(['name' => 'view student-reports', 'guard_name' => 'web']);
        $this->user = User::factory()->create();
        $this->user->givePermissionTo($permission);
    }

    public function test_can_generate_classroom_roster_pdf(): void
    {
        $response = $this->actingAs($this->user)->getJson(route('reports.students.classroom-roster', [
            'academic_year' => $this->academicYear->name,
            'level' => 'ابتدائي',
            'grade' => 3,
        ]));

        $response->assertStatus(200);
        $response->assertJsonStructure(['uuid', 'preview_url']);
    }

    public function test_can_export_classroom_roster_to_excel(): void
    {
        Excel::fake();
        Carbon::setTestNow(Carbon::create(2026, 12, 1, 10, 0, 0, 'Africa/Cairo'));

        try {
            $response = $this->actingAs($this->user)->get(route('reports.students.classroom-roster', [
                'academic_year' => $this->academicYear->name,
                'level' => 'ابتدائي',
                'grade' => 3,
                'export' => 'excel',
            ]));

            $response->assertStatus(200);
            Excel::assertDownloaded('قوائم الفصول (الأساسية) - 01-12-2026.xlsx');
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_can_filter_by_specific_classroom(): void
    {
        $response = $this->actingAs($this->user)->getJson(route('reports.students.classroom-roster', [
            'academic_year' => $this->academicYear->name,
            'level' => 'ابتدائي',
            'grade' => 3,
            'classroom' => $this->classroom1->id,
        ]));

        $response->assertStatus(200);
        $response->assertJsonStructure(['uuid', 'preview_url']);
    }

    public function test_unauthorized_user_cannot_view_classroom_roster(): void
    {
        $unauthorizedUser = User::factory()->create();

        $response = $this->actingAs($unauthorizedUser)->getJson(route('reports.students.classroom-roster', [
            'academic_year' => $this->academicYear->name,
        ]));

        $response->assertStatus(403);
    }

    public function test_can_generate_official_classroom_roster_variants_with_stats_and_parent_phones(): void
    {
        Pdf::fake();

        $this->classroom1->update(['leader' => 'أحمد حسن']);

        $student = Student::where('classroom_id', $this->classroom1->id)->firstOrFail();
        $father = Guardian::factory()->create(['gender' => 'male', 'phone_number' => '01117693703']);
        $mother = Guardian::factory()->create(['gender' => 'female', 'phone_number' => '01122275185']);
        $student->parents()->sync([$father->id, $mother->id]);
        $student->update(['guardian_id' => $father->id, 'reg_number' => '4240']);

        Student::factory()->create([
            'name_in_arabic' => 'دوناسيلا يوسف',
            'classroom_id' => $this->classroom1->id,
            'level' => 'ابتدائي',
            'grade' => 3,
            'language' => 'عربي',
            'gender' => 'female',
            'religion' => 'مسيحي',
            'status' => 'مستجد',
            'withdrawn' => false,
            'transferred_out' => false,
        ]);

        // 1. Official default
        $this->actingAs($this->user)->getJson(route('reports.students.classroom-roster', [
            'academic_year' => $this->academicYear->name,
            'level' => 'ابتدائي',
            'grade' => 3,
            'classroom' => $this->classroom1->id,
            'template' => 'official',
        ]))->assertSuccessful();

        Pdf::assertSaved(function (PdfBuilder $pdf) {
            return $pdf->viewName === 'reports.classroom_roster'
                && $pdf->orientation === Orientation::Portrait->value
                && str_contains($pdf->html, 'الطاقة الإستيعابية')
                && str_contains($pdf->html, 'حالة القيد')
                && str_contains($pdf->html, 'بنون مسلمون')
                && str_contains($pdf->html, 'بنات مسيحيات')
                && str_contains($pdf->html, '4240')
                && str_contains($pdf->html, 'أحمد حسن')
                && ! str_contains($pdf->html, 'تليفون ولي الامر');
        });

        // 2. Official with guardian phones
        $this->actingAs($this->user)->getJson(route('reports.students.classroom-roster', [
            'academic_year' => $this->academicYear->name,
            'level' => 'ابتدائي',
            'grade' => 3,
            'classroom' => $this->classroom1->id,
            'template' => 'official_phone',
        ]))->assertSuccessful();

        Pdf::assertSaved(function (PdfBuilder $pdf) {
            return $pdf->viewName === 'reports.classroom_roster'
                && str_contains($pdf->html, 'تليفون ولي الامر')
                && str_contains($pdf->html, '01117693703 / 01122275185');
        });

        // 3. Split boys & girls
        $this->actingAs($this->user)->getJson(route('reports.students.classroom-roster', [
            'academic_year' => $this->academicYear->name,
            'level' => 'ابتدائي',
            'grade' => 3,
            'classroom' => $this->classroom1->id,
            'template' => 'split_gender',
        ]))->assertSuccessful();

        Pdf::assertSaved(function (PdfBuilder $pdf) {
            return $pdf->viewName === 'reports.classroom_roster'
                && str_contains($pdf->html, 'بنين')
                && str_contains($pdf->html, 'بنات')
                && str_contains($pdf->html, 'رائد الفصل')
                && ! str_contains($pdf->html, 'الطاقة الإستيعابية');
        });

        // 4. Two-column compact (<= 25 students uses single-half-col)
        $this->actingAs($this->user)->getJson(route('reports.students.classroom-roster', [
            'academic_year' => $this->academicYear->name,
            'level' => 'ابتدائي',
            'grade' => 3,
            'classroom' => $this->classroom1->id,
            'template' => 'two_column',
        ]))->assertSuccessful();

        Pdf::assertSaved(function (PdfBuilder $pdf) {
            return $pdf->viewName === 'reports.classroom_roster'
                && str_contains($pdf->html, '<div class="single-half-col">');
        });

        // 5. Legacy simple template
        $this->actingAs($this->user)->getJson(route('reports.students.classroom-roster', [
            'academic_year' => $this->academicYear->name,
            'level' => 'ابتدائي',
            'grade' => 3,
            'classroom' => $this->classroom1->id,
            'template' => 'simple',
        ]))->assertSuccessful();

        Pdf::assertSaved(function (PdfBuilder $pdf) {
            return $pdf->viewName === 'reports.classroom_roster'
                && str_contains($pdf->html, 'اسم الطالب')
                && ! str_contains($pdf->html, '<table class="table-roster stats-table">');
        });
    }

    public function test_two_column_template_wraps_into_second_column_when_exceeding_25_students(): void
    {
        Pdf::fake();

        Student::factory()->count(27)->create([
            'classroom_id' => $this->classroom1->id,
            'level' => 'ابتدائي',
            'grade' => 3,
            'language' => 'عربي',
            'withdrawn' => false,
            'transferred_out' => false,
            'status' => 'مستجد',
        ]);

        $this->actingAs($this->user)->getJson(route('reports.students.classroom-roster', [
            'academic_year' => $this->academicYear->name,
            'level' => 'ابتدائي',
            'grade' => 3,
            'classroom' => $this->classroom1->id,
            'template' => 'two_column',
        ]))->assertSuccessful();

        Pdf::assertSaved(function (PdfBuilder $pdf) {
            return str_contains($pdf->html, '<div class="two-col-wrap">')
                && str_contains($pdf->html, '<td>28</td>');
        });
    }

    public function test_can_export_all_classroom_roster_templates_to_excel(): void
    {
        Excel::fake();
        Carbon::setTestNow(Carbon::create(2026, 12, 1, 10, 0, 0, 'Africa/Cairo'));

        $expectedFilenames = [
            'official' => 'قوائم الفصول (الأساسية) - 01-12-2026.xlsx',
            'official_phone' => 'قوائم الفصول (بتليفون ولي الأمر) - 01-12-2026.xlsx',
            'split_gender' => 'قوائم الفصول (بنين وبنات) - 01-12-2026.xlsx',
            'two_column' => 'قوائم الفصول (المختصرة) - 01-12-2026.xlsx',
            'simple' => 'قوائم الفصول (البسيطة) - 01-12-2026.xlsx',
        ];

        try {
            foreach ($expectedFilenames as $template => $expectedFilename) {
                $response = $this->actingAs($this->user)->get(route('reports.students.classroom-roster', [
                    'academic_year' => $this->academicYear->name,
                    'level' => 'ابتدائي',
                    'grade' => 3,
                    'template' => $template,
                    'export' => 'excel',
                ]));

                $response->assertSuccessful();
                Excel::assertDownloaded($expectedFilename, function (ClassroomRosterExport $export) use ($template) {
                    $rendered = $export->view()->render();

                    return ($export->viewData['template'] ?? null) === $template
                        && ($template === 'simple'
                            ? str_contains($rendered, 'اسم الطالب')
                            : str_contains($rendered, 'الطاقة الفعلية'));
                });
            }
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_rejects_invalid_classroom_roster_template(): void
    {
        $response = $this->actingAs($this->user)->getJson(route('reports.students.classroom-roster', [
            'academic_year' => $this->academicYear->name,
            'template' => 'non_existent_template',
        ]));

        $response->assertStatus(422);
    }
}
