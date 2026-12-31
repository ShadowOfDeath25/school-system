<?php

namespace App\Observers;

use App\Models\InstallmentPaymentBatch;
use App\Models\InstallmentPlan;
use App\Models\Payment;
use App\Services\Installment\InstallmentAllocationService;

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

    public function updated(Payment $payment): void
    {
        if (InstallmentAllocationService::isObserverSuppressed()) {
            return;
        }

        $this->syncBatchTotals($payment->getOriginal('installment_payment_batch_id'));
        $this->syncBatchTotals($payment->installment_payment_batch_id);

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

        $batch = InstallmentPaymentBatch::find($batchId);
        if (! $batch) {
            return;
        }

        $newTotal = round((float) $batch->payments()->sum('value'), 2);
        $planId = $batch->installment_plan_id;
        $isDownPayment = (bool) $batch->is_down_payment;

        if ($newTotal <= 0.001) {
            $batch->delete();
        } else {
            $batch->forceFill(['total_amount' => $newTotal])->save();
        }

        if ($isDownPayment && $planId) {
            $plan = InstallmentPlan::find($planId);
            if ($plan) {
                $downTotal = round((float) $plan->paymentBatches()->where('is_down_payment', true)->sum('total_amount'), 2);
                $plan->forceFill(['down_payment_amount' => $downTotal])->save();
            }
        }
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
