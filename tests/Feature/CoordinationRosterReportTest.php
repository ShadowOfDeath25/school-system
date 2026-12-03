<?php

declare(strict_types=1);

use App\Exports\CoordinationRosterExport;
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

uses(DatabaseTransactions::class);

beforeEach(function () {
    $this->academicYear = AcademicYear::firstOrCreate(
        ['name' => '2026-2027'],
        ['active' => true]
    );

    $this->kgClassroom = Classroom::factory()->create([
        'name' => '1/1-KG',
        'academic_year' => $this->academicYear->name,
        'level' => 'رياض أطفال',
        'grade' => 1,
        'language' => 'عربي',
        'class_number' => 1,
        'max_capacity' => 70,
    ]);

    $this->primaryClassroom = Classroom::factory()->create([
        'name' => '1/1 ابتدائي',
        'academic_year' => $this->academicYear->name,
        'level' => 'ابتدائي',
        'grade' => 3,
        'language' => 'عربي',
        'class_number' => 1,
        'max_capacity' => 40,
    ]);

    $permission = Permission::firstOrCreate(['name' => 'view student-reports', 'guard_name' => 'web']);
    $this->user = User::factory()->create();
    $this->user->givePermissionTo($permission);
});

test('coordination roster generates landscape PDF grouped by grade with split birth date, Oct 1 age, address and parent phones', function () {
    Pdf::fake();

    $father = Guardian::factory()->create([
        'name' => 'رائد حمدي',
        'gender' => 'male',
        'phone_number' => '01117693703',
    ]);
    $mother = Guardian::factory()->create([
        'name' => 'سمر علي',
        'gender' => 'female',
        'phone_number' => '01122275185',
    ]);

    $kgStudent = Student::factory()->create([
        'name_in_arabic' => 'أنس رائد',
        'nid' => '32109011234567',
        'birth_date' => '2021-09-01',
        'birth_address' => 'الخصوص - الأمير',
        'nationality' => 'مصري',
        'religion' => 'مسلم',
        'gender' => 'male',
        'status' => 'مستجد',
        'classroom_id' => $this->kgClassroom->id,
        'guardian_id' => $father->id,
        'level' => 'رياض أطفال',
        'grade' => 1,
        'language' => 'عربي',
        'withdrawn' => false,
        'transferred_out' => false,
    ]);
    $kgStudent->parents()->sync([$father->id, $mother->id]);

    Student::factory()->create([
        'name_in_arabic' => 'طالب ابتدائي',
        'classroom_id' => $this->primaryClassroom->id,
        'level' => 'ابتدائي',
        'grade' => 3,
        'language' => 'عربي',
        'withdrawn' => false,
        'transferred_out' => false,
        'status' => 'مقيد',
    ]);

    // Withdrawn student must be excluded
    Student::factory()->create([
        'name_in_arabic' => 'طالب منسحب',
        'classroom_id' => $this->kgClassroom->id,
        'level' => 'رياض أطفال',
        'grade' => 1,
        'language' => 'عربي',
        'withdrawn' => true,
        'transferred_out' => false,
        'status' => 'مستجد',
    ]);

    $this->actingAs($this->user)
        ->getJson(route('reports.students.coordination-roster', [
            'academic_year' => $this->academicYear->name,
        ]))
        ->assertSuccessful()
        ->assertJsonStructure(['uuid', 'preview_url']);

    Pdf::assertSaved(function (PdfBuilder $pdf) {
        return $pdf->viewName === 'reports.coordination_roster'
            && $pdf->orientation === Orientation::Landscape->value
            && str_contains($pdf->html, 'كشف تنسيق التلاميذ')
            && str_contains($pdf->html, 'الفرقة الأولى رياض أطفال')
            && str_contains($pdf->html, 'الفرقة الأولى ابتدائي')
            && str_contains($pdf->html, 'الخصوص - الأمير')
            && str_contains($pdf->html, '32109011234567')
            && str_contains($pdf->html, '01117693703 / 01122275185')
            && str_contains($pdf->html, '2021')
            && ! str_contains($pdf->html, 'طالب منسحب');
    });
});

test('coordination roster exports excel with Arabic dated filename and matching columns', function () {
    Excel::fake();
    Carbon::setTestNow(Carbon::create(2026, 12, 1, 10, 0, 0, 'Africa/Cairo'));

    try {
        Student::factory()->create([
            'name_in_arabic' => 'إبراهيم يوسف',
            'birth_date' => '2023-07-05',
            'birth_address' => 'الخصوص - الأمير',
            'classroom_id' => $this->kgClassroom->id,
            'level' => 'رياض أطفال',
            'grade' => 1,
            'language' => 'عربي',
            'withdrawn' => false,
            'transferred_out' => false,
            'status' => 'مستجد',
        ]);

        $this->actingAs($this->user)
            ->get(route('reports.students.coordination-roster', [
                'academic_year' => $this->academicYear->name,
                'level' => 'رياض أطفال',
                'grade' => 1,
                'export' => 'excel',
            ]))
            ->assertSuccessful();

        Excel::assertDownloaded('كشف تنسيق التلاميذ - 01-12-2026.xlsx', function (CoordinationRosterExport $export) {
            $rendered = $export->view()->render();

            return str_contains($rendered, 'اسم التلميذ طبقا لشهادة الميلاد')
                && str_contains($rendered, 'السن في اول اكتوبر')
                && str_contains($rendered, 'الفرقة الأولى رياض أطفال')
                && str_contains($rendered, 'الخصوص - الأمير');
        });
    } finally {
        Carbon::setTestNow();
    }
});

test('unauthorized user cannot view coordination roster', function () {
    $unauthorizedUser = User::factory()->create();

    $this->actingAs($unauthorizedUser)
        ->getJson(route('reports.students.coordination-roster', [
            'academic_year' => $this->academicYear->name,
        ]))
        ->assertForbidden();
});
