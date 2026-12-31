<?php

namespace App\Services;

use App\Enums\InstallmentStatus;
use App\Models\Guardian;
use App\Models\InstallmentPlan;
use App\Models\Student;
use App\Services\Installment\InstallmentScheduleGenerator;

class GuardianDuesService
{
    public function __construct(
        private readonly StudentPaymentsService $paymentsService,
        private readonly InstallmentScheduleGenerator $scheduleGenerator,
    ) {}

    public function getGuardianDues(Guardian $guardian, string $academicYear): array
    {
        $children = Student::query()
            ->where(function ($q) use ($guardian) {
                $q->where('guardian_id', $guardian->id)
                    ->orWhereHas('parents', fn ($pq) => $pq->where('parents.id', $guardian->id));
            })
            ->with(['classroom', 'parents', 'guardian'])
            ->orderByRaw('withdrawn asc')
            ->get();

        $activePlans = $children->isEmpty()
            ? collect()
            : InstallmentPlan::query()
                ->active()
                ->where('academic_year', $academicYear)
                ->whereIn('student_id', $children->pluck('id'))
                ->with(['installments'])
                ->get()
                ->keyBy('student_id');

        $childrenData = $children->map(
            fn (Student $student) => $this->buildChild($student, $academicYear, $activePlans->get($student->id))
        )->values()->all();

        $total = ['required' => 0.0, 'paid' => 0.0, 'exemptions' => 0.0, 'remaining' => 0.0];
        foreach ($childrenData as $child) {
            foreach (['required', 'paid', 'exemptions', 'remaining'] as $key) {
                $total[$key] += $child['total'][$key];
            }
        }

        return [
            'children' => $childrenData,
            'total' => $total,
        ];
    }

    private function buildChild(Student $student, string $academicYear, ?InstallmentPlan $activePlan): array
    {
        $payments = $this->paymentsService->getStudentPayments($student, $academicYear);
        $types = StudentPaymentsService::PAYMENT_TYPES;
        // exemptions offset TUITION only (matches existing service behavior)
        $exemptions = (float) ($payments['exemptions']['exemptions'] ?? 0);

        $lines = [];
        $total = ['required' => 0.0, 'paid' => 0.0, 'exemptions' => 0.0, 'remaining' => 0.0];
        foreach ($types as $label) {
            $required = (float) ($payments['required'][$label] ?? 0);
            $paid = (float) ($payments['paid'][$label] ?? 0);
            $remaining = (float) ($payments['remaining'][$label] ?? 0);

            if ($required == 0.0 && $remaining == 0.0) {
                continue;
            }

            $lineExemptions = 0.0;
            if ($label === $types['TUITION'] && $exemptions > 0) {
                $lineExemptions = min($exemptions, max($required - $paid, 0));
            }

            $lines[] = [
                'type' => $label,
                'required' => $required,
                'paid' => $paid,
                'exemptions' => $lineExemptions,
                'remaining' => $remaining,
            ];

            $total['required'] += $required;
            $total['paid'] += $paid;
            $total['exemptions'] += $lineExemptions;
            $total['remaining'] += $remaining;
        }

        $classroom = $student->classroom;

        return [
            'id' => $student->id,
            'name' => $student->full_name,
            'grade' => $classroom?->grade,
            'classroom' => $classroom?->name,
            'withdrawn' => (bool) $student->withdrawn,
            'lines' => $lines,
            'total' => $total,
            'installment_plan' => $activePlan
                ? $this->formatInstallmentPlan($activePlan, $student, (float) $total['remaining'])
                : null,
        ];
    }

    private function formatInstallmentPlan(InstallmentPlan $plan, Student $student, float $actualRemaining): array
    {
        $sorted = $plan->installments->sortBy([
            ['due_date', 'asc'],
            ['sequence', 'asc'],
            ['id', 'asc'],
        ])->values();

        $scheduledUnpaid = 0.0;
        $overdueAmount = 0.0;
        $overdueCount = 0;
        $rows = [];

        foreach ($sorted as $inst) {
            $amount = (float) $inst->amount;
            $paid = (float) $inst->paid_amount;
            $remaining = round(max(0.0, $amount - $paid), 2);
            $status = $this->scheduleGenerator->computeStatus($amount, $paid, $inst->due_date, (int) $plan->grace_days);

            $scheduledUnpaid += $remaining;
            if ($status === InstallmentStatus::Overdue) {
                $overdueAmount += $remaining;
                $overdueCount++;
            }

            $rows[] = [
                'sequence' => $inst->sequence,
                'due_date' => $inst->due_date->toDateString(),
                'amount' => $amount,
                'paid' => $paid,
                'remaining' => $remaining,
                'status' => $status->value,
                'status_label' => $status->label(),
            ];
        }

        return [
            'id' => $plan->id,
            'schedule_type' => $plan->schedule_type->value,
            'schedule_type_label' => $plan->schedule_type->label(),
            'grace_days' => (int) $plan->grace_days,
            'is_paused' => (bool) ($student->withdrawn || $student->transferred_out),
            'drift' => round($actualRemaining - round($scheduledUnpaid, 2), 2),
            'overdue_amount' => round($overdueAmount, 2),
            'overdue_count' => $overdueCount,
            'installments' => $rows,
        ];
    }
}
