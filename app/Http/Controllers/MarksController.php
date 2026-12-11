<?php

namespace App\Http\Controllers;

use App\Enums\Semester;
use App\Http\Requests\Marks\StoreMarksRequest;
use App\Http\Requests\Marks\UpdateMarksRequest;
use App\Http\Resources\MarksResource;
use App\Http\Resources\SecondRoundStudentResource;
use App\Http\Resources\SecretAssignmentListResource;
use App\Models\AcademicYear;
use App\Models\Grade;
use App\Models\GradeSubject;
use App\Models\Marks;
use App\Models\PromotionBatch;
use App\Models\PromotionBatchStudent;
use App\Models\Student;
use App\Models\StudentSecretAssignment;
use App\Services\GradingComponentService;
use App\Services\Promotion\PromotionEngineService;
use App\Traits\HasCRUD;
use App\Traits\HasFilters;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class MarksController extends Controller
{
    use HasCRUD, HasFilters;

    protected array $filterable = [
        'student_id',
        'grade_subject_id',
        'exam_id',
        'component_id',
        'semester',
        'round',
        'academic_year',
        'gradeSubject.subject.name',
        'gradeSubject.language',
        'gradeSubject.semester',
    ];

    protected array $relationsToLoad = ['student.parents', 'gradeSubject.subject', 'exam'];

    protected string $model = Marks::class;

    protected string $storeRequest = StoreMarksRequest::class;

    protected string $updateRequest = UpdateMarksRequest::class;

    protected string $resource = MarksResource::class;

    public function studentExams(Request $request, Student $student): JsonResponse
    {
        $round = $request->input('round', 'first');
        $academicYear = $request->input('academic_year', AcademicYear::activeCached()?->name);
        $semester = Semester::normalize($request->input('semester'));

        $gradeSubjects = GradeSubject::with(['subject', 'grade'])
            ->whereHas('grade', fn ($q) => $q->where('grade', $student->grade))
            ->where('language', $student->language)
            ->get();

        $existingMarks = $student->marks()
            ->where('round', $round)
            ->when($academicYear, fn ($q) => $q->where('academic_year', $academicYear))
            ->get()
            ->keyBy(fn (Marks $m) => $m->grade_subject_id.'|'.$m->component_id.'|'.GradingComponentService::normalizeSemester($m->semester));

        $components = $gradeSubjects->flatMap(function (GradeSubject $gs) use ($existingMarks) {
            $subjectName = $gs->subject?->name;

            return collect($gs->components ?? [])->map(function (array $comp) use ($gs, $subjectName, $existingMarks) {
                $componentId = (string) ($comp['id'] ?? '');
                $semester = GradingComponentService::inferComponentSemester((string) $gs->semester, $comp);
                $key = $gs->id.'|'.$componentId.'|'.$semester;
                $mark = $existingMarks->get($key);

                return [
                    'key' => $key,
                    'grade_subject_id' => $gs->id,
                    'exam_id' => $mark?->exam_id,
                    'subject_name' => $subjectName,
                    'component_id' => $componentId,
                    'component_name' => $comp['name'] ?? null,
                    'component_max_marks' => (float) ($comp['marks'] ?? 0),
                    'is_final_exam' => (bool) ($comp['is_final_exam'] ?? false),
                    'is_monthly_exam' => (bool) ($comp['is_monthly_exam'] ?? false),
                    'marks_id' => $mark?->id,
                    'marks' => $mark?->marks,
                    'semester' => $semester,
                ];
            });
        })->values();

        // Get secret number for the requested semester (or year-long fallback)
        $secretNumber = StudentSecretAssignment::forScope($academicYear, Semester::YearLong)
            ->where('student_id', $student->id)
            ->first();

        // If not year-long, try specific semester
        if (!$secretNumber && $semester !== Semester::YearLong) {
            $secretNumber = StudentSecretAssignment::forScope($academicYear, $semester)
                ->where('student_id', $student->id)
                ->first();
        }

        return response()->json([
            'student' => [
                'id' => $student->id,
                'grade' => $student->grade,
                'grade_name' => Grade::where('grade', $student->grade)->value('name'),
                'level' => $student->level,
                'language' => $student->language,
                'secret_number' => $secretNumber?->assigned_number,
            ],
            'exams' => $components,
        ]);
    }

    public function allSecretAssignments(Request $request)
    {
        $academicYear = $request->input('academic_year', AcademicYear::activeCached()?->name);

        $assignments = StudentSecretAssignment::where('academic_year', $academicYear)
            ->whereHas('student', fn ($q) => $q->active());

        if ($request->filled('search')) {
            $assignments->where('assigned_number', 'like', '%'.$request->input('search').'%');
        }
        if ($request->filled('semester')) {
            $assignments->where('semester', $request->input('semester'));
        }

        $assignments = $assignments->orderBy('assigned_number')
            ->paginate($request->input('per_page', 30));

        return SecretAssignmentListResource::collection($assignments);
    }

    public function secretAssignmentFilters(): JsonResponse
    {
        $years = StudentSecretAssignment::distinct()
            ->orderBy('academic_year')
            ->pluck('academic_year');

        $semesters = StudentSecretAssignment::whereNotNull('semester')
            ->distinct()
            ->orderBy('semester')
            ->pluck('semester');

        return response()->json([
            'academic_year' => $years,
            'semester' => $semesters,
        ]);
    }

    public function secondRoundStudents(Request $request): JsonResource
    {
        $query = PromotionBatchStudent::where('decision', 'دور_ثاني')
            ->whereNull('second_round_passed')
            ->where('rolled_back', false)
            ->with(['student', 'batch', 'student.secretAssignments']);

        if ($request->filled('academic_year')) {
            $query->whereHas('batch', fn ($q) => $q->where('from_academic_year', $request->input('academic_year')));
        }

        return SecondRoundStudentResource::collection(
            $query->paginate($request->input('per_page', 30))
        );
    }

    public function secondRoundFilters(): JsonResponse
    {
        $years = PromotionBatch::whereHas('batchStudents', fn ($q) => $q->where('decision', 'دور_ثاني')->whereNull('second_round_passed')->where('rolled_back', false)
        )->distinct()->orderBy('from_academic_year')->pluck('from_academic_year');

        return response()->json(['academic_year' => $years]);
    }

    public function promoteSecondRound(Request $request, Student $student, PromotionEngineService $engine): JsonResponse
    {
        $batchStudent = PromotionBatchStudent::where('student_id', $student->id)
            ->where('decision', 'دور_ثاني')
            ->whereNull('second_round_passed')
            ->where('rolled_back', false)
            ->with('batch')
            ->firstOrFail();

        $engine->resolveSecondRound($batchStudent->batch, $student);
        $batchStudent->refresh();

        return response()->json([
            'message' => $batchStudent->second_round_passed
                ? 'تم تسجيل نجاح الطالب في الدور الثاني بنجاح'
                : 'تم تسجيل رسوب الطالب في الدور الثاني',
            'second_round_passed' => (bool) $batchStudent->second_round_passed,
        ]);
    }

    public function studentsByNameFilters(): JsonResponse
    {
        $activeAcademicYear = AcademicYear::activeCached()?->name;

        $activeStudentsQuery = Student::query()
            ->active()
            ->whereHas('classroom', fn ($q) => $q->where('academic_year', $activeAcademicYear));

        $levels = (clone $activeStudentsQuery)
            ->distinct()
            ->whereNotNull('level')
            ->orderBy('level')
            ->pluck('level');
        $grades = Grade::select('grade', 'name')->orderBy('grade')->get();
        $languages = (clone $activeStudentsQuery)
            ->distinct()
            ->whereNotNull('language')
            ->orderBy('language')
            ->pluck('language');

        return response()->json([
            'level' => $levels,
            'grade' => $grades->map(fn ($g) => ['id' => $g->grade, 'name' => $g->name]),
            'language' => $languages,
        ]);
    }

    public function studentsByName(Request $request): JsonResponse
    {
        $search = $request->input('search');
        $level = $request->input('level');
        $grade = $request->input('grade');
        $language = $request->input('language');
        $academicYear = AcademicYear::activeCached()?->name;
        $semester = $request->input('semester');

        $students = Student::query()
            ->active()
            ->whereHas('classroom', fn ($q) => $q->where('academic_year', $academicYear))
            ->when($search, fn ($q) => $q->searchByFullName($search))
            ->when($level, fn ($q) => is_array($level) ? $q->whereIn('level', $level) : $q->where('level', $level))
            ->when($grade, fn ($q) => is_array($grade) ? $q->whereIn('grade', $grade) : $q->where('grade', $grade))
            ->when($language, fn ($q) => is_array($language) ? $q->whereIn('language', $language) : $q->where('language', $language))
            ->with(['secretAssignments' => fn ($q) => $q->where('academic_year', $academicYear), 'parents'])
            ->orderBy('name_in_arabic')
            ->paginate($request->input('per_page', 30));

        $gradeNames = Grade::pluck('name', 'grade');

        $data = $students->map(function ($student) use ($semester, $academicYear, $gradeNames) {
            $secretNumber = $student->secretAssignments->first();

            // If semester is provided, use the scoped lookup
            if ($semester) {
                $secretNumber = StudentSecretAssignment::forScope($academicYear, Semester::normalize($semester))
                    ->where('student_id', $student->id)
                    ->first();
            }

            return [
                'id' => $student->id,
                'name_in_arabic' => $student->full_name,
                'grade' => $student->grade,
                'grade_name' => $gradeNames->get($student->grade),
                'level' => $student->level,
                'language' => $student->language,
                'secret_number' => $secretNumber?->assigned_number,
            ];
        });

        return response()->json([
            'data' => $data,
            'meta' => [
                'current_page' => $students->currentPage(),
                'last_page' => $students->lastPage(),
                'per_page' => $students->perPage(),
                'total' => $students->total(),
                'links' => $students->linkCollection(),
            ],
        ]);
    }
}
