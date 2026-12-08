<?php

namespace App\Services;

use App\Http\Middleware\NormalizeArabicNumbers;
use App\Models\AcademicYear;
use App\Models\Grade;
use App\Models\GradeSubject;
use App\Models\Marks;
use App\Enums\Semester;
use App\Models\Student;
use App\Models\StudentSeatAssignment;
use App\Models\StudentSecretAssignment;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataValidation;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\Protection;
use PhpOffice\PhpSpreadsheet\Worksheet\Protection as WorksheetProtection;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class ControlSheetService
{
    private const DATA_START_ROW = 7;

    private const FOOTER_GAP_ROWS = 3;

    private const FOOTER_LABELS = [
        'ناجح',
        'راسب',
        'أملاه',
        'كتبه',
        'راجع الكتابه',
        'راجع الآملاء',
    ];

    private const MANIFEST_SHEET_NAME = '_manifest';

    private const MANIFEST_CHUNK_LEN = 30000;

    public function getAvailableComponents(int $grade, ?string $language = null, array $gradeSubjectIds = []): array
    {
        $gradeSubjects = GradeSubject::whereHas('grade', fn ($q) => $q->where('grade', $grade))
            ->when($language, fn ($q) => $q->where('language', $language))
            ->when($gradeSubjectIds !== [], fn ($q) => $q->whereIn('id', $gradeSubjectIds))
            ->get();

        return $gradeSubjects
            ->flatMap(function (GradeSubject $gs) {
                return collect($gs->components ?? [])->map(function (array $comp) use ($gs) {
                    $name = trim((string) ($comp['name'] ?? ''));
                    if ($name === '') {
                        return null;
                    }

                    if (GradingComponentService::normalizeSemester((string) $gs->semester) === 'طوال العام') {
                        return preg_replace('/\s*-\s*(الأول|الاول|الثاني)$/', '', $name) ?: $name;
                    }

                    return $name;
                });
            })
            ->filter()
            ->unique()
            ->values()
            ->all();
    }

    public function getAvailableOptions(int $grade, ?string $language = null, ?string $semester = null, array $gradeSubjectIds = []): array
    {
        $normalizedSem = ($semester && $semester !== 'both')
            ? GradingComponentService::normalizeSemester($semester)
            : null;

        $gradeSubjects = GradeSubject::with('subject')
            ->whereHas('grade', fn ($q) => $q->where('grade', $grade))
            ->when($language, fn ($q) => $q->where('language', $language))
            ->when($normalizedSem, function ($q) use ($normalizedSem) {
                $q->whereIn('semester', array_merge(
                    GradingComponentService::semesterQueryValues($normalizedSem),
                    ['طوال العام']
                ));
            })
            ->orderByDesc('added_to_total')
            ->orderBy('id')
            ->get();

        $subjects = $gradeSubjects->map(fn (GradeSubject $gs) => [
            'id' => $gs->id,
            'name' => $gs->subject?->name ?? 'مادة',
            'semester' => GradingComponentService::normalizeSemester((string) $gs->semester),
            'added_to_total' => (bool) $gs->added_to_total,
        ])->values()->all();

        $filteredGS = $gradeSubjectIds !== []
            ? $gradeSubjects->whereIn('id', $gradeSubjectIds)
            : $gradeSubjects;

        $components = $filteredGS
            ->flatMap(function (GradeSubject $gs) use ($normalizedSem) {
                $gsSemester = GradingComponentService::normalizeSemester((string) $gs->semester);

                return collect($gs->components ?? [])->map(function (array $comp) use ($gsSemester, $normalizedSem) {
                    if ($normalizedSem !== null) {
                        $compSem = GradingComponentService::inferComponentSemester($gsSemester, $comp);
                        if ($compSem !== $normalizedSem) {
                            return null;
                        }
                    }

                    $name = trim((string) ($comp['name'] ?? ''));
                    if ($name === '') {
                        return null;
                    }

                    if ($gsSemester === 'طوال العام') {
                        return preg_replace('/\s*-\s*(الأول|الاول|الثاني)$/', '', $name) ?: $name;
                    }

                    return $name;
                });
            })
            ->filter()
            ->unique()
            ->values()
            ->all();

        return [
            'subjects' => $subjects,
            'components' => $components,
        ];
    }

    /**
     * @return array{path: string, filename: string}
     */
    public function export(array $params): array
    {
        $plan = $this->buildExportPlan($params);

        $spreadsheet = new Spreadsheet;
        $spreadsheet->getDefaultStyle()->getProtection()->setLocked(Protection::PROTECTION_PROTECTED);
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('شيت الرصد');
        $sheet->setRightToLeft(true);

        $lockPassword = $this->sheetLockPassword();

        $totalVisibleCols = count($plan['visible_columns']);
        $lastVisibleColLetter = Coordinate::stringFromColumnIndex($totalVisibleCols);

        // Title / header rows
        $sheet->setCellValue('A1', 'مدرسة التربية الحديثة الخاصة');
        $sheet->mergeCells('A1:C1');
        $sheet->setCellValue('D1', "الصف: {$plan['grade_name']} — اللغة: {$plan['language']}");
        if ($totalVisibleCols > 3) {
            $sheet->mergeCells("D1:{$lastVisibleColLetter}1");
        }

        $semesterLabel = match ($plan['semester']) {
            'both' => 'الفصلين الدراسيين (نصف عام / آخر العام)',
            'الأول' => 'الفصل الدراسي الأول',
            'الثاني' => 'الفصل الدراسي الثاني',
            default => $plan['semester'],
        };
        $roundLabel = $plan['round'] === 'second' ? 'الدور الثاني' : 'الدور الأول';
        $componentLabel = $plan['component_name'] ? "المكون: {$plan['component_name']}" : 'جميع المكونات (مجمع)';

        $sheet->setCellValue('A2', 'كشف رصد الدرجات');
        $sheet->mergeCells('A2:C2');
        $sheet->setCellValue('D2', "العام الدراسي: {$plan['academic_year']} | {$semesterLabel} | {$roundLabel} | {$componentLabel}");
        if ($totalVisibleCols > 3) {
            $sheet->mergeCells("D2:{$lastVisibleColLetter}2");
        }

        // Build multi-level headers (Rows 3..6)
        $editableColumns = [];
        $hiddenCols = $plan['hidden_columns'];

        foreach ($plan['visible_columns'] as $idx => $col) {
            $colNum = $idx + 1;
            $colLetter = Coordinate::stringFromColumnIndex($colNum);

            if ($col['kind'] === 'identity') {
                $sheet->setCellValue("{$colLetter}3", $col['label']);
                $sheet->mergeCells("{$colLetter}3:{$colLetter}6");
                $sheet->getColumnDimension($colLetter)->setWidth($col['width'] ?? 16);
            } elseif ($col['kind'] === 'grand_total') {
                $sheet->setCellValue("{$colLetter}3", 'المجموع');
                $sheet->mergeCells("{$colLetter}3:{$colLetter}5");
                $sheet->setCellValue("{$colLetter}6", $col['max_marks']);
                $sheet->getColumnDimension($colLetter)->setWidth(12);
            } else {
                // Subject column (component, term_total, final_total, grade_label)
                $sheet->setCellValue("{$colLetter}5", $col['label']);
                $sheet->setCellValue("{$colLetter}6", $col['sub_label'] ?? '');
                $sheet->getColumnDimension($colLetter)->setWidth($col['width'] ?? 11);

                if ($col['kind'] === 'component') {
                    $editableColumns[] = [
                        'col_letter' => $colLetter,
                        'grade_subject_id' => $col['grade_subject_id'],
                        'subject_name' => $col['subject_name'],
                        'component_id' => $col['component_id'],
                        'component_name' => $col['label'],
                        'semester' => $col['semester'],
                        'max_marks' => (float) $col['max_marks'],
                    ];
                }
            }
        }

        // Merge Row 3 (Subjects) and Row 4 (Semesters)
        foreach ($plan['subject_spans'] as $span) {
            $startLetter = Coordinate::stringFromColumnIndex($span['start_col']);
            $endLetter = Coordinate::stringFromColumnIndex($span['end_col']);
            $sheet->setCellValue("{$startLetter}3", $span['label']);
            if ($span['end_col'] > $span['start_col']) {
                $sheet->mergeCells("{$startLetter}3:{$endLetter}3");
            }
        }

        foreach ($plan['term_spans'] as $span) {
            $startLetter = Coordinate::stringFromColumnIndex($span['start_col']);
            $endLetter = Coordinate::stringFromColumnIndex($span['end_col']);
            $sheet->setCellValue("{$startLetter}4", $span['label']);
            if ($span['end_col'] > $span['start_col']) {
                $sheet->mergeCells("{$startLetter}4:{$endLetter}4");
            }
        }

        // Populate hidden metadata columns (Row 1 headers + Row 1..N metadata)
        foreach ($hiddenCols as $hKey => $hColIndex) {
            $hLetter = Coordinate::stringFromColumnIndex($hColIndex);
            $sheet->setCellValue("{$hLetter}1", $hKey);
            $sheet->getColumnDimension($hLetter)->setVisible(false);
        }

        $metaRowValues = [
            'grade' => (string) $plan['grade'],
            'semester' => (string) $plan['semester'],
            'academic_year' => (string) $plan['academic_year'],
            'language' => (string) $plan['language'],
            'round' => (string) $plan['round'],
            'component_name' => (string) ($plan['component_name'] ?? ''),
        ];
        foreach ($metaRowValues as $mKey => $mVal) {
            $mLetter = Coordinate::stringFromColumnIndex($hiddenCols[$mKey]);
            $sheet->setCellValue("{$mLetter}2", $mVal);
        }

        // Populate student rows starting at DATA_START_ROW
        $dataStartRow = self::DATA_START_ROW;
        $manifestRows = [];

        foreach ($plan['students'] as $rowOffset => $studentRow) {
            $rowNum = $dataStartRow + $rowOffset;
            $lockedVisibleValues = [];

            foreach ($plan['visible_columns'] as $idx => $col) {
                $colNum = $idx + 1;
                $colLetter = Coordinate::stringFromColumnIndex($colNum);
                $cellCoord = "{$colLetter}{$rowNum}";

                if ($col['kind'] === 'identity') {
                    $val = $studentRow[$col['field']] ?? '';
                    $sheet->setCellValue($cellCoord, $val);
                    $lockedVisibleValues[$col['field']] = (string) $val;
                } elseif ($col['kind'] === 'component') {
                    $sheet->setCellValue($cellCoord, null);

                    // Unlock editable mark cell and attach Excel Data Validation
                    $sheet->getStyle($cellCoord)->getProtection()
                        ->setLocked(Protection::PROTECTION_UNPROTECTED);
                    $sheet->getStyle($cellCoord)->getFill()
                        ->setFillType(Fill::FILL_SOLID)
                        ->getStartColor()->setARGB('FFFFFFFF');

                    $maxMarks = (float) $col['max_marks'];
                    $validation = $sheet->getCell($cellCoord)->getDataValidation();
                    $validation->setType(DataValidation::TYPE_DECIMAL);
                    $validation->setErrorStyle(DataValidation::STYLE_STOP);
                    $validation->setOperator(DataValidation::OPERATOR_BETWEEN);
                    $validation->setAllowBlank(true);
                    $validation->setShowInputMessage(true);
                    $validation->setShowErrorMessage(true);
                    $validation->setErrorTitle('درجة غير صالحة');
                    $validation->setError("يجب أن تكون الدرجة بين 0 و {$maxMarks}");
                    $validation->setPromptTitle($col['label']);
                    $validation->setPrompt("أدخل درجة من 0 إلى {$maxMarks}");
                    $validation->setFormula1('0');
                    $validation->setFormula2((string) $maxMarks);
                } elseif ($col['kind'] === 'term_total') {
                    $formula = $this->buildTermTotalFormula(
                        $col['component_col_indices'],
                        $col['monthly_col_indices'],
                        $col['non_monthly_col_indices'],
                        (bool) $col['use_monthly_median'],
                        $rowNum
                    );
                    $sheet->setCellValue($cellCoord, $formula);
                } elseif ($col['kind'] === 'subject_total') {
                    $sourceRefs = array_map(
                        fn (int $cIdx) => Coordinate::stringFromColumnIndex($cIdx).$rowNum,
                        $col['source_col_indices']
                    );
                    $refList = implode(',', $sourceRefs);
                    $sheet->setCellValue($cellCoord, "=IF(COUNT({$refList})=0,\"\",SUM({$refList}))");
                } elseif ($col['kind'] === 'grade_label') {
                    $totalRef = Coordinate::stringFromColumnIndex($col['total_col_index']).$rowNum;
                    $maxVal = (float) $col['max_marks'];
                    if ($maxVal > 0) {
                        $formula = "=IF({$totalRef}=\"\",\"\",IF({$totalRef}/{$maxVal}*100>=85,\"ممتاز\",IF({$totalRef}/{$maxVal}*100>=65,\"جيد جداً\",IF({$totalRef}/{$maxVal}*100>=50,\"مقبول\",\"ضعيف\"))))";
                    } else {
                        $formula = '=""';
                    }
                    $sheet->setCellValue($cellCoord, $formula);
                } elseif ($col['kind'] === 'grand_total') {
                    $sourceRefs = array_map(
                        fn (int $cIdx) => Coordinate::stringFromColumnIndex($cIdx).$rowNum,
                        $col['source_col_indices']
                    );
                    $refList = implode(',', $sourceRefs);
                    $sheet->setCellValue($cellCoord, "=IF(COUNT({$refList})=0,\"\",SUM({$refList}))");
                }
            }

            // Hidden per-row metadata
            $studentIdLetter = Coordinate::stringFromColumnIndex($hiddenCols['student_id']);
            $sheet->setCellValue("{$studentIdLetter}{$rowNum}", $studentRow['student_id']);

            foreach ($metaRowValues as $mKey => $mVal) {
                $mLetter = Coordinate::stringFromColumnIndex($hiddenCols[$mKey]);
                $sheet->setCellValue("{$mLetter}{$rowNum}", $mVal);
            }

            $manifestRows[$rowNum] = [
                'student_id' => $studentRow['student_id'],
                'name' => $studentRow['name'],
                'identifier' => $studentRow['primary_identifier'],
                'row_hash' => $this->hashRow($studentRow['student_id'], $lockedVisibleValues),
            ];
        }

        $hasStudents = $plan['students'] !== [];
        $dataEndRow = $dataStartRow + max(0, count($plan['students']) - 1);
        $mainTableEndRow = $hasStudents ? $dataEndRow : ($dataStartRow - 1);

        $footerStartRow = $mainTableEndRow + 1 + self::FOOTER_GAP_ROWS;
        foreach (self::FOOTER_LABELS as $offset => $footerLabel) {
            $sheet->setCellValue('B'.($footerStartRow + $offset), $footerLabel);
        }
        $footerEndRow = $footerStartRow + count(self::FOOTER_LABELS) - 1;

        // Style headers, locked cells, footer rows, and borders
        $this->styleSheet($sheet, $plan['visible_columns'], $totalVisibleCols, $dataStartRow, $mainTableEndRow, $footerStartRow, $footerEndRow, $hasStudents);

        // Lock worksheet and disallow selecting or modifying any locked cells, rows, columns, or formatting
        $this->applyWorksheetProtection($sheet, $lockPassword);

        if ($editableColumns !== [] && $hasStudents) {
            $sheet->setSelectedCell($editableColumns[0]['col_letter'].$dataStartRow);
        }

        // Create VeryHidden signed manifest sheet
        $manifest = [
            'version' => 1,
            'academic_year' => $plan['academic_year'],
            'grade' => $plan['grade'],
            'language' => $plan['language'],
            'semester' => $plan['semester'],
            'component_name' => $plan['component_name'],
            'round' => $plan['round'],
            'classroom_id' => $plan['classroom_id'],
            'data_start_row' => $dataStartRow,
            'data_end_row' => $dataEndRow,
            'hidden_cols' => $hiddenCols,
            'editable_columns' => $editableColumns,
            'rows' => $manifestRows,
        ];

        $this->writeManifestSheet($spreadsheet, $manifest, $lockPassword);

        // Lock workbook structure so _manifest cannot be unhidden or deleted in Excel
        $security = $spreadsheet->getSecurity();
        $security->setLockWindows(true);
        $security->setLockStructure(true);
        $security->setWorkbookAlgorithmName(WorksheetProtection::ALGORITHM_SHA_512);
        $security->setWorkbookSpinCount(100000);
        $security->setWorkbookSaltValue(random_bytes(16), true);
        $security->setWorkbookPassword($lockPassword);
        $spreadsheet->setActiveSheetIndex(0);

        $dir = storage_path('app/temp');
        if (! is_dir($dir)) {
            mkdir($dir, 0755, true);
        }
        $tempPath = $dir.'/control_sheet_'.Str::uuid()->toString().'.xlsx';
        $writer = IOFactory::createWriter($spreadsheet, 'Xlsx');
        $writer->save($tempPath);
        $this->normalizeExcelXml($tempPath);

        $safeYear = str_replace(['/', '\\'], '-', $plan['academic_year']);
        $filename = "control_sheet_grade_{$plan['grade']}_{$safeYear}.xlsx";

        return [
            'path' => $tempPath,
            'filename' => $filename,
        ];
    }

    /**
     * Validate an uploaded control sheet and return a preview payload (issues, blanks, conflicts).
     *
     * @throws ValidationException
     */
    public function previewImport(UploadedFile $file, int $userId): array
    {
        $spreadsheet = IOFactory::load($file->getRealPath());

        $manifest = $this->readAndVerifyManifest($spreadsheet);
        $sheet = $spreadsheet->getSheet(0);

        // Cross-check hidden metadata columns against signed manifest
        $hiddenCols = $manifest['hidden_cols'];
        $expectedMeta = [
            'grade' => (string) $manifest['grade'],
            'semester' => (string) $manifest['semester'],
            'academic_year' => (string) $manifest['academic_year'],
            'language' => (string) $manifest['language'],
            'round' => (string) $manifest['round'],
            'component_name' => (string) ($manifest['component_name'] ?? ''),
        ];

        foreach ($expectedMeta as $key => $expectedVal) {
            $colLetter = Coordinate::stringFromColumnIndex((int) $hiddenCols[$key]);
            $actualVal = trim((string) $sheet->getCell("{$colLetter}2")->getValue());
            if ($actualVal !== $expectedVal) {
                throw ValidationException::withMessages([
                    'file' => ['بيانات التعريف المخفية في الملف غير متطابقة أو تم تعديلها.'],
                ]);
            }
        }

        // Verify all student rows exist and locked identity cells were not tampered with
        $missingRows = [];
        $tamperedRows = [];
        $identityFields = $this->identityFieldsForManifest($sheet, $manifest);

        $studentIdColLetter = Coordinate::stringFromColumnIndex((int) $hiddenCols['student_id']);

        foreach ($manifest['rows'] as $expectedRowNum => $rowMeta) {
            $rowNum = (int) $expectedRowNum;
            $actualStudentId = $sheet->getCell("{$studentIdColLetter}{$rowNum}")->getValue();

            if ($actualStudentId === null || $actualStudentId === '' || (int) $actualStudentId !== (int) $rowMeta['student_id']) {
                $missingRows[] = [
                    'row' => $rowNum,
                    'student_id' => $rowMeta['student_id'],
                    'name' => $rowMeta['name'],
                    'identifier' => $rowMeta['identifier'],
                ];

                continue;
            }

            $lockedValues = [];
            foreach ($identityFields as $field => $colLetter) {
                $lockedValues[$field] = (string) ($sheet->getCell("{$colLetter}{$rowNum}")->getValue() ?? '');
            }

            if (! hash_equals($rowMeta['row_hash'], $this->hashRow((int) $rowMeta['student_id'], $lockedValues))) {
                $tamperedRows[] = [
                    'row' => $rowNum,
                    'student_id' => $rowMeta['student_id'],
                    'name' => $rowMeta['name'],
                ];
            }
        }

        if ($missingRows !== []) {
            $names = collect($missingRows)->pluck('name')->implode('، ');
            throw ValidationException::withMessages([
                'file' => ["تم رفض الشيت لوجود صفوف طلاب مفقودة: {$names}"],
                'missing_rows' => $missingRows,
            ]);
        }

        if ($tamperedRows !== []) {
            $names = collect($tamperedRows)->pluck('name')->implode('، ');
            throw ValidationException::withMessages([
                'file' => ["تم رفض الشيت بسبب تعديل بيانات غير قابلة للتعديل للصفوف: {$names}"],
                'tampered_rows' => $tamperedRows,
            ]);
        }

        // Load existing DB marks for comparison
        $studentIds = collect($manifest['rows'])->pluck('student_id')->unique()->values()->all();
        $gsIds = collect($manifest['editable_columns'])->pluck('grade_subject_id')->unique()->values()->all();

        $existingMarksMap = Marks::whereIn('student_id', $studentIds)
            ->whereIn('grade_subject_id', $gsIds)
            ->where('academic_year', $manifest['academic_year'])
            ->where('round', $manifest['round'])
            ->get()
            ->keyBy(fn (Marks $m) => $m->student_id.'|'.$m->grade_subject_id.'|'.$m->component_id.'|'.GradingComponentService::normalizeSemester($m->semester));

        $issues = [];
        $blanks = [];
        $conflicts = [];
        $entries = [];

        foreach ($manifest['rows'] as $rowNumKey => $rowMeta) {
            $rowNum = (int) $rowNumKey;
            $studentId = (int) $rowMeta['student_id'];

            foreach ($manifest['editable_columns'] as $col) {
                $coord = $col['col_letter'].$rowNum;
                $rawValue = $sheet->getCell($coord)->getValue();
                $cellKey = "{$studentId}|{$col['grade_subject_id']}|{$col['component_id']}|{$col['semester']}";
                $existingMark = $existingMarksMap->get($cellKey);
                $existingVal = $existingMark?->marks !== null ? (float) $existingMark->marks : null;

                if ($rawValue === null || trim((string) $rawValue) === '') {
                    $blanks[] = [
                        'row' => $rowNum,
                        'cell' => $coord,
                        'student_id' => $studentId,
                        'student_name' => $rowMeta['name'],
                        'identifier' => $rowMeta['identifier'],
                        'grade_subject_id' => $col['grade_subject_id'],
                        'subject_name' => $col['subject_name'],
                        'component_id' => $col['component_id'],
                        'component_name' => $col['component_name'],
                        'semester' => $col['semester'],
                        'existing_marks' => $existingVal,
                    ];

                    continue;
                }

                $rawStr = trim((string) $rawValue);
                if (str_starts_with($rawStr, '=')) {
                    $issues[] = [
                        'row' => $rowNum,
                        'cell' => $coord,
                        'student_id' => $studentId,
                        'student_name' => $rowMeta['name'],
                        'identifier' => $rowMeta['identifier'],
                        'subject_name' => $col['subject_name'],
                        'component_name' => $col['component_name'],
                        'semester' => $col['semester'],
                        'value' => $rawStr,
                        'max_marks' => $col['max_marks'],
                        'error' => 'لا يُسمح بإدخال معادلات داخل خانات الدرجات.',
                    ];

                    continue;
                }

                $normalized = str_replace('٫', '.', (string) NormalizeArabicNumbers::toEnglishNumerals($rawStr));
                if (! is_numeric($normalized)) {
                    $issues[] = [
                        'row' => $rowNum,
                        'cell' => $coord,
                        'student_id' => $studentId,
                        'student_name' => $rowMeta['name'],
                        'identifier' => $rowMeta['identifier'],
                        'subject_name' => $col['subject_name'],
                        'component_name' => $col['component_name'],
                        'semester' => $col['semester'],
                        'value' => $rawStr,
                        'max_marks' => $col['max_marks'],
                        'error' => 'القيمة المدخلة يجب أن تكون رقماً صالحاً.',
                    ];

                    continue;
                }

                $numericVal = round((float) $normalized, 1);
                $maxMarks = (float) $col['max_marks'];

                if ($numericVal < 0) {
                    $issues[] = [
                        'row' => $rowNum,
                        'cell' => $coord,
                        'student_id' => $studentId,
                        'student_name' => $rowMeta['name'],
                        'identifier' => $rowMeta['identifier'],
                        'subject_name' => $col['subject_name'],
                        'component_name' => $col['component_name'],
                        'semester' => $col['semester'],
                        'value' => $rawStr,
                        'max_marks' => $maxMarks,
                        'error' => 'الدرجة لا يمكن أن تكون أقل من صفر.',
                    ];

                    continue;
                }

                if ($numericVal > $maxMarks) {
                    $issues[] = [
                        'row' => $rowNum,
                        'cell' => $coord,
                        'student_id' => $studentId,
                        'student_name' => $rowMeta['name'],
                        'identifier' => $rowMeta['identifier'],
                        'subject_name' => $col['subject_name'],
                        'component_name' => $col['component_name'],
                        'semester' => $col['semester'],
                        'value' => $rawStr,
                        'max_marks' => $maxMarks,
                        'error' => "الدرجة تتجاوز الحد الأقصى للمكون ({$maxMarks}).",
                    ];

                    continue;
                }

                if ($existingVal !== null && abs($existingVal - $numericVal) > 0.001) {
                    $conflicts[] = [
                        'key' => $cellKey,
                        'row' => $rowNum,
                        'cell' => $coord,
                        'student_id' => $studentId,
                        'student_name' => $rowMeta['name'],
                        'identifier' => $rowMeta['identifier'],
                        'grade_subject_id' => $col['grade_subject_id'],
                        'subject_name' => $col['subject_name'],
                        'component_id' => $col['component_id'],
                        'component_name' => $col['component_name'],
                        'semester' => $col['semester'],
                        'existing_marks' => $existingVal,
                        'uploaded_marks' => $numericVal,
                    ];

                    continue;
                }

                $entries[$cellKey] = [
                    'student_id' => $studentId,
                    'grade_subject_id' => (int) $col['grade_subject_id'],
                    'component_id' => (string) $col['component_id'],
                    'semester' => (string) $col['semester'],
                    'marks' => $numericVal,
                ];
            }
        }

        // Group issue rows so UI highlights only rows with issues
        $issueRows = collect($issues)
            ->groupBy('row')
            ->map(function (Collection $rowIssues, $rowNum) {
                $first = $rowIssues->first();

                return [
                    'row' => (int) $rowNum,
                    'student_id' => $first['student_id'],
                    'student_name' => $first['student_name'],
                    'identifier' => $first['identifier'],
                    'issues' => $rowIssues->values()->all(),
                ];
            })
            ->values()
            ->all();

        $importToken = Str::uuid()->toString();
        Cache::put($this->cacheKey($userId, $importToken), [
            'meta' => [
                'academic_year' => $manifest['academic_year'],
                'grade' => $manifest['grade'],
                'language' => $manifest['language'],
                'semester' => $manifest['semester'],
                'component_name' => $manifest['component_name'],
                'round' => $manifest['round'],
            ],
            'has_issues' => $issues !== [],
            'blanks_count' => count($blanks),
            'conflicts' => collect($conflicts)->keyBy('key')->all(),
            'entries' => $entries,
        ], now()->addMinutes(30));

        return [
            'import_token' => $importToken,
            'meta' => [
                'academic_year' => $manifest['academic_year'],
                'grade' => $manifest['grade'],
                'grade_name' => Grade::where('grade', $manifest['grade'])->value('name'),
                'language' => $manifest['language'],
                'semester' => $manifest['semester'],
                'component_name' => $manifest['component_name'],
                'round' => $manifest['round'],
            ],
            'summary' => [
                'total_students' => count($manifest['rows']),
                'ready_count' => count($entries),
                'issues_count' => count($issues),
                'issue_rows_count' => count($issueRows),
                'blanks_count' => count($blanks),
                'conflicts_count' => count($conflicts),
            ],
            'can_confirm' => $issues === [],
            'issue_rows' => $issueRows,
            'blanks' => $blanks,
            'conflicts' => $conflicts,
        ];
    }

    /**
     * @param  array<string, string>  $conflictResolutions  map of conflictKey => 'system'|'sheet'
     *
     * @throws ValidationException
     */
    public function confirmImport(
        string $importToken,
        int $userId,
        bool $allowBlanks = false,
        array $conflictResolutions = []
    ): array {
        $cacheKey = $this->cacheKey($userId, $importToken);
        $payload = Cache::get($cacheKey);

        if (! $payload) {
            throw ValidationException::withMessages([
                'import_token' => ['انتهت صلاحية جلسة الاستيراد أو الرمز غير صالح. يرجى إعادة رفع الملف.'],
            ]);
        }

        if ($payload['has_issues']) {
            throw ValidationException::withMessages([
                'import_token' => ['لا يمكن حفظ الملف لوجود أخطاء في الدرجات. يرجى تصحيحها وإعادة الرفع.'],
            ]);
        }

        if ($payload['blanks_count'] > 0 && ! $allowBlanks) {
            throw ValidationException::withMessages([
                'allow_blanks' => ['توجد خانات درجات فارغة. يرجى تأكيد المتابعة لتركها كما هي.'],
            ]);
        }

        $entriesToSave = $payload['entries'];

        foreach ($payload['conflicts'] as $conflictKey => $conflict) {
            $choice = $conflictResolutions[$conflictKey] ?? null;
            if (! in_array($choice, ['system', 'sheet'], true)) {
                throw ValidationException::withMessages([
                    'conflict_resolutions' => ["يرجى تحديد اختيار للدرجة المتعارضة ({$conflict['student_name']} — {$conflict['subject_name']} — {$conflict['component_name']})."],
                ]);
            }

            if ($choice === 'sheet') {
                $entriesToSave[$conflictKey] = [
                    'student_id' => (int) $conflict['student_id'],
                    'grade_subject_id' => (int) $conflict['grade_subject_id'],
                    'component_id' => (string) $conflict['component_id'],
                    'semester' => (string) $conflict['semester'],
                    'marks' => (float) $conflict['uploaded_marks'],
                ];
            }
        }

        $academicYear = $payload['meta']['academic_year'];
        $round = $payload['meta']['round'];

        // Preload grade subjects & students to enforce exact UI mark-recording validation rules
        $gradeSubjects = GradeSubject::with('grade')
            ->whereIn('id', collect($entriesToSave)->pluck('grade_subject_id')->unique()->all())
            ->get()
            ->keyBy('id');

        $students = Student::whereIn('id', collect($entriesToSave)->pluck('student_id')->unique()->all())
            ->get()
            ->keyBy('id');

        $savedCount = 0;

        DB::transaction(function () use ($entriesToSave, $gradeSubjects, $students, $academicYear, $round, &$savedCount) {
            foreach ($entriesToSave as $entry) {
                $student = $students->get($entry['student_id']);
                $gs = $gradeSubjects->get($entry['grade_subject_id']);

                if (! $student || ! $gs) {
                    throw ValidationException::withMessages([
                        'entries' => ['بيانات الطالب أو المادة غير صالحة.'],
                    ]);
                }

                $component = $gs->component($entry['component_id']);
                if (! $component) {
                    throw ValidationException::withMessages([
                        'entries' => ["المكون ({$entry['component_id']}) غير موجود للمادة."],
                    ]);
                }

                if ($entry['marks'] < 0 || $entry['marks'] > (float) ($component['marks'] ?? 0)) {
                    throw ValidationException::withMessages([
                        'entries' => ["الدرجة ({$entry['marks']}) خارج النطاق المسموح للمكون ({$component['name']})."],
                    ]);
                }

                $expectedGrade = $gs->grade?->grade ?? $gs->grade_id;
                if ((int) $student->grade !== (int) $expectedGrade || $student->language !== $gs->language) {
                    throw ValidationException::withMessages([
                        'entries' => ['المادة غير متاحة لهذا الطالب.'],
                    ]);
                }

                Marks::updateOrCreate(
                    [
                        'student_id' => $student->id,
                        'grade_subject_id' => $gs->id,
                        'component_id' => $entry['component_id'],
                        'semester' => $entry['semester'],
                        'academic_year' => $academicYear,
                        'round' => $round,
                    ],
                    [
                        'marks' => $entry['marks'],
                    ]
                );

                $savedCount++;
            }
        });

        Cache::forget($cacheKey);

        return [
            'message' => 'تم حفظ الدرجات بنجاح',
            'saved_count' => $savedCount,
            'skipped_blanks' => $payload['blanks_count'],
        ];
    }

    private function buildExportPlan(array $params): array
    {
        $academicYear = $params['academic_year'] ?? AcademicYear::activeCached()?->name;
        $grade = (int) $params['grade'];
        $language = (string) $params['language'];
        $classroomId = isset($params['classroom_id']) && $params['classroom_id'] !== '' ? (int) $params['classroom_id'] : null;
        $rawSemester = (string) ($params['semester'] ?? 'both');
        $semester = $rawSemester === 'both' ? 'both' : GradingComponentService::normalizeSemester($rawSemester);
        $componentName = isset($params['component_name']) && trim((string) $params['component_name']) !== ''
            ? trim((string) $params['component_name'])
            : null;
        $round = (string) ($params['round'] ?? 'first');
        $gradeSubjectIds = collect($params['grade_subject_ids'] ?? [])
            ->map(fn ($id) => (int) $id)
            ->filter(fn (int $id) => $id > 0)
            ->unique()
            ->values()
            ->all();

        $gradeSubjects = GradeSubject::with(['subject', 'grade'])
            ->whereHas('grade', fn ($q) => $q->where('grade', $grade))
            ->where('language', $language)
            ->when($gradeSubjectIds !== [], fn ($q) => $q->whereIn('id', $gradeSubjectIds))
            ->when($semester !== 'both', function ($q) use ($semester) {
                $q->whereIn('semester', array_merge(
                    GradingComponentService::semesterQueryValues($semester),
                    ['طوال العام']
                ));
            })
            ->orderByDesc('added_to_total')
            ->orderBy('id')
            ->get();

        $subjectEntries = $gradeSubjects->map(function (GradeSubject $gs) use ($semester, $componentName) {
            $gsSemester = GradingComponentService::normalizeSemester((string) $gs->semester);
            $components = collect($gs->components ?? [])->map(function (array $comp) use ($gsSemester) {
                $compSemester = GradingComponentService::inferComponentSemester($gsSemester, $comp);

                return array_merge($comp, ['_semester' => $compSemester]);
            });

            if ($semester !== 'both') {
                $components = $components->filter(fn ($c) => $c['_semester'] === $semester);
            }

            if ($componentName !== null) {
                $components = $components->filter(function ($c) use ($componentName) {
                    $fullName = trim((string) ($c['name'] ?? ''));
                    $baseName = preg_replace('/\s*-\s*(الأول|الاول|الثاني)$/', '', $fullName) ?: $fullName;

                    return $fullName === $componentName || $baseName === $componentName;
                });
            }

            $components = $components->values();
            if ($components->isEmpty()) {
                return null;
            }

            return [
                'gs' => $gs,
                'components' => $components,
            ];
        })->filter()->values();

        if ($subjectEntries->isEmpty()) {
            throw ValidationException::withMessages([
                'grade' => ['لا توجد مواد أو مكونات مطابقة لمعايير البحث المحددة.'],
            ]);
        }

        $students = Student::with(['classroom', 'parents'])
            ->where('grade', $grade)
            ->where('language', $language)
            ->where(fn ($q) => $q->whereNull('withdrawn')->orWhere('withdrawn', false))
            ->where(fn ($q) => $q->where('status', '!=', 'متخرج')->orWhereNull('status'))
            ->when($classroomId, fn ($q) => $q->where('classroom_id', $classroomId))
            ->get();

        if ($students->isEmpty()) {
            throw ValidationException::withMessages([
                'students' => ['لا يوجد طلاب مطابقون لمعايير البحث المحددة.'],
            ]);
        }

        $includesFinalExam = $subjectEntries->contains(
            fn ($entry) => $entry['components']->contains(fn ($c) => (bool) ($c['is_final_exam'] ?? false))
        );

        $studentIds = $students->pluck('id');
        $seatNumbers = $includesFinalExam
            ? StudentSeatAssignment::whereIn('student_id', $studentIds)
                ->where('academic_year', $academicYear)
                ->when($semester !== 'both', fn ($q) => $q->where('semester', $semester))
                ->pluck('assigned_number', 'student_id')
            : collect();

        $secretS1 = collect();
        $secretS2 = collect();
        if ($includesFinalExam) {
            if ($semester === 'both') {
                // Fetch both semesters' secrets for students
                $secrets = StudentSecretAssignment::whereIn('student_id', $studentIds)
                    ->where('academic_year', $academicYear)
                    ->whereIn('semester', [Semester::First->value, Semester::Second->value])
                    ->get();
            } else {
                // Fetch only the specific semester's secret
                $secrets = StudentSecretAssignment::whereIn('student_id', $studentIds)
                    ->where('academic_year', $academicYear)
                    ->where('semester', $semester)
                    ->get();
            }

            $secretS1 = $secrets->filter(fn ($s) => GradingComponentService::normalizeSemester($s->semester->value) === 'الأول')
                ->pluck('assigned_number', 'student_id');
            $secretS2 = $secrets->filter(fn ($s) => GradingComponentService::normalizeSemester($s->semester->value) === 'الثاني')
                ->pluck('assigned_number', 'student_id');
        }

        $sortedStudents = $students->sortBy(function (Student $s) use ($includesFinalExam, $seatNumbers) {
            $sortKey = $includesFinalExam
                ? ($seatNumbers->get($s->id) ?? $s->reg_number ?? PHP_INT_MAX)
                : ($s->reg_number ?? PHP_INT_MAX);

            return [(string) $sortKey, $s->full_name];
        })->values();

        $studentRows = $sortedStudents->map(function (Student $s, int $index) use ($includesFinalExam, $semester, $seatNumbers, $secretS1, $secretS2) {
            $regFallback = $s->reg_number ?: (string) $s->id;

            $row = [
                'student_id' => $s->id,
                'serial' => $index + 1,
                'name' => $s->full_name,
                'religion' => $s->religion ?? '—',
            ];

            if ($includesFinalExam) {
                $seat = $seatNumbers->get($s->id) ?: $regFallback;
                $row['seat_or_reg'] = $seat;

                if ($semester === 'both') {
                    $row['secret_s1'] = $secretS1->get($s->id) ?: $regFallback;
                    $row['secret_s2'] = $secretS2->get($s->id) ?: $regFallback;
                } else {
                    $secretMap = $semester === 'الأول' ? $secretS1 : $secretS2;
                    $row['secret'] = $secretMap->get($s->id) ?: $regFallback;
                }

                $row['primary_identifier'] = (string) $seat;
            } else {
                $row['reg_number'] = $regFallback;
                $row['primary_identifier'] = (string) $regFallback;
            }

            return $row;
        })->all();

        // Build column schema dynamically
        $visibleColumns = [
            ['kind' => 'identity', 'field' => 'serial', 'label' => 'م', 'width' => 7],
            ['kind' => 'identity', 'field' => 'name', 'label' => 'الأسم', 'width' => 28],
            ['kind' => 'identity', 'field' => 'religion', 'label' => 'الديانة', 'width' => 11],
        ];

        if ($includesFinalExam) {
            $visibleColumns[] = ['kind' => 'identity', 'field' => 'seat_or_reg', 'label' => 'رقم الجلوس', 'width' => 13];
            if ($semester === 'both') {
                $visibleColumns[] = ['kind' => 'identity', 'field' => 'secret_s1', 'label' => 'السرى (نصف عام)', 'width' => 15];
                $visibleColumns[] = ['kind' => 'identity', 'field' => 'secret_s2', 'label' => 'السرى (آخر العام)', 'width' => 15];
            } else {
                $visibleColumns[] = ['kind' => 'identity', 'field' => 'secret', 'label' => 'السرى', 'width' => 13];
            }
        } else {
            $visibleColumns[] = ['kind' => 'identity', 'field' => 'reg_number', 'label' => 'رقم القيد', 'width' => 14];
        }

        $subjectSpans = [];
        $termSpans = [];
        $grandTotalSourceColIndices = [];
        $grandTotalMaxMarks = 0.0;

        $totalEntries = $subjectEntries->filter(fn ($e) => (bool) $e['gs']->added_to_total)->values();
        $nonTotalEntries = $subjectEntries->reject(fn ($e) => (bool) $e['gs']->added_to_total)->values();

        $appendSubjectColumns = function (array $entry, bool $collectForGrandTotal) use (
            &$visibleColumns,
            &$subjectSpans,
            &$termSpans,
            &$grandTotalSourceColIndices,
            &$grandTotalMaxMarks,
            $semester
        ) {
            /** @var GradeSubject $gs */
            $gs = $entry['gs'];
            /** @var Collection $components */
            $components = $entry['components'];
            $subjectName = $gs->subject?->name ?? 'مادة';
            $useMedian = (bool) ($gs->use_monthly_median ?? false);
            $componentService = app(GradingComponentService::class);

            $subjectStartCol = count($visibleColumns) + 1;

            if ($semester === 'both') {
                $s1Components = $components->filter(fn ($c) => $c['_semester'] === 'الأول')->values();
                $s2Components = $components->filter(fn ($c) => $c['_semester'] === 'الثاني')->values();

                $termResultCols = [];
                $subjectMax = 0.0;

                foreach ([['label' => 'نصف عام', 'sem' => 'الأول', 'list' => $s1Components], ['label' => 'أخر العام', 'sem' => 'الثاني', 'list' => $s2Components]] as $termBlock) {
                    if ($termBlock['list']->isEmpty()) {
                        continue;
                    }

                    $termStartCol = count($visibleColumns) + 1;
                    $compIndices = [];
                    $monthlyIndices = [];
                    $nonMonthlyIndices = [];

                    foreach ($termBlock['list'] as $comp) {
                        $visibleColumns[] = [
                            'kind' => 'component',
                            'grade_subject_id' => $gs->id,
                            'subject_name' => $subjectName,
                            'component_id' => (string) $comp['id'],
                            'label' => (string) $comp['name'],
                            'sub_label' => (float) $comp['marks'],
                            'max_marks' => (float) $comp['marks'],
                            'semester' => $termBlock['sem'],
                            'width' => 11,
                        ];
                        $colIdx = count($visibleColumns);
                        $compIndices[] = $colIdx;
                        if ($comp['is_monthly_exam'] ?? false) {
                            $monthlyIndices[] = $colIdx;
                        } else {
                            $nonMonthlyIndices[] = $colIdx;
                        }
                    }

                    $termMax = (float) $componentService->totalMarks($termBlock['list']->all(), $useMedian, $termBlock['sem']);
                    $subjectMax += $termMax;

                    if (count($compIndices) > 1 || ($useMedian && count($monthlyIndices) > 0)) {
                        $visibleColumns[] = [
                            'kind' => 'term_total',
                            'label' => 'درجة',
                            'sub_label' => $termMax,
                            'max_marks' => $termMax,
                            'component_col_indices' => $compIndices,
                            'monthly_col_indices' => $monthlyIndices,
                            'non_monthly_col_indices' => $nonMonthlyIndices,
                            'use_monthly_median' => $useMedian,
                            'width' => 11,
                        ];
                        $termResultCols[] = count($visibleColumns);
                    } else {
                        $termResultCols[] = $compIndices[0];
                    }

                    $termSpans[] = [
                        'start_col' => $termStartCol,
                        'end_col' => count($visibleColumns),
                        'label' => $termBlock['label'],
                    ];
                }

                // درجة فعلية + التقدير
                $finalTotalColIdx = count($visibleColumns) + 1;
                $visibleColumns[] = [
                    'kind' => 'subject_total',
                    'label' => 'درجة فعلية',
                    'sub_label' => $subjectMax,
                    'max_marks' => $subjectMax,
                    'source_col_indices' => $termResultCols,
                    'width' => 12,
                ];

                $termSpans[] = [
                    'start_col' => $finalTotalColIdx,
                    'end_col' => $finalTotalColIdx,
                    'label' => 'درجة فعلية',
                ];

                $gradeLabelColIdx = count($visibleColumns) + 1;
                $visibleColumns[] = [
                    'kind' => 'grade_label',
                    'label' => 'التقدير',
                    'sub_label' => '',
                    'total_col_index' => $finalTotalColIdx,
                    'max_marks' => $subjectMax,
                    'width' => 12,
                ];

                $termSpans[] = [
                    'start_col' => $gradeLabelColIdx,
                    'end_col' => $gradeLabelColIdx,
                    'label' => 'التقدير',
                ];

                if ($collectForGrandTotal) {
                    $grandTotalSourceColIndices[] = $finalTotalColIdx;
                    $grandTotalMaxMarks += $subjectMax;
                }
            } else {
                // Single semester mode
                $termStartCol = count($visibleColumns) + 1;
                $compIndices = [];
                $monthlyIndices = [];
                $nonMonthlyIndices = [];

                foreach ($components as $comp) {
                    $visibleColumns[] = [
                        'kind' => 'component',
                        'grade_subject_id' => $gs->id,
                        'subject_name' => $subjectName,
                        'component_id' => (string) $comp['id'],
                        'label' => (string) $comp['name'],
                        'sub_label' => (float) $comp['marks'],
                        'max_marks' => (float) $comp['marks'],
                        'semester' => $semester,
                        'width' => 12,
                    ];
                    $colIdx = count($visibleColumns);
                    $compIndices[] = $colIdx;
                    if ($comp['is_monthly_exam'] ?? false) {
                        $monthlyIndices[] = $colIdx;
                    } else {
                        $nonMonthlyIndices[] = $colIdx;
                    }
                }

                $termMax = (float) $componentService->totalMarks($components->all(), $useMedian, $semester);

                if (count($compIndices) > 1 || ($useMedian && count($monthlyIndices) > 0)) {
                    $visibleColumns[] = [
                        'kind' => 'term_total',
                        'label' => 'درجة',
                        'sub_label' => $termMax,
                        'max_marks' => $termMax,
                        'component_col_indices' => $compIndices,
                        'monthly_col_indices' => $monthlyIndices,
                        'non_monthly_col_indices' => $nonMonthlyIndices,
                        'use_monthly_median' => $useMedian,
                        'width' => 11,
                    ];
                    $totalColIdx = count($visibleColumns);
                } else {
                    $totalColIdx = $compIndices[0];
                }

                $visibleColumns[] = [
                    'kind' => 'grade_label',
                    'label' => 'التقدير',
                    'sub_label' => '',
                    'total_col_index' => $totalColIdx,
                    'max_marks' => $termMax,
                    'width' => 12,
                ];

                $termSpans[] = [
                    'start_col' => $termStartCol,
                    'end_col' => count($visibleColumns),
                    'label' => $semester === 'الأول' ? 'نصف عام' : 'أخر العام',
                ];

                if ($collectForGrandTotal) {
                    $grandTotalSourceColIndices[] = $totalColIdx;
                    $grandTotalMaxMarks += $termMax;
                }
            }

            $subjectSpans[] = [
                'start_col' => $subjectStartCol,
                'end_col' => count($visibleColumns),
                'label' => $subjectName,
            ];
        };

        foreach ($totalEntries as $entry) {
            $appendSubjectColumns($entry, true);
        }

        if ($totalEntries->isNotEmpty() && $grandTotalSourceColIndices !== []) {
            $visibleColumns[] = [
                'kind' => 'grand_total',
                'label' => 'المجموع',
                'max_marks' => $grandTotalMaxMarks,
                'source_col_indices' => $grandTotalSourceColIndices,
                'width' => 13,
            ];
        }

        foreach ($nonTotalEntries as $entry) {
            $appendSubjectColumns($entry, false);
        }

        // Hidden metadata columns after visible columns
        $hiddenStart = count($visibleColumns) + 1;
        $hiddenColumns = [
            'student_id' => $hiddenStart,
            'grade' => $hiddenStart + 1,
            'semester' => $hiddenStart + 2,
            'academic_year' => $hiddenStart + 3,
            'language' => $hiddenStart + 4,
            'round' => $hiddenStart + 5,
            'component_name' => $hiddenStart + 6,
        ];

        return [
            'academic_year' => $academicYear,
            'grade' => $grade,
            'grade_name' => Grade::where('grade', $grade)->value('name') ?? (string) $grade,
            'language' => $language,
            'classroom_id' => $classroomId,
            'semester' => $semester,
            'component_name' => $componentName,
            'round' => $round,
            'includes_final_exam' => $includesFinalExam,
            'visible_columns' => $visibleColumns,
            'subject_spans' => $subjectSpans,
            'term_spans' => $termSpans,
            'hidden_columns' => $hiddenColumns,
            'students' => $studentRows,
        ];
    }

    private function buildTermTotalFormula(
        array $componentColIndices,
        array $monthlyColIndices,
        array $nonMonthlyColIndices,
        bool $useMonthlyMedian,
        int $rowNum
    ): string {
        $allRefs = array_map(fn (int $c) => Coordinate::stringFromColumnIndex($c).$rowNum, $componentColIndices);
        $allRefList = implode(',', $allRefs);

        if (! $useMonthlyMedian || $monthlyColIndices === []) {
            return "=IF(COUNT({$allRefList})=0,\"\",SUM({$allRefList}))";
        }

        $monthlyRefs = array_map(fn (int $c) => Coordinate::stringFromColumnIndex($c).$rowNum, $monthlyColIndices);
        $monthlyList = implode(',', $monthlyRefs);
        $monthlyCount = count($monthlyRefs);

        if ($nonMonthlyColIndices === []) {
            return "=IF(COUNT({$monthlyList})=0,\"\",SUM({$monthlyList})/{$monthlyCount})";
        }

        $nonMonthlyRefs = array_map(fn (int $c) => Coordinate::stringFromColumnIndex($c).$rowNum, $nonMonthlyColIndices);
        $nonMonthlyList = implode(',', $nonMonthlyRefs);

        return "=IF(COUNT({$allRefList})=0,\"\",SUM({$nonMonthlyList})+IF(COUNT({$monthlyList})=0,0,SUM({$monthlyList})/{$monthlyCount}))";
    }

    private function styleSheet(
        Worksheet $sheet,
        array $visibleColumns,
        int $totalVisibleCols,
        int $dataStartRow,
        int $mainTableEndRow,
        int $footerStartRow,
        int $footerEndRow,
        bool $hasStudents
    ): void {
        $lastColLetter = Coordinate::stringFromColumnIndex($totalVisibleCols);
        $tableBorderStyle = [
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_CENTER,
                'vertical' => Alignment::VERTICAL_CENTER,
                'wrapText' => true,
            ],
            'borders' => [
                'allBorders' => [
                    'borderStyle' => Border::BORDER_THIN,
                    'color' => ['argb' => 'FF000000'],
                ],
                'outline' => [
                    'borderStyle' => Border::BORDER_MEDIUM,
                    'color' => ['argb' => 'FF000000'],
                ],
            ],
        ];

        $sheet->getStyle("A1:{$lastColLetter}{$mainTableEndRow}")->applyFromArray($tableBorderStyle);

        // Title rows
        $sheet->getStyle("A1:{$lastColLetter}2")->applyFromArray([
            'font' => ['bold' => true, 'size' => 11],
            'fill' => [
                'fillType' => Fill::FILL_SOLID,
                'startColor' => ['argb' => 'FFE2E8F0'],
            ],
        ]);

        // Header rows 3..6
        $sheet->getStyle("A3:{$lastColLetter}6")->applyFromArray([
            'font' => ['bold' => true, 'size' => 10],
            'fill' => [
                'fillType' => Fill::FILL_SOLID,
                'startColor' => ['argb' => 'FFF1F5F9'],
            ],
        ]);

        // Tint and explicitly protect locked data cells so unlocked editable cells stand out clearly
        if ($hasStudents && $mainTableEndRow >= $dataStartRow) {
            foreach ($visibleColumns as $idx => $col) {
                if ($col['kind'] === 'component') {
                    continue;
                }
                $colLetter = Coordinate::stringFromColumnIndex($idx + 1);
                $sheet->getStyle("{$colLetter}{$dataStartRow}:{$colLetter}{$mainTableEndRow}")->applyFromArray([
                    'fill' => [
                        'fillType' => Fill::FILL_SOLID,
                        'startColor' => ['argb' => 'FFF8FAFC'],
                    ],
                ]);
                $sheet->getStyle("{$colLetter}{$dataStartRow}:{$colLetter}{$mainTableEndRow}")
                    ->getProtection()
                    ->setLocked(Protection::PROTECTION_PROTECTED);
            }
        }

        $sheet->getStyle("A{$footerStartRow}:{$lastColLetter}{$footerEndRow}")->applyFromArray($tableBorderStyle);
        $sheet->getStyle("B{$footerStartRow}:B{$footerEndRow}")->applyFromArray([
            'font' => ['bold' => true, 'size' => 10],
        ]);

        $sheet->getRowDimension(1)->setRowHeight(24);
        $sheet->getRowDimension(2)->setRowHeight(24);
        $sheet->getRowDimension(3)->setRowHeight(24);
        $sheet->getRowDimension(4)->setRowHeight(22);
        $sheet->getRowDimension(5)->setRowHeight(24);
        $sheet->getRowDimension(6)->setRowHeight(20);
        for ($r = $footerStartRow; $r <= $footerEndRow; $r++) {
            $sheet->getRowDimension($r)->setRowHeight(20);
        }
    }

    private function writeManifestSheet(Spreadsheet $spreadsheet, array $manifest, string $lockPassword): void
    {
        $json = json_encode($manifest, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        $encoded = base64_encode(gzcompress($json, 6));
        $signature = hash_hmac('sha256', $json, $this->hmacKey());

        $manifestSheet = $spreadsheet->createSheet();
        $manifestSheet->setTitle(self::MANIFEST_SHEET_NAME);
        $manifestSheet->setSheetState(Worksheet::SHEETSTATE_VERYHIDDEN);

        $chunks = str_split($encoded, self::MANIFEST_CHUNK_LEN);
        foreach ($chunks as $idx => $chunk) {
            $row = $idx + 1;
            $manifestSheet->setCellValue("A{$row}", $chunk);
        }
        $manifestSheet->setCellValue('B1', $signature);
        $manifestSheet->setCellValue('B2', count($chunks));

        $this->applyWorksheetProtection($manifestSheet, $lockPassword);
    }

    private function applyWorksheetProtection(Worksheet $sheet, string $lockPassword): void
    {
        $protection = $sheet->getProtection();
        $protection->setAlgorithm(WorksheetProtection::ALGORITHM_SHA_512);
        $protection->setSpinCount(100000);
        $protection->setPassword($lockPassword);
        $protection->setSheet(true);
        $protection->setObjects(true);
        $protection->setScenarios(true);
        $protection->setFormatCells(true);
        $protection->setFormatColumns(true);
        $protection->setFormatRows(true);
        $protection->setInsertColumns(true);
        $protection->setInsertRows(true);
        $protection->setInsertHyperlinks(true);
        $protection->setDeleteColumns(true);
        $protection->setDeleteRows(true);
        $protection->setSort(true);
        $protection->setAutoFilter(true);
        $protection->setPivotTables(true);
        $protection->setSelectLockedCells(true);
        $protection->setSelectUnlockedCells(false);
    }

    /**
     * @throws ValidationException
     */
    private function readAndVerifyManifest(Spreadsheet $spreadsheet): array
    {
        $manifestSheet = $spreadsheet->getSheetByName(self::MANIFEST_SHEET_NAME);
        if (! $manifestSheet) {
            throw ValidationException::withMessages([
                'file' => ['هذا الملف غير صادر من النظام أو يفتقد إلى بيانات التحقق.'],
            ]);
        }

        $signature = (string) $manifestSheet->getCell('B1')->getValue();
        $chunkCount = (int) $manifestSheet->getCell('B2')->getValue();

        if ($signature === '' || $chunkCount < 1) {
            throw ValidationException::withMessages([
                'file' => ['بيانات التحقق داخل الملف تالفة أو غير مكتملة.'],
            ]);
        }

        $encoded = '';
        for ($i = 1; $i <= $chunkCount; $i++) {
            $encoded .= (string) $manifestSheet->getCell("A{$i}")->getValue();
        }

        $decoded = base64_decode($encoded, true);
        $json = $decoded !== false ? @gzuncompress($decoded) : false;

        if ($json === false) {
            throw ValidationException::withMessages([
                'file' => ['تعذر فك تشفير بيانات التحقق داخل الملف.'],
            ]);
        }

        $expectedSignature = hash_hmac('sha256', $json, $this->hmacKey());
        if (! hash_equals($expectedSignature, $signature)) {
            throw ValidationException::withMessages([
                'file' => ['فشل التحقق من التوقيع الرقمي للملف؛ يبدو أنه تم العبث به خارج النظام.'],
            ]);
        }

        $manifest = json_decode($json, true);
        if (! is_array($manifest) || ! isset($manifest['rows'], $manifest['editable_columns'], $manifest['hidden_cols'])) {
            throw ValidationException::withMessages([
                'file' => ['هيكل بيانات التحقق غير صالح.'],
            ]);
        }

        return $manifest;
    }

    private function identityFieldsForManifest(Worksheet $sheet, array $manifest): array
    {
        $firstHiddenCol = min($manifest['hidden_cols']);
        $fields = [];

        $labelToField = [
            'م' => 'serial',
            'الأسم' => 'name',
            'الديانة' => 'religion',
            'رقم الجلوس' => 'seat_or_reg',
            'السرى (نصف عام)' => 'secret_s1',
            'السرى (آخر العام)' => 'secret_s2',
            'السرى' => 'secret',
            'رقم القيد' => 'reg_number',
        ];

        $headerRow = max(1, ((int) ($manifest['data_start_row'] ?? self::DATA_START_ROW)) - 4);
        for ($c = 1; $c < $firstHiddenCol; $c++) {
            $letter = Coordinate::stringFromColumnIndex($c);
            $header = trim((string) $sheet->getCell("{$letter}{$headerRow}")->getValue());
            if (isset($labelToField[$header])) {
                $fields[$labelToField[$header]] = $letter;
            }
        }

        return $fields;
    }

    private function hashRow(int $studentId, array $lockedValues): string
    {
        ksort($lockedValues);
        $payload = json_encode(['student_id' => $studentId, 'values' => $lockedValues], JSON_UNESCAPED_UNICODE);

        return hash_hmac('sha256', $payload, $this->hmacKey());
    }

    private function sheetLockPassword(): string
    {
        return substr(hash_hmac('sha256', 'control-sheet-protection', $this->hmacKey()), 0, 24);
    }

    private function hmacKey(): string
    {
        return (string) config('app.key', 'school-system-control-sheet');
    }

    private function cacheKey(int $userId, string $token): string
    {
        return "control_sheet_import:{$userId}:{$token}";
    }

    /**
     * Normalize OOXML protection and worksheet boolean attributes to Excel-native '1'/'0' values.
     */
    private function normalizeExcelXml(string $xlsxPath): void
    {
        $zip = new \ZipArchive;
        if ($zip->open($xlsxPath) !== true) {
            return;
        }

        $this->normalizeXmlEntry($zip, 'xl/styles.xml', function (\DOMDocument $dom): void {
            foreach ($dom->getElementsByTagName('xf') as $xf) {
                if ($xf instanceof \DOMElement) {
                    $this->normalizeBooleanAttribute($xf, 'applyProtection');
                }
            }
            foreach ($dom->getElementsByTagName('protection') as $protection) {
                if ($protection instanceof \DOMElement) {
                    $this->normalizeBooleanAttribute($protection, 'locked');
                    $this->normalizeBooleanAttribute($protection, 'hidden');
                }
            }
        });

        $this->normalizeXmlEntry($zip, 'xl/workbook.xml', function (\DOMDocument $dom): void {
            foreach ($dom->getElementsByTagName('workbookProtection') as $wbProtection) {
                if ($wbProtection instanceof \DOMElement) {
                    $this->normalizeBooleanAttribute($wbProtection, 'lockRevision');
                    $this->normalizeBooleanAttribute($wbProtection, 'lockStructure');
                    $this->normalizeBooleanAttribute($wbProtection, 'lockWindows');
                }
            }
        });

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = $zip->getNameIndex($i);
            if (! is_string($name) || ! preg_match('#^xl/worksheets/sheet\d+\.xml$#', $name)) {
                continue;
            }

            $this->normalizeXmlEntry($zip, $name, function (\DOMDocument $dom): void {
                foreach ($dom->getElementsByTagName('sheetView') as $sheetView) {
                    if ($sheetView instanceof \DOMElement) {
                        $this->normalizeBooleanAttribute($sheetView, 'rightToLeft');
                    }
                }
                foreach ($dom->getElementsByTagName('col') as $col) {
                    if ($col instanceof \DOMElement) {
                        $this->normalizeBooleanAttribute($col, 'hidden');
                        $this->normalizeBooleanAttribute($col, 'customWidth');
                    }
                }
                foreach ($dom->getElementsByTagName('mergeCells') as $mergeCells) {
                    if ($mergeCells instanceof \DOMElement && ! $mergeCells->hasAttribute('count')) {
                        $count = $mergeCells->getElementsByTagName('mergeCell')->length;
                        if ($count > 0) {
                            $mergeCells->setAttribute('count', (string) $count);
                        }
                    }
                }
            });
        }

        $zip->close();
    }

    private function normalizeXmlEntry(\ZipArchive $zip, string $entryName, callable $mutator): void
    {
        $xml = $zip->getFromName($entryName);
        if (! is_string($xml) || $xml === '') {
            return;
        }

        $dom = new \DOMDocument('1.0', 'UTF-8');
        $dom->preserveWhiteSpace = true;
        $dom->formatOutput = false;
        if (! @$dom->loadXML($xml)) {
            return;
        }

        $mutator($dom);
        $updated = $dom->saveXML();
        if (is_string($updated) && $updated !== '') {
            $zip->addFromString($entryName, $updated);
        }
    }

    private function normalizeBooleanAttribute(\DOMElement $element, string $attribute): void
    {
        if (! $element->hasAttribute($attribute)) {
            return;
        }

        $value = strtolower($element->getAttribute($attribute));
        if ($value === 'true') {
            $element->setAttribute($attribute, '1');
        } elseif ($value === 'false') {
            $element->setAttribute($attribute, '0');
        }
    }
}
