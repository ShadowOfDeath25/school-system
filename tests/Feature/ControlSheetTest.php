<?php

use App\Models\AcademicYear;
use App\Models\Classroom;
use App\Models\Grade;
use App\Models\GradeSubject;
use App\Models\Marks;
use App\Models\SeatNumber;
use App\Models\SecretNumber;
use App\Models\Student;
use App\Models\StudentSeatAssignment;
use App\Models\StudentSecretAssignment;
use App\Models\Subject;
use App\Models\SubjectType;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Laravel\Sanctum\Sanctum;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Protection;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use Spatie\Permission\Models\Permission;

uses(DatabaseTransactions::class);

beforeEach(function () {
    SubjectType::firstOrCreate(['name' => 'academic']);

    $this->year = AcademicYear::firstOrCreate(
        ['name' => '2098/2099'],
        ['active' => true]
    );
    AcademicYear::where('id', '!=', $this->year->id)->update(['active' => false]);
    Cache::forget('academic_year.active');

    $this->gradeModel = Grade::firstOrCreate(['grade' => 6], ['name' => 'الرابع الابتدائي']);

    $this->arabic = Subject::factory()->create(['name' => 'لغة عربية_شيت', 'language' => 'عربي']);
    $this->religion = Subject::factory()->create(['name' => 'التربية الدينية_شيت', 'language' => 'عربي']);

    $this->gsArabic = GradeSubject::create([
        'grade_id' => $this->gradeModel->id,
        'subject_id' => $this->arabic->id,
        'min_marks' => 100,
        'max_marks' => 200,
        'added_to_total' => true,
        'added_to_report' => true,
        'semester' => 'طوال العام',
        'language' => 'عربي',
        'components' => [
            ['id' => 'file_first_semester', 'name' => 'ملف - الأول', 'marks' => 40, 'is_final_exam' => false, 'is_monthly_exam' => false],
            ['id' => 'final_first_semester', 'name' => 'امتحان - الأول', 'marks' => 60, 'is_final_exam' => true, 'is_monthly_exam' => false],
            ['id' => 'file_second_semester', 'name' => 'ملف - الثاني', 'marks' => 40, 'is_final_exam' => false, 'is_monthly_exam' => false],
            ['id' => 'final_second_semester', 'name' => 'امتحان - الثاني', 'marks' => 60, 'is_final_exam' => true, 'is_monthly_exam' => false],
        ],
    ]);

    $this->gsReligion = GradeSubject::create([
        'grade_id' => $this->gradeModel->id,
        'subject_id' => $this->religion->id,
        'min_marks' => 20,
        'max_marks' => 40,
        'added_to_total' => false,
        'added_to_report' => true,
        'semester' => 'الأول',
        'language' => 'عربي',
        'components' => [
            ['id' => 'october_exam', 'name' => 'شهري اكتوبر', 'marks' => 10, 'is_final_exam' => false, 'is_monthly_exam' => true],
            ['id' => 'final', 'name' => 'امتحان', 'marks' => 30, 'is_final_exam' => true, 'is_monthly_exam' => false],
        ],
    ]);

    $this->classroom = Classroom::factory()->create([
        'grade' => 6,
        'language' => 'عربي',
        'level' => 'ابتدائي',
        'academic_year' => $this->year->name,
        'class_number' => 92,
    ]);

    $this->student1 = Student::factory()->create([
        'name_in_arabic' => 'أحمد طالب أول',
        'grade' => 6,
        'language' => 'عربي',
        'level' => 'ابتدائي',
        'classroom_id' => $this->classroom->id,
        'reg_number' => 'REG-101',
        'status' => 'نشط',
        'withdrawn' => false,
    ]);

    $this->student2 = Student::factory()->create([
        'name_in_arabic' => 'سارة طالبة ثانية',
        'grade' => 6,
        'language' => 'عربي',
        'level' => 'ابتدائي',
        'classroom_id' => $this->classroom->id,
        'reg_number' => 'REG-102',
        'status' => 'نشط',
        'withdrawn' => false,
    ]);

    $seatCfg = SeatNumber::create([
        'level' => 'ابتدائي',
        'grade' => 6,
        'language' => 'عربي',
        'academic_year' => $this->year->name,
        'starts_at' => 1000,
        'ends_at' => 1999,
    ]);
    StudentSeatAssignment::create([
        'student_id' => $this->student1->id,
        'seat_number_id' => $seatCfg->id,
        'assigned_number' => 1001,
        'academic_year' => $this->year->name,
    ]);

    $secretS1Cfg = SecretNumber::create([
        'level' => 'ابتدائي',
        'grade' => 6,
        'group_number' => '1',
        'group_capacity' => '50',
        'language' => 'عربي',
        'academic_year' => $this->year->name,
        'semester' => 'الأول',
        'starts_at' => '5000',
        'ends_at' => '5999',
    ]);
    StudentSecretAssignment::create([
        'student_id' => $this->student1->id,
        'secret_number_id' => $secretS1Cfg->id,
        'assigned_number' => 5001,
        'academic_year' => $this->year->name,
        'semester' => 'الأول',
    ]);

    $this->user = User::factory()->create(['email' => 'control_sheet_'.uniqid().'@example.com']);
    foreach (['view marks', 'create marks', 'update marks'] as $perm) {
        Permission::firstOrCreate(['name' => $perm, 'guard_name' => 'web']);
    }
    $this->user->givePermissionTo(['view marks', 'create marks', 'update marks']);
    Sanctum::actingAs($this->user);
});

it('returns distinct dynamic component names for grade and language', function () {
    $res = $this->getJson('/api/marks/control-sheet/components?grade=6&language=عربي')
        ->assertSuccessful();

    $components = $res->json();
    expect($components)->toContain('ملف', 'امتحان', 'شهري اكتوبر');

    $optRes = $this->getJson('/api/marks/control-sheet/options?grade=6&language=عربي&semester=الأول')
        ->assertSuccessful();

    expect(collect($optRes->json('subjects'))->pluck('id')->all())
        ->toContain($this->gsArabic->id, $this->gsReligion->id);
    expect($optRes->json('components'))->toContain('ملف', 'امتحان', 'شهري اكتوبر');
});

it('exports only selected subjects when grade_subject_ids is provided for one or multiple subjects', function () {
    // Single subject selection (only religion)
    $resSingle = $this->get('/api/marks/control-sheet/export?'.http_build_query([
        'academic_year' => $this->year->name,
        'grade' => 6,
        'language' => 'عربي',
        'classroom_id' => $this->classroom->id,
        'semester' => 'الأول',
        'grade_subject_ids' => [$this->gsReligion->id],
    ]))->assertSuccessful();

    $ssSingle = IOFactory::load($resSingle->getFile()->getPathname());
    $sheetSingle = $ssSingle->getSheet(0);
    $headersSingle = [];
    for ($c = 1; $c <= 20; $c++) {
        $letter = Coordinate::stringFromColumnIndex($c);
        $headersSingle[] = trim((string) $sheetSingle->getCell("{$letter}3")->getValue());
    }
    expect($headersSingle)->toContain($this->religion->name)
        ->and($headersSingle)->not->toContain($this->arabic->name)
        ->and($headersSingle)->not->toContain('المجموع');

    // Multiple subjects selection (both arabic and religion)
    $resMulti = $this->get('/api/marks/control-sheet/export?'.http_build_query([
        'academic_year' => $this->year->name,
        'grade' => 6,
        'language' => 'عربي',
        'classroom_id' => $this->classroom->id,
        'semester' => 'both',
        'grade_subject_ids' => [$this->gsArabic->id, $this->gsReligion->id],
    ]))->assertSuccessful();

    $ssMulti = IOFactory::load($resMulti->getFile()->getPathname());
    $sheetMulti = $ssMulti->getSheet(0);
    $headersMulti = [];
    for ($c = 1; $c <= 30; $c++) {
        $letter = Coordinate::stringFromColumnIndex($c);
        $headersMulti[] = trim((string) $sheetMulti->getCell("{$letter}3")->getValue());
    }
    expect($headersMulti)->toContain($this->arabic->name, $this->religion->name, 'المجموع');
});

it('exports a protected joint control sheet with dynamic subjects, formulas, hidden metadata, and reg_number fallback', function () {
    $res = $this->get('/api/marks/control-sheet/export?'.http_build_query([
        'academic_year' => $this->year->name,
        'grade' => 6,
        'language' => 'عربي',
        'classroom_id' => $this->classroom->id,
        'semester' => 'both',
    ]))->assertSuccessful();

    $filePath = $res->getFile()->getPathname();
    $spreadsheet = IOFactory::load($filePath);

    $sheet = $spreadsheet->getSheet(0);
    expect($sheet->getRightToLeft())->toBeTrue();
    expect($sheet->getProtection()->getSheet())->toBeTrue();
    expect($sheet->getProtection()->getSelectLockedCells())->toBeTrue();
    expect($sheet->getProtection()->getSelectUnlockedCells())->toBeFalse();
    expect($sheet->getProtection()->getFormatCells())->toBeTrue();
    expect($sheet->getProtection()->getInsertRows())->toBeTrue();
    expect($sheet->getProtection()->getDeleteRows())->toBeTrue();
    expect($sheet->getProtection()->getAlgorithm())->toBe('SHA-512');
    expect($spreadsheet->getSecurity()->getLockStructure())->toBeTrue();

    // Verify Excel-native numeric booleans ('1'/'0') in exported OOXML archive
    $zip = new ZipArchive;
    expect($zip->open($filePath))->toBeTrue();
    $stylesXml = (string) $zip->getFromName('xl/styles.xml');
    $workbookXml = (string) $zip->getFromName('xl/workbook.xml');
    $sheet1Xml = (string) $zip->getFromName('xl/worksheets/sheet1.xml');
    $zip->close();

    expect($stylesXml)->toContain('applyProtection="1"')
        ->and($stylesXml)->toContain('<protection locked="1"/>')
        ->and($stylesXml)->toContain('<protection locked="0"/>')
        ->and($stylesXml)->not->toContain('applyProtection="true"');
    expect($workbookXml)->toContain('lockStructure="1"')
        ->and($workbookXml)->toContain('lockWindows="1"');
    expect($sheet1Xml)->toContain('<sheetProtection ')
        ->and($sheet1Xml)->toContain('sheet="1"')
        ->and($sheet1Xml)->toContain('hidden="1"');

    $manifestSheet = $spreadsheet->getSheetByName('_manifest');
    expect($manifestSheet)->not->toBeNull();
    expect($manifestSheet->getSheetState())->toBe(Worksheet::SHEETSTATE_VERYHIDDEN);

    // "رقم الشيت" row removed: headers start at row 3, students at row 7
    expect((string) $sheet->getCell('A3')->getValue())->toBe('م');

    // Identity columns locked, student2 falls back to reg_number REG-102 for seat/secret
    expect($sheet->getStyle('B7')->getProtection()->getLocked())->toBe(Protection::PROTECTION_PROTECTED);
    expect((string) $sheet->getCell('D7')->getValue())->toBe('1001');
    expect((string) $sheet->getCell('E7')->getValue())->toBe('5001');
    expect((string) $sheet->getCell('D8')->getValue())->toBe('REG-102');
    expect((string) $sheet->getCell('E8')->getValue())->toBe('REG-102');

    // Editable component mark cells are unlocked and blank
    expect($sheet->getCell('G7')->getValue())->toBeNull();
    expect($sheet->getStyle('G7')->getProtection()->getLocked())->toBe(Protection::PROTECTION_UNPROTECTED);
    expect($sheet->getCell('G7')->hasDataValidation())->toBeTrue();

    // Formula columns exist and are protected
    $foundGrandTotal = false;
    $lastVisibleLetter = null;
    $lastVisibleColIndex = null;
    for ($c = 1; $c <= 30; $c++) {
        $letter = Coordinate::stringFromColumnIndex($c);
        if (! $sheet->getColumnDimension($letter)->getVisible()) {
            $lastVisibleColIndex = $c - 1;
            $lastVisibleLetter = Coordinate::stringFromColumnIndex($lastVisibleColIndex);
            break;
        }
        if (trim((string) $sheet->getCell("{$letter}3")->getValue()) === 'المجموع') {
            $foundGrandTotal = true;
            expect(str_starts_with((string) $sheet->getCell("{$letter}7")->getValue(), '=IF('))->toBeTrue();
            expect($sheet->getStyle("{$letter}7")->getProtection()->getLocked())->toBe(Protection::PROTECTION_PROTECTED);
        }
    }
    expect($foundGrandTotal)->toBeTrue();
    expect($lastVisibleLetter)->not->toBeNull();

    // Empty spacer rows between main table (rows 1..8) and footer rows (rows 12..17)
    for ($gapRow = 9; $gapRow <= 11; $gapRow++) {
        for ($c = 1; $c <= $lastVisibleColIndex; $c++) {
            $colLetter = Coordinate::stringFromColumnIndex($c);
            expect($sheet->getCell("{$colLetter}{$gapRow}")->getValue())->toBeNull();
            expect($sheet->getStyle("{$colLetter}{$gapRow}")->getBorders()->getTop()->getBorderStyle())->toBe(Border::BORDER_NONE);
            expect($sheet->getStyle("{$colLetter}{$gapRow}")->getBorders()->getBottom()->getBorderStyle())->toBe(Border::BORDER_NONE);
        }
    }

    // Footer rows at the very end of the sheet (rows 12..17 after 2 students on rows 7..8 + 3 gap rows), left empty
    $expectedFooterLabels = ['ناجح', 'راسب', 'أملاه', 'كتبه', 'راجع الكتابه', 'راجع الآملاء'];
    foreach ($expectedFooterLabels as $idx => $label) {
        $row = 12 + $idx;
        expect((string) $sheet->getCell("B{$row}")->getValue())->toBe($label);
        expect($sheet->getCell("A{$row}")->getValue())->toBeNull();
        for ($c = 3; $c <= $lastVisibleColIndex; $c++) {
            $colLetter = Coordinate::stringFromColumnIndex($c);
            expect($sheet->getCell("{$colLetter}{$row}")->getValue())->toBeNull();
        }
    }

    // Borders between cells (thin) and around main table (rows 1..8) & footer block (rows 12..17) (medium outline)
    expect($sheet->getStyle('A1')->getBorders()->getTop()->getBorderStyle())->toBe(Border::BORDER_MEDIUM);
    expect($sheet->getStyle('A1')->getBorders()->getLeft()->getBorderStyle())->toBe(Border::BORDER_MEDIUM);
    expect($sheet->getStyle('A3')->getBorders()->getLeft()->getBorderStyle())->toBe(Border::BORDER_MEDIUM);
    expect($sheet->getStyle('A8')->getBorders()->getLeft()->getBorderStyle())->toBe(Border::BORDER_MEDIUM);
    expect($sheet->getStyle('A8')->getBorders()->getBottom()->getBorderStyle())->toBe(Border::BORDER_MEDIUM);
    expect($sheet->getStyle("{$lastVisibleLetter}1")->getBorders()->getTop()->getBorderStyle())->toBe(Border::BORDER_MEDIUM);
    expect($sheet->getStyle("{$lastVisibleLetter}1")->getBorders()->getRight()->getBorderStyle())->toBe(Border::BORDER_MEDIUM);
    expect($sheet->getStyle("{$lastVisibleLetter}3")->getBorders()->getRight()->getBorderStyle())->toBe(Border::BORDER_MEDIUM);
    expect($sheet->getStyle("{$lastVisibleLetter}8")->getBorders()->getRight()->getBorderStyle())->toBe(Border::BORDER_MEDIUM);
    expect($sheet->getStyle("{$lastVisibleLetter}8")->getBorders()->getBottom()->getBorderStyle())->toBe(Border::BORDER_MEDIUM);

    expect($sheet->getStyle('A12')->getBorders()->getTop()->getBorderStyle())->toBe(Border::BORDER_MEDIUM);
    expect($sheet->getStyle('A12')->getBorders()->getLeft()->getBorderStyle())->toBe(Border::BORDER_MEDIUM);
    expect($sheet->getStyle('A17')->getBorders()->getLeft()->getBorderStyle())->toBe(Border::BORDER_MEDIUM);
    expect($sheet->getStyle('A17')->getBorders()->getBottom()->getBorderStyle())->toBe(Border::BORDER_MEDIUM);
    expect($sheet->getStyle("{$lastVisibleLetter}12")->getBorders()->getTop()->getBorderStyle())->toBe(Border::BORDER_MEDIUM);
    expect($sheet->getStyle("{$lastVisibleLetter}12")->getBorders()->getRight()->getBorderStyle())->toBe(Border::BORDER_MEDIUM);
    expect($sheet->getStyle("{$lastVisibleLetter}17")->getBorders()->getRight()->getBorderStyle())->toBe(Border::BORDER_MEDIUM);
    expect($sheet->getStyle("{$lastVisibleLetter}17")->getBorders()->getBottom()->getBorderStyle())->toBe(Border::BORDER_MEDIUM);

    // Interior cell borders (title, headers, data rows, and footer rows)
    expect($sheet->getStyle('A1')->getBorders()->getBottom()->getBorderStyle())->toBe(Border::BORDER_THIN);
    expect($sheet->getStyle('D1')->getBorders()->getLeft()->getBorderStyle())->toBe(Border::BORDER_THIN);
    expect($sheet->getStyle('G5')->getBorders()->getTop()->getBorderStyle())->toBe(Border::BORDER_THIN);
    expect($sheet->getStyle('G5')->getBorders()->getRight()->getBorderStyle())->toBe(Border::BORDER_THIN);
    expect($sheet->getStyle('G7')->getBorders()->getBottom()->getBorderStyle())->toBe(Border::BORDER_THIN);
    expect($sheet->getStyle('G7')->getBorders()->getLeft()->getBorderStyle())->toBe(Border::BORDER_THIN);
    expect($sheet->getStyle('B7')->getBorders()->getRight()->getBorderStyle())->toBe(Border::BORDER_THIN);
    expect($sheet->getStyle('B12')->getBorders()->getBottom()->getBorderStyle())->toBe(Border::BORDER_THIN);
    expect($sheet->getStyle('B12')->getBorders()->getRight()->getBorderStyle())->toBe(Border::BORDER_THIN);
    expect($sheet->getStyle('G7')->getBorders()->getBottom()->getColor()->getARGB())->toBe('FF000000');
    expect($sheet->getStyle('A1')->getBorders()->getTop()->getColor()->getARGB())->toBe('FF000000');
});

it('uses reg_number instead of seat and secret numbers when exporting non-final component sheet', function () {
    $res = $this->get('/api/marks/control-sheet/export?'.http_build_query([
        'academic_year' => $this->year->name,
        'grade' => 6,
        'language' => 'عربي',
        'classroom_id' => $this->classroom->id,
        'semester' => 'الأول',
        'component_name' => 'شهري اكتوبر',
    ]))->assertSuccessful();

    $spreadsheet = IOFactory::load($res->getFile()->getPathname());
    $sheet = $spreadsheet->getSheet(0);

    expect($sheet->getCell('D3')->getValue())->toBe('رقم القيد');
    expect((string) $sheet->getCell('D7')->getValue())->toBe('REG-101');
    expect((string) $sheet->getCell('D8')->getValue())->toBe('REG-102');
    expect($sheet->getCell('E3')->getValue())->toBe($this->religion->name);
});

it('rejects sheet if a student row is missing or locked identity is tampered with', function () {
    $res = $this->get('/api/marks/control-sheet/export?'.http_build_query([
        'academic_year' => $this->year->name,
        'grade' => 6,
        'language' => 'عربي',
        'classroom_id' => $this->classroom->id,
        'semester' => 'الأول',
        'component_name' => 'شهري اكتوبر',
    ]))->assertSuccessful();

    $path = tempnam(sys_get_temp_dir(), 'cs_missing_').'.xlsx';
    copy($res->getFile()->getPathname(), $path);

    $spreadsheet = IOFactory::load($path);
    $sheet = $spreadsheet->getSheet(0);
    // Tamper with locked name on row 7
    $sheet->setCellValue('B7', 'اسم معدل');
    IOFactory::createWriter($spreadsheet, 'Xlsx')->save($path);

    $upload = new UploadedFile($path, 'tampered.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
    $this->postJson('/api/marks/control-sheet/preview', ['file' => $upload])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['tampered_rows']);

    // Delete student_id on row 8 to simulate missing row
    $spreadsheet2 = IOFactory::load($res->getFile()->getPathname());
    $sheet2 = $spreadsheet2->getSheet(0);
    // Find hidden student_id column (first hidden col after visible cols)
    for ($c = 1; $c <= 20; $c++) {
        $letter = Coordinate::stringFromColumnIndex($c);
        if ($sheet2->getCell("{$letter}1")->getValue() === 'student_id') {
            $sheet2->setCellValue("{$letter}8", null);
            break;
        }
    }
    $path2 = tempnam(sys_get_temp_dir(), 'cs_del_').'.xlsx';
    IOFactory::createWriter($spreadsheet2, 'Xlsx')->save($path2);

    $upload2 = new UploadedFile($path2, 'missing.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
    $this->postJson('/api/marks/control-sheet/preview', ['file' => $upload2])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['missing_rows']);
});

it('highlights issue rows, handles blank confirmation, resolves conflicts, and saves marks without exams', function () {
    // Pre-existing mark for student1 on oct exam
    Marks::create([
        'student_id' => $this->student1->id,
        'grade_subject_id' => $this->gsReligion->id,
        'component_id' => 'october_exam',
        'semester' => 'الأول',
        'academic_year' => $this->year->name,
        'round' => 'first',
        'marks' => 7.0,
    ]);

    $res = $this->get('/api/marks/control-sheet/export?'.http_build_query([
        'academic_year' => $this->year->name,
        'grade' => 6,
        'language' => 'عربي',
        'classroom_id' => $this->classroom->id,
        'semester' => 'الأول',
        'component_name' => 'شهري اكتوبر',
    ]))->assertSuccessful();

    // Case 1: Enter invalid mark (> max 10) on row 8 and valid mark on row 7 -> only row 8 highlighted
    $invalidPath = tempnam(sys_get_temp_dir(), 'cs_inv_').'.xlsx';
    $ssInv = IOFactory::load($res->getFile()->getPathname());
    $ssInv->getSheet(0)->setCellValue('E7', 8);
    $ssInv->getSheet(0)->setCellValue('E8', 15);
    IOFactory::createWriter($ssInv, 'Xlsx')->save($invalidPath);

    $previewInv = $this->postJson('/api/marks/control-sheet/preview', [
        'file' => new UploadedFile($invalidPath, 'inv.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true),
    ])->assertSuccessful();

    expect($previewInv->json('can_confirm'))->toBeFalse();
    expect($previewInv->json('issue_rows'))->toHaveCount(1);
    expect($previewInv->json('issue_rows.0.student_id'))->toBe($this->student2->id);
    expect($previewInv->json('summary.conflicts_count'))->toBe(1);

    // Attempting to confirm with issues fails
    $this->postJson('/api/marks/control-sheet/confirm', [
        'import_token' => $previewInv->json('import_token'),
        'allow_blanks' => true,
        'conflict_resolutions' => [$previewInv->json('conflicts.0.key') => 'sheet'],
    ])->assertUnprocessable();

    // Case 2: Enter Arabic-Indic valid mark (٩٫٥) for student1 (conflict with 7.0) and leave student2 blank
    $validPath = tempnam(sys_get_temp_dir(), 'cs_ok_').'.xlsx';
    $ssOk = IOFactory::load($res->getFile()->getPathname());
    $ssOk->getSheet(0)->setCellValue('E7', '٩٫٥');
    IOFactory::createWriter($ssOk, 'Xlsx')->save($validPath);

    $previewOk = $this->postJson('/api/marks/control-sheet/preview', [
        'file' => new UploadedFile($validPath, 'ok.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true),
    ])->assertSuccessful();

    expect($previewOk->json('can_confirm'))->toBeTrue();
    expect($previewOk->json('summary.blanks_count'))->toBe(1);
    expect($previewOk->json('blanks.0.student_name'))->toBe($this->student2->full_name);
    expect($previewOk->json('summary.conflicts_count'))->toBe(1);
    expect((float) $previewOk->json('conflicts.0.existing_marks'))->toBe(7.0);
    expect((float) $previewOk->json('conflicts.0.uploaded_marks'))->toBe(9.5);

    $conflictKey = $previewOk->json('conflicts.0.key');

    // Without allow_blanks => 422
    $this->postJson('/api/marks/control-sheet/confirm', [
        'import_token' => $previewOk->json('import_token'),
        'allow_blanks' => false,
        'conflict_resolutions' => [$conflictKey => 'sheet'],
    ])->assertUnprocessable();

    // Confirm with allow_blanks=true and resolution='sheet'
    $this->postJson('/api/marks/control-sheet/confirm', [
        'import_token' => $previewOk->json('import_token'),
        'allow_blanks' => true,
        'conflict_resolutions' => [$conflictKey => 'sheet'],
    ])->assertSuccessful()
        ->assertJson(['saved_count' => 1, 'skipped_blanks' => 1]);

    $this->assertDatabaseHas('marks', [
        'student_id' => $this->student1->id,
        'grade_subject_id' => $this->gsReligion->id,
        'component_id' => 'october_exam',
        'marks' => 9.5,
        'exam_id' => null,
    ]);
    $this->assertDatabaseMissing('marks', [
        'student_id' => $this->student2->id,
        'grade_subject_id' => $this->gsReligion->id,
        'component_id' => 'october_exam',
    ]);
});
