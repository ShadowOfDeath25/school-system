<?php

namespace App\Http\Controllers;

use App\Enums\PaymentType;
use App\Exports\ArrearsExport;
use App\Exports\ClassroomRosterExport;
use App\Exports\CoordinationRosterExport;
use Illuminate\Support\Collection;
use App\Exports\ArrearsGroupedExport;
use App\Exports\OverdueInstallmentsExport;
use App\Exports\OverdueInstallmentsGroupedExport;
use App\Exports\BehaviorRegisterExport;
use App\Exports\DailyPaymentsExport;
use App\Exports\DemographicsExport;
use App\Exports\LettersExport;
use App\Exports\RosterExport;
use App\Exports\StudentStatsExport;
use App\Http\Requests\Student\Reports\GenerateArrearsReportRequest;
use App\Http\Requests\Student\Reports\GenerateBehaviorRegisterRequest;
use App\Http\Requests\Student\Reports\GenerateClassroomRosterRequest;
use App\Http\Requests\Student\Reports\GenerateCoordinationRosterRequest;
use App\Http\Requests\Student\Reports\GenerateDailyPaymentsReportRequest;
use App\Http\Requests\Student\Reports\GenerateDemographicsReportRequest;
use App\Http\Requests\Student\Reports\GenerateIdCardsRequest;
use App\Http\Requests\Student\Reports\GenerateLetterRequest;
use App\Http\Requests\Student\Reports\GenerateRosterReportRequest;
use App\Http\Requests\Student\Reports\GenerateStudentStatsRequest;
use App\Services\BehaviorRegisterService;
use App\Services\ClassroomRosterService;
use App\Services\CoordinationRosterService;
use App\Models\Payment;
use App\Models\Student;
use App\Services\DemographicsService;
use App\Services\StudentReportService;
use App\Services\StudentRosterService;
use App\Services\StudentStatsService;
use SimpleSoftwareIO\QrCode\Facades\QrCode;
use Carbon\Carbon;
use Maatwebsite\Excel\Facades\Excel;
use Spatie\LaravelPdf\Enums\Format;
use Spatie\LaravelPdf\Enums\Orientation;
use Spatie\LaravelPdf\Facades\Pdf;
use Str;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\JsonResponse;

class StudentReportController extends Controller
{
    /**
     * Get a summary of student data.
     */
    public function summary(StudentReportService $studentReportsService): JsonResponse
    {
        return response()->json($studentReportsService->getStudentSummary());
    }

    /**
     * Get arrears report data (optionally filtered by classroom).
     *
     * @return JsonResponse
     */
    public function arrearsReport(GenerateArrearsReportRequest $request, StudentReportService $studentReportsService): JsonResponse|BinaryFileResponse
    {
        $filters = $this->extractStudentFilters($request);
        $isOverdueInstallments = $filters['type'] === StudentReportService::OVERDUE_INSTALLMENTS_TYPE;

        if ($isOverdueInstallments) {
            if ($filters['grouped']) {
                $data = $studentReportsService->getOverdueInstallmentsGroupedByGrade(
                    academicYear: $filters['academicYear'],
                    language: $filters['language'],
                    level: $filters['level'],
                    grade: $filters['grade'],
                    classroom: $filters['classroom'],
                    min: $filters['min'],
                    sorting: $filters['sorting'],
                    includeInactive: $filters['include_inactive'],
                );
                $view = 'reports.overdue_installments_grouped';
                $viewData = [
                    'grades' => $data,
                    'academic_year' => $filters['academicYear'],
                ];
                $exportClass = OverdueInstallmentsGroupedExport::class;
            } else {
                $data = $studentReportsService->getOverdueInstallmentStudentsGroupedByClassrooms(
                    academicYear: $filters['academicYear'],
                    language: $filters['language'],
                    level: $filters['level'],
                    grade: $filters['grade'],
                    classroom: $filters['classroom'],
                    min: $filters['min'],
                    sorting: $filters['sorting'],
                    perChunk: $filters['per_chunk'],
                    showNotes: $filters['show_notes'],
                    includeInactive: $filters['include_inactive'],
                );
                $view = 'reports.overdue_installments';
                $viewData = [
                    'classrooms' => $data,
                ];
                $exportClass = OverdueInstallmentsExport::class;
            }
            $title = 'متأخرات الأقساط';
        } elseif ($filters['grouped']) {
            $data = $studentReportsService->getArrearsGroupedByGrade(
                academicYear: $filters['academicYear'],
                language: $filters['language'],
                level: $filters['level'],
                grade: $filters['grade'],
                classroom: $filters['classroom'],
                min: $filters['min'],
                sorting: $filters['sorting'],
                type: $filters['type']
            );
            $view = 'reports.arrears_grouped';
            $baseTitle = 'متأخرات';
            $viewData = [
                'grades' => $data,
                'academic_year' => $filters['academicYear'],
            ];
            $exportClass = ArrearsGroupedExport::class;
        } else {
            $data = $studentReportsService->getStudentsGroupedByClassrooms(
                academicYear: $filters['academicYear'],
                language: $filters['language'],
                level: $filters['level'],
                grade: $filters['grade'],
                classroom: $filters['classroom'],
                min: $filters['min'],
                sorting: $filters['sorting'],
                type: $filters['type'],
                per_chunk: $filters['per_chunk'],
                includePayments: true,
                show_notes: $filters['show_notes']
            );
            $view = 'reports.arrears';
            $baseTitle = 'متأخرات';
            $viewData = [
                'classrooms' => $data,
            ];
            $exportClass = ArrearsExport::class;
        }

        $uuid = Str::uuid()->toString();
        $filePath = "reports/$uuid.pdf";
        $dir = storage_path('app/reports');

        if (! is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        if (! $isOverdueInstallments) {
            $type = PaymentType::from($filters['type']);
            $typeValue = match ($type) {
                PaymentType::TUITION, PaymentType::ADMINISTRATIVE, PaymentType::ADDITIONAL => preg_replace('/(?<!\p{Arabic})(?!ال)(\p{Arabic}+)/u', 'ال$1', $type->value),
                default => $type->value
            };
            $title = $baseTitle.' '.$typeValue;
        }
        $viewData['title'] = $title;

        if ($request->query('export') === 'excel') {
            return Excel::download(new $exportClass($viewData), $isOverdueInstallments ? 'overdue_installments.xlsx' : 'arrears.xlsx');
        }

        Pdf::view($view, $viewData)
            ->format('a4')
            ->orientation(Orientation::Portrait)
            ->footerView('components.pdf-footer')
            ->margins(10, 5, 10, 5)
            ->save(storage_path(("app/$filePath")));

        return response()->json([
            'uuid' => $uuid,
            'preview_url' => route('reports.preview', $uuid, true),
        ]);
    }

    public function studentLetters(GenerateLetterRequest $request, StudentReportService $service): JsonResponse|BinaryFileResponse
    {
        $uuid = Str::uuid()->toString();
        $filePath = "reports/$uuid.pdf";

        $filters = $this->extractStudentFilters($request);
        $isArrearsLetters = $request->routeIs('reports.students.payments.arrears-letters');

        if ($isArrearsLetters && $filters['type'] === StudentReportService::OVERDUE_INSTALLMENTS_TYPE) {
            $studentsByClassrooms = $service->getOverdueInstallmentStudentsGroupedByClassrooms(
                academicYear: $filters['academicYear'],
                language: $filters['language'],
                level: $filters['level'],
                grade: $filters['grade'],
                classroom: $filters['classroom'],
                min: $filters['min'],
                sorting: $filters['sorting'],
                perChunk: $filters['per_chunk'],
                showNotes: $filters['show_notes'],
                includeInactive: $filters['include_inactive'],
            );
        } else {
            $studentsByClassrooms = $service->getStudentsGroupedByClassrooms(
                academicYear: $filters['academicYear'],
                language: $filters['language'],
                level: $filters['level'],
                grade: $filters['grade'],
                classroom: $filters['classroom'],
                min: $filters['min'],
                sorting: $filters['sorting'],
                type: $filters['type'],
                per_chunk: $filters['per_chunk'],
                includePayments: $isArrearsLetters,
                show_notes: $filters['show_notes']
            );
        }

        $dir = storage_path('app/reports');

        if (! is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        $viewData = [
            'letter' => $request->validated('letter'),
            'studentsByClassrooms' => $studentsByClassrooms,
        ];

        if ($request->query('export') === 'excel') {
            return Excel::download(new LettersExport($viewData), 'letters.xlsx');
        }

        Pdf::view('reports.letters', $viewData)
            ->format('a4')
            ->orientation(Orientation::Portrait)
            ->margins(0, 0, 10, 0)
            ->footerView('components.pdf-footer')
            ->save(storage_path("app/$filePath"));

        return response()->json([
            'uuid' => $uuid,
            'preview_url' => route('reports.preview', $uuid, true),
        ]);
    }

    /**
     * Extract student filter parameters from the request.
     */
    private function extractStudentFilters(GenerateArrearsReportRequest|GenerateLetterRequest $request): array
    {
        $validated = $request->validated();

        return [
            'academicYear' => $validated['academic_year'] ?? null,
            'language' => $validated['language'] ?? null,
            'level' => $validated['level'] ?? null,
            'grade' => isset($validated['grade']) ? (int) $validated['grade'] : null,
            'classroom' => isset($validated['classroom']) ? (int) $validated['classroom'] : null,
            'min' => isset($validated['min']) ? (float) $validated['min'] : 0,
            'sorting' => $validated['sorting'] ?? null,
            'type' => $validated['type'] ?? PaymentType::TUITION->value,
            'per_chunk' => $validated['per_chunk'] ?? ($request instanceof GenerateArrearsReportRequest ? 18 : 12),
            'show_notes' => $validated['show_notes'] ?? false,
            'grouped' => $validated['grouped'] ?? false,
            'include_inactive' => (bool) ($validated['include_inactive'] ?? false),
        ];
    }

    public function demographicsReport(
        GenerateDemographicsReportRequest $request,
        DemographicsService $demographicsService
    ): JsonResponse|BinaryFileResponse {
        $validated = $request->validated();

        $levels = $demographicsService->getDemographicsReport(
            academicYear: $validated['academic_year'] ?? null,
            language: $validated['language'] ?? null,
            level: $validated['level'] ?? null,
            grade: isset($validated['grade']) ? (int) $validated['grade'] : null,
            classroom: isset($validated['classroom']) ? (int) $validated['classroom'] : null,
            noteFilter: $request->input('note_filter'),
        );

        ['uuid' => $uuid, 'filePath' => $filePath] = generateReportUUID();

        $viewData = [
            'levels' => $levels,
            'title' => 'تقرير إحصائيات الطلاب',
        ];

        if ($request->query('export') === 'excel') {
            return Excel::download(new DemographicsExport($viewData), 'demographics.xlsx');
        }

        Pdf::view('reports.demographics', $viewData)
            ->format('a4')
            ->orientation(Orientation::Portrait)
            ->footerView('components.pdf-footer')
            ->margins(10, 5, 10, 5)
            ->save(storage_path("app/$filePath"));

        return response()->json([
            'uuid' => $uuid,
            'preview_url' => route('reports.preview', $uuid, true),
        ]);
    }

    public function studentStatsReport(
        GenerateStudentStatsRequest $request,
        StudentStatsService $studentStatsService
    ): JsonResponse|BinaryFileResponse {
        $validated = $request->validated();

        $classrooms = $studentStatsService->getStudentStats(
            academicYear: $validated['academic_year'] ?? null,
            language: $validated['language'] ?? null,
            level: $validated['level'] ?? null,
            grade: isset($validated['grade']) ? (int) $validated['grade'] : null,
            classroom: isset($validated['classroom']) ? (int) $validated['classroom'] : null,
            noteFilter: $request->input('note_filter'),
        );

        ['uuid' => $uuid, 'filePath' => $filePath] = generateReportUUID();

        $gradeLabel = \App\Enums\Grade::from((int) $validated['grade'])->label();

        $viewData = [
            'classrooms' => $classrooms,
            'gradeLabel' => $gradeLabel,
            'title' => 'إحصاءات الفصول - '.$gradeLabel,
        ];

        if ($request->query('export') === 'excel') {
            return Excel::download(new StudentStatsExport($viewData), 'student_stats.xlsx');
        }

        Pdf::view('reports.student_stats', $viewData)
            ->format('a4')
            ->orientation(Orientation::Portrait)
            ->footerView('components.pdf-footer')
            ->margins(10, 5, 10, 5)
            ->save(storage_path("app/$filePath"));

        return response()->json([
            'uuid' => $uuid,
            'preview_url' => route('reports.preview', $uuid, true),
        ]);
    }

    public function roster(
        GenerateRosterReportRequest $request,
        StudentRosterService $rosterService
    ): JsonResponse|BinaryFileResponse {
        $validated = $request->validated();

        $noteFilter = $request->input('note_filter');

        if ($request->query('export') === 'excel') {
            $rows = $rosterService->getAllRosterRows(
                academicYear: $validated['academic_year'],
                status: $validated['status'] ?? null,
                religion: $validated['religion'] ?? null,
                gender: $validated['gender'] ?? null,
                language: $validated['language'] ?? null,
                level: $validated['level'] ?? null,
                grade: isset($validated['grade']) ? (int) $validated['grade'] : null,
                classroom: isset($validated['classroom']) ? (int) $validated['classroom'] : null,
                search: $validated['search'] ?? null,
                sortBy: $validated['sort_by'] ?? 'name_in_arabic',
                sortDir: $validated['sort_dir'] ?? 'asc',
                noteFilter: $noteFilter,
            );

            return Excel::download(new RosterExport([
                'rows' => $rows,
                'title' => 'كشف الطلاب',
            ]), 'roster.xlsx');
        }

        if ($request->query('export') === 'pdf') {
            $rows = $rosterService->getAllRosterRows(
                academicYear: $validated['academic_year'],
                status: $validated['status'] ?? null,
                religion: $validated['religion'] ?? null,
                gender: $validated['gender'] ?? null,
                language: $validated['language'] ?? null,
                level: $validated['level'] ?? null,
                grade: isset($validated['grade']) ? (int) $validated['grade'] : null,
                classroom: isset($validated['classroom']) ? (int) $validated['classroom'] : null,
                search: $validated['search'] ?? null,
                sortBy: $validated['sort_by'] ?? 'name_in_arabic',
                sortDir: $validated['sort_dir'] ?? 'asc',
                noteFilter: $noteFilter,
            );

            ['uuid' => $uuid, 'filePath' => $filePath] = generateReportUUID();

            Pdf::view('reports.roster', ['rows' => $rows, 'title' => 'كشف الطلاب'])
                ->format('a4')
                ->orientation(Orientation::Portrait)
                ->footerView('components.pdf-footer')
                ->margins(10, 5, 10, 5)
                ->save(storage_path("app/$filePath"));

            return response()->json([
                'uuid' => $uuid,
                'preview_url' => route('reports.preview', $uuid, true),
            ]);
        }

        $result = $rosterService->getRoster(
            academicYear: $validated['academic_year'],
            status: $validated['status'] ?? null,
            religion: $validated['religion'] ?? null,
            gender: $validated['gender'] ?? null,
            language: $validated['language'] ?? null,
            level: $validated['level'] ?? null,
            grade: isset($validated['grade']) ? (int) $validated['grade'] : null,
            classroom: isset($validated['classroom']) ? (int) $validated['classroom'] : null,
            search: $validated['search'] ?? null,
            sortBy: $validated['sort_by'] ?? 'name_in_arabic',
            sortDir: $validated['sort_dir'] ?? 'asc',
            perPage: $validated['per_page'] ?? 30,
            page: $validated['page'] ?? 1,
            noteFilter: $noteFilter,
        );

        return response()->json($result);
    }

    public function classroomRoster(
        GenerateClassroomRosterRequest $request,
        ClassroomRosterService $service
    ): JsonResponse|BinaryFileResponse {
        $validated = $request->validated();
        $template = $validated['template'] ?? 'official';

        $classrooms = $service->getData(
            academicYear: $validated['academic_year'],
            language: $validated['language'] ?? null,
            level: $validated['level'] ?? null,
            grade: isset($validated['grade']) ? (int) $validated['grade'] : null,
            classroomId: isset($validated['classroom']) ? (int) $validated['classroom'] : null,
            status: $validated['status'] ?? null,
            religion: $validated['religion'] ?? null,
            gender: $validated['gender'] ?? null,
            noteFilter: $request->input('note_filter'),
            sorting: $validated['sorting'] ?? null,
        );

        $viewData = [
            'classrooms' => $classrooms,
            'academic_year' => $validated['academic_year'],
            'show_notes' => (bool) ($validated['show_notes'] ?? true),
            'template' => $template,
            'title' => 'قوائم الفصول',
        ];

        if ($request->query('export') === 'excel') {
            $templateLabel = match ($template) {
                'official_phone' => 'قوائم الفصول (بتليفون ولي الأمر)',
                'split_gender' => 'قوائم الفصول (بنين وبنات)',
                'two_column' => 'قوائم الفصول (المختصرة)',
                'simple' => 'قوائم الفصول (البسيطة)',
                default => 'قوائم الفصول (الأساسية)',
            };

            return Excel::download(new ClassroomRosterExport($viewData), $this->datedExcelFilename($templateLabel));
        }

        ['uuid' => $uuid, 'filePath' => $filePath] = generateReportUUID();

        Pdf::view('reports.classroom_roster', $viewData)
            ->format('a4')
            ->orientation(Orientation::Portrait)
            ->footerView('components.pdf-footer')
            ->margins(10, 5, 10, 5)
            ->save(storage_path("app/$filePath"));

        return response()->json([
            'uuid' => $uuid,
            'preview_url' => route('reports.preview', $uuid, true),
        ]);
    }

    public function coordinationRoster(
        GenerateCoordinationRosterRequest $request,
        CoordinationRosterService $service
    ): JsonResponse|BinaryFileResponse {
        $validated = $request->validated();

        $gradeGroups = $service->getData(
            academicYear: $validated['academic_year'],
            language: $validated['language'] ?? null,
            level: $validated['level'] ?? null,
            grade: isset($validated['grade']) ? (int) $validated['grade'] : null,
            classroomId: isset($validated['classroom']) ? (int) $validated['classroom'] : null,
            status: $validated['status'] ?? null,
            religion: $validated['religion'] ?? null,
            gender: $validated['gender'] ?? null,
            noteFilter: $request->input('note_filter'),
            sorting: $validated['sorting'] ?? null,
        );

        $viewData = [
            'gradeGroups' => $gradeGroups,
            'academic_year' => $validated['academic_year'],
            'title' => 'كشف تنسيق التلاميذ',
        ];

        if ($request->query('export') === 'excel') {
            return Excel::download(new CoordinationRosterExport($viewData), $this->datedExcelFilename('كشف تنسيق التلاميذ'));
        }

        ['uuid' => $uuid, 'filePath' => $filePath] = generateReportUUID();

        Pdf::view('reports.coordination_roster', $viewData)
            ->format('a4')
            ->orientation(Orientation::Landscape)
            ->footerView('components.pdf-footer')
            ->margins(10, 5, 10, 5)
            ->save(storage_path("app/$filePath"));

        return response()->json([
            'uuid' => $uuid,
            'preview_url' => route('reports.preview', $uuid, true),
        ]);
    }

    private function datedExcelFilename(string $baseName): string
    {
        return $baseName.' - '.Carbon::now('Africa/Cairo')->format('d-m-Y').'.xlsx';
    }

    public function dailyPayments(GenerateDailyPaymentsReportRequest $request): JsonResponse|BinaryFileResponse
    {
        ['uuid' => $uuid, 'filePath' => $filePath] = generateReportUUID();

        $requestData = $request->validated();

        $query = Payment::query()
            ->with([
                'student' => fn ($q) => $q->select('id', 'name_in_arabic', 'classroom_id', 'guardian_id')->with('parents'),
                'student.classroom' => fn ($q) => $q->select('id', 'name'),
                'recipient:id,name',
            ])
            ->where('date', $requestData['date'])
            ->where('payments.academic_year', $requestData['academic_year'])
            ->where('type', $requestData['type'])
            ->when(isset($requestData['recipient_id']), fn ($q) => $q->where('recipient_id', $requestData['recipient_id']))
            ->select([
                'payments.id',
                'payments.value',
                'payments.student_id',
                'payments.date',
                'payments.academic_year',
                'payments.type',
                'payments.recipient_id',
            ]);

        $type = PaymentType::from($requestData['type']);
        $typeValue = match ($type) {
            PaymentType::TUITION, PaymentType::ADMINISTRATIVE, PaymentType::ADDITIONAL => preg_replace('/(?<!\p{Arabic})(?!ال)(\p{Arabic}+)/u', 'ال$1', $type->value),
            default => $type->value
        };

        $perChunk = $requestData['per_chunk'] ?? 18;
        $payments = $query->get()
            ->groupBy('recipient_id')
            ->map(fn (Collection $group) => $group->chunk($perChunk));

        $viewData = [
            'payments' => $payments,
            'date' => Carbon::parse($requestData['date'])->locale('ar'),
            'title' => 'مدفوعات اليوم',
            'type' => $typeValue,
        ];

        if ($request->query('export') === 'excel') {
            return Excel::download(new DailyPaymentsExport($viewData), 'daily_payments.xlsx');
        }

        Pdf::view('reports.daily_payments', $viewData)
            ->orientation(Orientation::Portrait)
            ->format(Format::A4)
            ->footerView('components.pdf-footer')
            ->margins(5, 5, 10, 5)
            ->save(storage_path("app/$filePath"));

        return response()->json([
            'uuid' => $uuid,
            'preview_url' => route('reports.preview', $uuid, true),
        ]);
    }

    public function behaviorRegister(
        GenerateBehaviorRegisterRequest $request,
        BehaviorRegisterService $service
    ): JsonResponse|BinaryFileResponse {
        $validated = $request->validated();

        $data = $service->getData(
            academicYear: $validated['academic_year'],
            month: (int) $validated['month'],
            language: $validated['language'] ?? null,
            level: $validated['level'] ?? null,
            grade: isset($validated['grade']) ? (int) $validated['grade'] : null,
            classroomId: isset($validated['classroom']) ? (int) $validated['classroom'] : null,
            sorting: $validated['sorting'] ?? null,
        );

        $viewData = [
            'data' => $data,
            'title' => 'دفتر 5 سلوك - '.$data['monthName'].' '.$data['year'],
        ];

        if ($request->query('export') === 'excel') {
            return Excel::download(new BehaviorRegisterExport($viewData), 'behavior_register.xlsx');
        }

        ['uuid' => $uuid, 'filePath' => $filePath] = generateReportUUID();

        Pdf::view('reports.behavior_register', $viewData)
            ->format('a4')
            ->orientation(Orientation::Landscape)
            ->footerView('components.pdf-footer')
            ->margins(10, 5, 10, 5)
            ->save(storage_path("app/$filePath"));

        return response()->json([
            'uuid' => $uuid,
            'preview_url' => route('reports.preview', $uuid, true),
        ]);
    }

    public function idCards(GenerateIdCardsRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $layout = $validated['layout'] ?? 'grid';

        if (!empty($validated['student_id'])) {
            $students = Student::with(['classroom', 'parents'])->where('id', $validated['student_id'])->get();
        } else {
            $query = Student::with(['classroom', 'parents'])
                ->where(function ($q) {
                    $q->where('withdrawn', false)->orWhereNull('withdrawn');
                })
                ->where('transferred_out', false)
                ->whereHas('classroom', function ($q) use ($validated) {
                    $q->where('academic_year', $validated['academic_year']);
                    if (!empty($validated['language'])) {
                        $q->where('language', $validated['language']);
                    }
                    if (!empty($validated['level'])) {
                        $q->where('level', $validated['level']);
                    }
                    if (!empty($validated['grade'])) {
                        $q->where('grade', $validated['grade']);
                    }
                });

            if (!empty($validated['classroom'])) {
                $query->where('classroom_id', $validated['classroom']);
            }

            $students = $query->get();
        }

        $layout = $validated['layout'] ?? (!empty($validated['student_id']) ? 'single' : 'grid');

        $studentsWithQr = $students->map(function ($student) {
            $qrData = json_encode([
                'name' => $student->full_name,
                'reg_number' => $student->reg_number,
                'nid' => $student->nid,
                'url' => url("/students/{$student->id}"),
            ], JSON_UNESCAPED_UNICODE);

            $qrSvg = QrCode::encoding('UTF-8')->margin(1)->format('svg')->size(100)->generate($qrData);
            $student->qr_svg = base64_encode($qrSvg);
            $student->photo_url = $student->photo ? public_path('storage/' . $student->photo) : null;

            return $student;
        });

        ['uuid' => $uuid, 'filePath' => $filePath] = generateReportUUID();

        $pdf = Pdf::view('reports.id_cards', [
            'students' => $studentsWithQr,
            'layout' => $layout,
            'schoolName' => config('app.school_data.name'),
            'governorate' => config('app.school_data.governorate'),
            'administration' => config('app.school_data.administration'),
        ])->margins(0, 0, 0, 0);

        if ($layout === 'single') {
            $pdf->paperSize(85.6, 54, 'mm');
        } else {
            $pdf->format('a4');
        }

        $pdf->save(storage_path("app/$filePath"));

        return response()->json([
            'uuid' => $uuid,
            'preview_url' => route('reports.preview', $uuid, true),
        ]);
    }
}
