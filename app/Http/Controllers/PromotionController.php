<?php

namespace App\Http\Controllers;

use App\Http\Requests\Promotion\ExecutePromotionRequest;
use App\Http\Requests\Promotion\PreviewPromotionRequest;
use App\Http\Requests\Promotion\ResolveSupplementaryExamRequest;
use App\Http\Resources\PromotionBatchResource;
use App\Models\AcademicYear;
use App\Models\PromotionBatch;
use App\Models\Student;
use App\Services\Promotion\PromotionEligibilityService;
use App\Services\Promotion\PromotionEngineService;
use App\Services\Promotion\RollbackService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use RuntimeException;

class PromotionController extends Controller
{
    public function __construct(
        private PromotionEngineService $engine,
        private RollbackService $rollback,
    ) {}

    public function preview(PreviewPromotionRequest $request): JsonResponse
    {
        $results = $this->engine->preview(
            $request->input('from_year'),
            (int) $request->input('grade'),
            $request->input('language'),
        );

        $breakdown = [
            'passed' => 0,
            'دور_ثاني_eligible' => 0,
            'graduated' => 0,
            'total' => $results->count(),
        ];

        $students = $results->map(function ($result) use (&$breakdown) {
            $breakdown[$result['category']] = ($breakdown[$result['category']] ?? 0) + 1;

            return [
                'id' => $result['student']->id,
                'name' => $result['student']->name_in_arabic,
                'language' => $result['student']->language,
                'grade' => $result['student']->grade,
                'category' => $result['category'],
                'subjects' => $result['subjects']->map(fn ($s) => [
                    'subject_name' => $s['subject_name'],
                    'total_marks' => $s['total_marks'],
                    'min_marks' => $s['min_marks'],
                    'passed' => $s['passed'],
                ]),
            ];
        });

        return response()->json([
            'breakdown' => $breakdown,
            'students' => $students,
        ]);
    }

    public function execute(ExecutePromotionRequest $request): JsonResponse
    {
        $grade = (int) $request->input('grade');
        $fromYear = $request->input('from_academic_year');

        $incomplete = $this->engine->validateMarksCompleteness($grade, $fromYear);
        if ($incomplete) {
            return response()->json([
                'message' => 'يجب تسجيل درجات الدور الأول لجميع المواد قبل تنفيذ الترقية',
                'errors' => [
                    'marks_incomplete' => $incomplete->values()->toArray(),
                ],
            ], 422);
        }

        try {
            $batch = $this->engine->execute(
                $fromYear,
                $grade,
                $request->input('student_ids'),
                $request->user(),
            );
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'batch' => new PromotionBatchResource($batch->load('batchStudents.student.parents')),
        ], 201);
    }

    public function resolveSupplementaryExam(ResolveSupplementaryExamRequest $request): JsonResponse
    {
        $batch = PromotionBatch::findOrFail($request->input('promotion_batch_id'));
        $student = Student::findOrFail($request->input('student_id'));

        $this->engine->resolveSecondRound(
            $batch,
            $student,
            $request->input('results', []) ?? [],
        );

        return response()->json(['message' => 'تم تحديث نتيجة الدور الثاني بنجاح']);
    }

    public function delete(PromotionBatch $batch): JsonResponse
    {
        if ($batch->status !== 'pending') {
            return response()->json(['message' => 'يمكن حذف الدفعات المعلقة فقط'], 422);
        }

        $batch->delete();

        return response()->json(['message' => 'تم حذف دفعة الترقية بنجاح']);
    }

    public function finalize(PromotionBatch $batch, Request $request): JsonResponse
    {
        if ($batch->status !== 'pending') {
            return response()->json(['message' => 'هذه الدفعة غير جاهزة للإنهاء'], 422);
        }

        $config = $request->validate([
            'group_by_gender' => 'boolean',
            'top_student_count' => 'integer|min:0',
        ]);

        try {
            $this->engine->finalize($batch, $config);
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'batch' => new PromotionBatchResource($batch->fresh()->load('batchStudents.student.parents')),
        ]);
    }

    public function supplementarySubjects(PromotionBatch $batch, Student $student): JsonResponse
    {
        $fromYear = AcademicYear::where('name', $batch->from_academic_year)->firstOrFail();

        $eligibility = app(PromotionEligibilityService::class);
        $first = $eligibility->evaluateStudent($student, $fromYear, 'first');
        $second = $eligibility->evaluateStudent($student, $fromYear, 'second');
        $secondByGs = $second['subjects']->keyBy('grade_subject_id');

        $subjects = $first['subjects']->map(function ($s) use ($secondByGs) {
            $secondRow = $secondByGs->get($s['grade_subject_id']);
            $passedFirst = (bool) $s['passed'];
            $resolvedPassed = $passedFirst || ($secondRow !== null && (bool) $secondRow['passed']);

            return [
                'grade_subject_id' => $s['grade_subject_id'],
                'subject_name' => $s['subject_name'],
                'total_marks' => $s['total_marks'],
                'min_marks' => $s['min_marks'],
                'passed' => $passedFirst,
                'second_round_marks' => $secondRow['total_marks'] ?? 0,
                'resolved_passed' => $resolvedPassed,
            ];
        })->values();

        return response()->json(['subjects' => $subjects]);
    }

    public function rollback(PromotionBatch $batch, Request $request): JsonResponse
    {
        if ($batch->status === 'rolled_back') {
            return response()->json(['message' => 'هذه الدفعة تم التراجع عنها بالفعل'], 422);
        }

        $this->rollback->rollback($batch, $request->user());

        return response()->json(['message' => 'تم التراجع عن الترقية بنجاح']);
    }

    public function batches(Request $request): JsonResource
    {
        $query = PromotionBatch::withCount('batchStudents')->with('creator');

        if ($request->has('from_academic_year')) {
            $query->where('from_academic_year', $request->input('from_academic_year'));
        }

        if ($request->has('status')) {
            $query->where('status', $request->input('status'));
        }

        $batches = $query->orderBy('created_at', 'desc')
            ->paginate($request->input('per_page', 30));

        return PromotionBatchResource::collection($batches);
    }

    public function showBatch(PromotionBatch $batch): PromotionBatchResource
    {
        return new PromotionBatchResource(
            $batch->load(['batchStudents.student.parents', 'creator', 'rollbacker'])
        );
    }
}
