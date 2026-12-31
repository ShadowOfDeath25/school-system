<?php

namespace App\Observers;

use App\Models\InstallmentPaymentBatch;
use App\Models\InstallmentPlan;
use App\Models\Payment;
use App\Services\Installment\InstallmentAllocationService;
use Illuminate\Support\Facades\DB;

class PaymentObserver
{
    public function created(Payment $payment): void
    {
        if (InstallmentAllocationService::isObserverSuppressed()) {
            return;
        }

        if ($payment->student_id && $payment->academic_year) {
            app(InstallmentAllocationService::class)
                ->reconcileForStudentYear((int) $payment->student_id, (string) $payment->academic_year);
        }
    }

    public function updating(Payment $payment): void
    {
        if (InstallmentAllocationService::isObserverSuppressed()) {
            return;
        }

        if (
            $payment->installment_payment_batch_id
            && ($payment->isDirty('student_id') || $payment->isDirty('academic_year'))
        ) {
            $payment->installment_payment_batch_id = null;
        }
    }

    public function updated(Payment $payment): void
    {
        if (InstallmentAllocationService::isObserverSuppressed()) {
            return;
        }

        $originalBatchId = $payment->getOriginal('installment_payment_batch_id');
        $newBatchId = $payment->installment_payment_batch_id;
        $this->syncBatchTotals($originalBatchId);
        if ($newBatchId && $newBatchId !== $originalBatchId) {
            $this->syncBatchTotals($newBatchId);
        }

        $service = app(InstallmentAllocationService::class);
        $originalStudentId = $payment->getOriginal('student_id');
        $originalAcademicYear = $payment->getOriginal('academic_year');

        if (
            $originalStudentId
            && $originalAcademicYear
            && ((int) $originalStudentId !== (int) $payment->student_id || (string) $originalAcademicYear !== (string) $payment->academic_year)
        ) {
            $service->reconcileForStudentYear((int) $originalStudentId, (string) $originalAcademicYear);
        }

        if ($payment->student_id && $payment->academic_year) {
            $service->reconcileForStudentYear((int) $payment->student_id, (string) $payment->academic_year);
        }
    }

    public function deleted(Payment $payment): void
    {
        if (InstallmentAllocationService::isObserverSuppressed()) {
            return;
        }

        $this->syncBatchTotals($payment->installment_payment_batch_id);

        if ($payment->student_id && $payment->academic_year) {
            app(InstallmentAllocationService::class)
                ->reconcileForStudentYear((int) $payment->student_id, (string) $payment->academic_year);
        }
    }

    private function syncBatchTotals(?int $batchId): void
    {
        if (! $batchId) {
            return;
        }

        DB::transaction(function () use ($batchId) {
            $batch = InstallmentPaymentBatch::whereKey($batchId)->lockForUpdate()->first();
            if (! $batch) {
                return;
            }

            $scopedPayments = $batch->payments()
                ->where('student_id', $batch->student_id)
                ->where('academic_year', $batch->academic_year);

            $remainingCount = (clone $scopedPayments)->count();
            $newTotal = round(max(0.0, (float) (clone $scopedPayments)->sum('value')), 2);
            $planId = $batch->installment_plan_id;
            $isDownPayment = (bool) $batch->is_down_payment;

            if ($remainingCount === 0) {
                $batch->delete();
            } else {
                $batch->forceFill(['total_amount' => $newTotal])->save();
            }

            if ($isDownPayment && $planId) {
                $plan = InstallmentPlan::whereKey($planId)->lockForUpdate()->first();
                if ($plan) {
                    $downTotal = round((float) $plan->paymentBatches()->where('is_down_payment', true)->sum('total_amount'), 2);
                    $plan->forceFill(['down_payment_amount' => $downTotal])->save();
                }
            }
        });
    }

    public function restored(Payment $payment): void
    {
        //
    }

    public function forceDeleted(Payment $payment): void
    {
        //
    }

    public function creating(Payment $payment): void
    {
        $payment->recipient()->associate(auth()->user());
    }
}
