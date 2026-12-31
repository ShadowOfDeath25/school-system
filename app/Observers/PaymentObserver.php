<?php

namespace App\Observers;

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

        if ($payment->student_id && $payment->academic_year) {
            app(InstallmentAllocationService::class)
                ->reconcileForStudentYear((int) $payment->student_id, (string) $payment->academic_year);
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
