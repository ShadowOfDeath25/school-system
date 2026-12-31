<?php

namespace App\Http\Controllers;

use App\Http\Requests\Installment\CollectInstallmentPaymentRequest;
use App\Http\Requests\Installment\PreviewInstallmentPlanRequest;
use App\Http\Requests\Installment\RebalanceInstallmentPlanRequest;
use App\Http\Requests\Installment\RegenerateInstallmentPlanRequest;
use App\Http\Requests\Installment\StoreInstallmentPlanRequest;
use App\Http\Requests\Installment\UpdateInstallmentsRequest;
use App\Http\Resources\InstallmentPaymentBatchResource;
use App\Models\InstallmentPaymentBatch;
use App\Models\InstallmentPlan;
use App\Models\Student;
use App\Services\Installment\InstallmentAllocationService;
use App\Services\Installment\InstallmentPlanService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Spatie\LaravelPdf\Enums\Orientation;
use Spatie\LaravelPdf\Facades\Pdf;

class InstallmentPlanController extends Controller
{
    public function __construct(
        private readonly InstallmentPlanService $planService,
        private readonly InstallmentAllocationService $allocationService,
    ) {}

    public function show(Request $request, Student $student): JsonResponse
    {
        $validated = $request->validate([
            'academic_year' => ['required', 'string', 'exists:academic_years,name'],
        ], [], [
            'academic_year' => 'العام الدراسي',
        ]);

        return response()->json(
            $this->planService->getPlanSummary($student, $validated['academic_year'])
        );
    }

    public function preview(PreviewInstallmentPlanRequest $request, Student $student): JsonResponse
    {
        $validated = $request->validated();

        return response()->json(
            $this->planService->previewSchedule($student, $validated['academic_year'], $validated)
        );
    }

    public function store(StoreInstallmentPlanRequest $request, Student $student): JsonResponse
    {
        $result = $this->planService->createPlan($student, $request->validated(), $request->user());
        $summary = $this->planService->getPlanSummary($student, $request->validated('academic_year'));

        return response()->json([
            'plan' => $summary['active_plan'],
            'down_payment_batch' => $result['down_payment_batch']
                ? (new InstallmentPaymentBatchResource($result['down_payment_batch']))->resolve($request)
                : null,
        ], 201);
    }

    public function updateInstallments(UpdateInstallmentsRequest $request, InstallmentPlan $plan): JsonResponse
    {
        $validated = $request->validated();

        $updated = $this->planService->updateInstallments(
            plan: $plan,
            rows: $validated['installments'],
            graceDays: array_key_exists('grace_days', $validated) ? (int) $validated['grace_days'] : null,
            notes: array_key_exists('notes', $validated) ? $validated['notes'] : null,
        );

        $student = $updated->student()->with('classroom')->firstOrFail();
        $summary = $this->planService->getPlanSummary($student, $updated->academic_year);

        return response()->json($summary['active_plan']);
    }

    public function rebalance(RebalanceInstallmentPlanRequest $request, InstallmentPlan $plan): JsonResponse
    {
        $validated = $request->validated();

        $updated = $this->planService->rebalancePlan(
            plan: $plan,
            strategy: $validated['strategy'],
            appendDueDate: $validated['append_due_date'] ?? null,
        );

        $student = $updated->student()->with('classroom')->firstOrFail();
        $summary = $this->planService->getPlanSummary($student, $updated->academic_year);

        return response()->json($summary['active_plan']);
    }

    public function regenerate(RegenerateInstallmentPlanRequest $request, InstallmentPlan $plan): JsonResponse
    {
        $updated = $this->planService->regenerateRemaining($plan, $request->validated());
        $student = $updated->student()->with('classroom')->firstOrFail();
        $summary = $this->planService->getPlanSummary($student, $updated->academic_year);

        return response()->json($summary['active_plan']);
    }

    public function cancel(Request $request, InstallmentPlan $plan): JsonResponse
    {
        $cancelled = $this->planService->cancelPlan($plan, $request->user());

        return response()->json([
            'id' => $cancelled->id,
            'status' => $cancelled->status,
            'cancelled_at' => $cancelled->cancelled_at?->toISOString(),
        ]);
    }

    public function collectPayment(CollectInstallmentPaymentRequest $request, InstallmentPlan $plan): JsonResponse
    {
        $validated = $request->validated();

        $batch = $this->allocationService->collectPayment(
            plan: $plan,
            amount: (float) $validated['value'],
            paymentDate: $validated['date'],
            notes: $validated['notes'] ?? null,
        );

        return (new InstallmentPaymentBatchResource($batch))->response()->setStatusCode(201);
    }

    public function showBatch(InstallmentPaymentBatch $batch): InstallmentPaymentBatchResource
    {
        $batch->load(['payments', 'recipient', 'student.classroom', 'student.parents', 'student.guardian']);

        return new InstallmentPaymentBatchResource($batch);
    }

    public function pdf(InstallmentPlan $plan): JsonResponse
    {
        $student = $plan->student()->with(['classroom', 'parents', 'guardian'])->firstOrFail();
        $summary = $this->planService->getPlanSummary($student, $plan->academic_year);
        $formattedPlan = $summary['active_plan'] ?? $this->planService->formatPlan($plan->load('installments'), $student, (float) $summary['actual_remaining']);

        ['uuid' => $uuid, 'filePath' => $filePath] = generateReportUUID();

        Pdf::view('reports.installment_schedule', [
            'title' => 'جدول سداد الأقساط واتفاقية التقسيط',
            'student' => $student,
            'academicYear' => $plan->academic_year,
            'plan' => $formattedPlan,
            'payments' => $summary['student_payments'],
            'actualRemaining' => $summary['actual_remaining'],
            'guardian' => $student->guardian ?? $student->parents->first(),
            'phones' => $student->parentPhonesDisplay(),
        ])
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
