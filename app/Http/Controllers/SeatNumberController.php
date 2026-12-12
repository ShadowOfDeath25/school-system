<?php

namespace App\Http\Controllers;

use App\Exports\ExamCandidatesExport;
use App\Exports\ExamHallSummaryExport;
use App\Http\Requests\SeatAssignment\TriggerAssignmentRequest;
use App\Http\Requests\SeatNumber\StoreSeatNumberRequest;
use App\Http\Requests\SeatNumber\UpdateSeatNumberRequest;
use App\Http\Requests\Student\Reports\GenerateExamCandidatesRequest;
use App\Http\Resources\SeatNumberResource;
use App\Http\Resources\StudentSeatAssignmentResource;
use App\Models\ExamHall;
use App\Models\SeatNumber;
use App\Enums\Semester;
use App\Models\Student;
use App\Models\StudentSeatAssignment;
use App\Services\SeatAssignmentService;
use App\Traits\HasCRUD;
use App\Traits\HasFilters;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;
use Spatie\LaravelPdf\Enums\Orientation;
use Spatie\LaravelPdf\Facades\Pdf;

class SeatNumberController extends Controller
{
    use HasCRUD, HasFilters;

    protected array $filterable = [
        'academic_year', 'level', 'grade', 'language', 'semester',
    ];

    protected array $searchable = [
        'grade', 'level',
    ];

    protected string $model = SeatNumber::class;

    protected string $storeRequest = StoreSeatNumberRequest::class;

    protected string $updateRequest = UpdateSeatNumberRequest::class;

    protected string $resource = SeatNumberResource::class;

    public function update(Request $request, string $id): JsonResponse
    {
        return response()->json([
            'message' => 'لا يمكن تعديل نطاق أرقام الجلوس. قم بحذف النطاق وإضافته من جديد',
        ], 405);
    }

    public function store(Request $request)
    {
        $validated = app($this->storeRequest)->validated();

        $record = new ($this->model)($validated);
        $record->save();

        $results = app(SeatAssignmentService::class)->assign(
            $validated['academic_year'],
            $validated['level'],
            (int) $validated['grade'],
            $validated['language'],
            $validated['sorting'] ?? null,
            $request->boolean('allow_partial'),
        );

        if (! empty($results['errors'])) {
            $record->delete();

            return response()->json([
                'message' => 'فشل توزيع أرقام الجلوس: عدد الطلاب أكبر من المقاعد المتاحة',
                'errors' => $results['errors'],
            ], 422);
        }

        return new ($this->resource)($record);
    }

    /**
     * Number of students still needing a seat for a level/grade/language,
     * using the same rules as SeatAssignmentService::assign().
     */
    public function studentCount(Request $request): JsonResponse
    {
        $v = $request->validate([
            'academic_year' => ['required', 'exists:academic_years,name'],
            'level' => ['required', 'string'],
            'grade' => ['required', 'integer'],
            'language' => ['required', 'string'],
            'semester' => ['nullable', 'string'],
        ]);

        $semester = Semester::normalize($v['semester'] ?? null);

        $studentIds = Student::query()
            ->where('level', $v['level'])
            ->where('grade', (int) $v['grade'])
            ->where('language', $v['language'])
            ->where(fn ($q) => $q->whereNull('withdrawn')->orWhere('withdrawn', false))
            ->whereNotNull('classroom_id')
            ->pluck('id');

        $scopes = $semester === Semester::YearLong ? [Semester::YearLong] : [$semester, Semester::YearLong];

        $assigned = StudentSeatAssignment::where('academic_year', $v['academic_year'])
            ->whereIn('student_id', $studentIds)
            ->whereIn('semester', $scopes)
            ->distinct()
            ->count('student_id');

        return response()->json(['count' => $studentIds->count() - $assigned]);
    }

    public function assign(
        TriggerAssignmentRequest $request,
        SeatAssignmentService $service,
    ): JsonResponse {
        $validated = $request->validated();

        if (!empty($validated['redistribute'])) {
            $deleteQuery = StudentSeatAssignment::where('academic_year', $validated['academic_year']);

            if (!empty($validated['level'])) {
                $deleteQuery->whereHas('seatNumberConfig', fn ($q) => $q->where('level', $validated['level']));
            }
            if (isset($validated['grade'])) {
                $deleteQuery->whereHas('seatNumberConfig', fn ($q) => $q->where('grade', (string) $validated['grade']));
            }
            if (!empty($validated['language'])) {
                $deleteQuery->whereHas('seatNumberConfig', fn ($q) => $q->where('language', $validated['language']));
            }

            $deleteQuery->delete();
        }

        $results = $service->assign(
            $validated['academic_year'],
            $validated['level'] ?? null,
            isset($validated['grade']) ? (int) $validated['grade'] : null,
            $validated['language'] ?? null,
            $validated['sorting'] ?? null,
            ! empty($validated['allow_partial']),
        );

        if (! empty($results['errors'])) {
            return response()->json([
                'message' => 'تم التوزيع مع وجود أخطاء في بعض المجموعات',
                'assigned' => $results['assigned'],
                'skipped' => $results['skipped'],
                'errors' => $results['errors'],
            ], 422);
        }

        return response()->json([
            'message' => 'تم توزيع أرقام الجلوس بنجاح',
            'assigned' => $results['assigned'],
            'skipped' => $results['skipped'],
            'errors' => [],
        ]);
    }

    public function getAssignments(Request $request)
    {
        $query = StudentSeatAssignment::with(['student.parents', 'seatNumberConfig']);

        if ($request->filled('academic_year')) {
            $query->where('academic_year', $request->input('academic_year'));
        }
        if ($request->filled('level')) {
            $query->whereHas('seatNumberConfig', fn ($q) => $q->where('level', $request->input('level')));
        }
        if ($request->filled('grade')) {
            $query->whereHas('seatNumberConfig', fn ($q) => $q->where('grade', $request->input('grade')));
        }
        if ($request->filled('language')) {
            $query->whereHas('seatNumberConfig', fn ($q) => $q->where('language', $request->input('language')));
        }
        if ($request->filled('semester')) {
            $query->where('semester', $request->input('semester'));
        }

        $perPage = $request->input('per_page', 30);

        $assignments = $query->orderBy('assigned_number')->paginate($perPage);

        return StudentSeatAssignmentResource::collection($assignments);
    }

    public function candidates(GenerateExamCandidatesRequest $request): JsonResponse|\Symfony\Component\HttpFoundation\BinaryFileResponse
    {
        $filters = $request->filters();
        $sorting = $filters['sorting'] ?? null;
        $semester = $filters['semester'] ?? null;

        $examHalls = ExamHall::with('classroom:id,name')
            ->where('academic_year', $filters['academicYear'])
            ->orderBy('number')
            ->get();

        $query = StudentSeatAssignment::query()
            ->where('academic_year', $filters['academicYear'])
            ->with('student.parents');

        // Apply semester filter if provided
        if ($semester) {
            $query->where('semester', $semester);
        }

        $allAssignments = $query->get()
            ->filter(fn ($a) => $a->student)
            ->filter(fn ($a) => !$filters['level'] || $a->student->level === $filters['level'])
            ->filter(fn ($a) => !$filters['grade'] || $a->student->grade === $filters['grade'])
            ->filter(fn ($a) => !$filters['language'] || $a->student->language === $filters['language'])
            ->filter(fn ($a) => !$filters['classroomId'] || $a->student->classroom_id === $filters['classroomId'])
            ->when($sorting, fn ($collection) => $collection
                ->sortBy([
                    fn ($a) => $sorting === 'maleFirst' ? ($a->student->gender === 'male' ? 0 : 1)
                        : ($sorting === 'femaleFirst' ? ($a->student->gender === 'female' ? 0 : 1) : 0),
                    fn ($a) => $a->student->full_name,
                    fn ($a) => $a->assigned_number,
                ])
            )
            ->values();

        $groups = [];
        $offset = 0;

        foreach ($examHalls as $hall) {
            $hallAssignments = $allAssignments->slice($offset, $hall->capacity);

            $groups[] = [
                'classroom_name' => $hall->classroom->name,
                'exam_hall_number' => $hall->number,
                'assignments' => $hallAssignments,
            ];

            $offset += $hall->capacity;
        }

        $grouped = collect($groups);

        $viewData = [
            'classrooms' => $grouped,
            'academicYear' => $filters['academicYear'],
        ];

        if ($request->query('export') === 'excel') {
            return Excel::download(new ExamCandidatesExport($viewData), 'exam_candidates.xlsx');
        }

        ['uuid' => $uuid, 'filePath' => $filePath] = generateReportUUID();

        Pdf::view('reports.exam_candidates', $viewData)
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

    public function candidatesSummary(GenerateExamCandidatesRequest $request): JsonResponse|\Symfony\Component\HttpFoundation\BinaryFileResponse
    {
        $filters = $request->filters();
        $semester = $filters['semester'] ?? null;

        $examHalls = ExamHall::with('classroom:id,name')
            ->where('academic_year', $filters['academicYear'])
            ->orderBy('number')
            ->get();

        $query = StudentSeatAssignment::query()
            ->where('academic_year', $filters['academicYear'])
            ->with('student');

        // Apply semester filter if provided
        if ($semester) {
            $query->where('semester', $semester);
        }

        $allAssignments = $query->get()
            ->filter(fn ($a) => $a->student)
            ->filter(fn ($a) => !$filters['level'] || $a->student->level === $filters['level'])
            ->filter(fn ($a) => !$filters['grade'] || $a->student->grade === $filters['grade'])
            ->filter(fn ($a) => !$filters['language'] || $a->student->language === $filters['language'])
            ->values();

        $groups = [];
        $offset = 0;

        foreach ($examHalls as $hall) {
            $hallAssignments = $allAssignments->slice($offset, $hall->capacity);

            $groups[] = [
                'classroom_name'   => $hall->classroom->name,
                'exam_hall_number' => $hall->number,
                'boys'             => $hallAssignments->filter(fn ($a) => $a->student->gender === 'male')->count(),
                'girls'            => $hallAssignments->filter(fn ($a) => $a->student->gender === 'female')->count(),
                'damg'             => $hallAssignments->filter(fn ($a) => $a->student->note === 'دمج')->count(),
                'muslims'          => $hallAssignments->filter(fn ($a) => $a->student->religion === 'مسلم')->count(),
                'christians'       => $hallAssignments->filter(fn ($a) => $a->student->religion === 'مسيحي')->count(),
            ];

            $offset += $hall->capacity;
        }

        $viewData = [
            'halls'        => collect($groups),
            'academicYear' => $filters['academicYear'],
        ];

        if ($request->query('export') === 'excel') {
            return Excel::download(new ExamHallSummaryExport($viewData), 'exam_hall_summary.xlsx');
        }

        ['uuid' => $uuid, 'filePath' => $filePath] = generateReportUUID();

        Pdf::view('reports.exam_hall_summary', $viewData)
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
}
