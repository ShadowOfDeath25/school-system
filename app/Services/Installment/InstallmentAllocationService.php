<?php

namespace App\Services\Installment;

use App\Enums\PaymentType;
use App\Models\InstallmentAllocation;
use App\Models\InstallmentPaymentBatch;
use App\Models\InstallmentPlan;
use App\Models\Payment;
use App\Models\User;
use App\Services\StudentPaymentsService;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class InstallmentAllocationService
{
    public const PRIORITY_ORDER = [
        PaymentType::ADMINISTRATIVE,
        PaymentType::TUITION,
        PaymentType::BOOK,
        PaymentType::UNIFORM,
        PaymentType::ADDITIONAL,
        PaymentType::WITHDRAWAL,
    ];

    private static int $observerSuppressionDepth = 0;

    public function __construct(private readonly StudentPaymentsService $studentPaymentsService) {}

    public static function isObserverSuppressed(): bool
    {
        return self::$observerSuppressionDepth > 0;
    }

    public function withoutObserverReconciliation(callable $callback): mixed
    {
        self::$observerSuppressionDepth++;

        try {
            return $callback();
        } finally {
            self::$observerSuppressionDepth--;
        }
    }

    public function collectPayment(
        InstallmentPlan $plan,
        float $amount,
        string $paymentDate,
        ?string $notes = null,
        bool $isDownPayment = false,
        ?User $actor = null,
    ): InstallmentPaymentBatch {
        $batch = DB::transaction(function () use ($plan, $amount, $paymentDate, $notes, $isDownPayment, $actor) {
            $lockedPlan = InstallmentPlan::whereKey($plan->id)->lockForUpdate()->firstOrFail();

            if ($lockedPlan->status !== 'active') {
                throw ValidationException::withMessages([
                    'plan' => ['لا يمكن تسجيل دفعة على خطة تقسيط غير نشطة'],
                ]);
            }

            $amountCents = (int) round($amount * 100);
            if ($amountCents <= 0) {
                throw ValidationException::withMessages([
                    'value' => ['يجب أن يكون المبلغ المدفوع أكبر من صفر'],
                ]);
            }

            $student = $lockedPlan->student()->with('classroom')->firstOrFail();
            $paymentsSummary = $this->studentPaymentsService->getStudentPayments($student, $lockedPlan->academic_year);

            $remainingByType = [];
            $totalRemainingCents = 0;

            foreach (self::PRIORITY_ORDER as $type) {
                if ($type === PaymentType::WITHDRAWAL && ! $student->withdrawn) {
                    continue;
                }

                $remaining = max(0.0, (float) ($paymentsSummary['remaining'][$type->value] ?? 0));
                $cents = (int) round($remaining * 100);
                if ($cents > 0) {
                    $remainingByType[$type->value] = $cents;
                    $totalRemainingCents += $cents;
                }
            }

            $netRemainingCents = max(0, (int) round(((float) ($paymentsSummary['total']['remaining'] ?? 0)) * 100));
            $totalRemainingCents = min($totalRemainingCents, $netRemainingCents);

            if ($amountCents > $totalRemainingCents) {
                throw ValidationException::withMessages([
                    'value' => ['المبلغ المدفوع يتجاوز إجمالي المتبقي على الطالب'],
                ]);
            }

            $batch = $this->withoutObserverReconciliation(function () use (
                $lockedPlan,
                $student,
                $amountCents,
                $paymentDate,
                $notes,
                $isDownPayment,
                $remainingByType,
                $actor
            ) {
                $normalizedDate = Carbon::parse($paymentDate)->toDateString();

                $batch = InstallmentPaymentBatch::create([
                    'installment_plan_id' => $lockedPlan->id,
                    'student_id' => $student->id,
                    'academic_year' => $lockedPlan->academic_year,
                    'total_amount' => round($amountCents / 100, 2),
                    'payment_date' => $normalizedDate,
                    'is_down_payment' => $isDownPayment,
                    'recipient_id' => $actor?->id ?? auth()->id(),
                    'notes' => $notes,
                ]);

                $unallocatedCents = $amountCents;
                $level = $student->classroom?->level ?? $student->level ?? '';

                foreach ($remainingByType as $typeValue => $typeRemainingCents) {
                    if ($unallocatedCents <= 0) {
                        break;
                    }

                    $sliceCents = min($unallocatedCents, $typeRemainingCents);
                    Payment::create([
                        'academic_year' => $lockedPlan->academic_year,
                        'type' => $typeValue,
                        'value' => round($sliceCents / 100, 2),
                        'student_id' => $student->id,
                        'level' => $level,
                        'date' => $normalizedDate,
                        'installment_payment_batch_id' => $batch->id,
                    ]);

                    $unallocatedCents -= $sliceCents;
                }

                return $batch;
            });

            if (! $isDownPayment) {
                $this->reconcilePlan($lockedPlan);
            }

            return $batch;
        });

        return $batch->load(['payments', 'recipient', 'student.classroom', 'student.parents', 'student.guardian']);
    }

    public function reconcileForStudentYear(int $studentId, string $academicYear): void
    {
        $plan = InstallmentPlan::query()
            ->active()
            ->where('student_id', $studentId)
            ->where('academic_year', $academicYear)
            ->first();

        if (! $plan) {
            return;
        }

        $this->reconcilePlan($plan);
    }

    public function reconcilePlan(InstallmentPlan $plan): void
    {
        DB::transaction(function () use ($plan) {
            $plan = InstallmentPlan::whereKey($plan->id)->lockForUpdate()->firstOrFail();
            InstallmentAllocation::where('installment_plan_id', $plan->id)->delete();

            $installments = $plan->installments()
                ->orderBy('due_date')
                ->orderBy('sequence')
                ->orderBy('id')
                ->get();

            if ($installments->isEmpty()) {
                return;
            }

            $watermarkId = (int) ($plan->payments_watermark_id ?? 0);

            $payments = Payment::query()
                ->where('student_id', $plan->student_id)
                ->where('academic_year', $plan->academic_year)
                ->where('id', '>', $watermarkId)
                ->whereDoesntHave('installmentPaymentBatch', fn ($q) => $q->where('is_down_payment', true))
                ->orderBy('date')
                ->orderBy('id')
                ->get();

            $paymentQueue = $payments->map(fn (Payment $payment) => [
                'id' => $payment->id,
                'date' => Carbon::parse($payment->date)->toDateString(),
                'remaining_cents' => max(0, (int) round(((float) $payment->value) * 100)),
            ])->values()->all();

            $allocationsToInsert = [];
            $now = now();
            $paymentIndex = 0;
            $paymentCount = count($paymentQueue);

            foreach ($installments as $installment) {
                $amountCents = (int) round(((float) $installment->amount) * 100);
                $neededCents = $amountCents;
                $paidCents = 0;
                $completedAt = null;

                while ($neededCents > 0 && $paymentIndex < $paymentCount) {
                    if ($paymentQueue[$paymentIndex]['remaining_cents'] <= 0) {
                        $paymentIndex++;

                        continue;
                    }

                    $sliceCents = min($neededCents, $paymentQueue[$paymentIndex]['remaining_cents']);
                    $paymentQueue[$paymentIndex]['remaining_cents'] -= $sliceCents;
                    $neededCents -= $sliceCents;
                    $paidCents += $sliceCents;

                    $allocationsToInsert[] = [
                        'installment_plan_id' => $plan->id,
                        'installment_id' => $installment->id,
                        'payment_id' => $paymentQueue[$paymentIndex]['id'],
                        'amount' => round($sliceCents / 100, 2),
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];

                    if ($paidCents >= $amountCents) {
                        $completedAt = $paymentQueue[$paymentIndex]['date'];
                    }

                    if ($paymentQueue[$paymentIndex]['remaining_cents'] <= 0) {
                        $paymentIndex++;
                    }
                }

                $newPaidAmount = round($paidCents / 100, 2);
                $currentPaidAt = $installment->paid_at?->toDateString();

                if (abs(((float) $installment->paid_amount) - $newPaidAmount) > 0.0001 || $currentPaidAt !== $completedAt) {
                    $installment->forceFill([
                        'paid_amount' => $newPaidAmount,
                        'paid_at' => $completedAt,
                    ])->save();
                }
            }

            if (! empty($allocationsToInsert)) {
                InstallmentAllocation::insert($allocationsToInsert);
            }
        });
    }
}
