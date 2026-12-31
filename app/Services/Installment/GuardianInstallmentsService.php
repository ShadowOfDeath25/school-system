<?php

namespace App\Services\Installment;

use App\Enums\InstallmentStatus;
use App\Models\Guardian;
use App\Models\InstallmentPlan;
use App\Models\Student;
use App\Services\StudentPaymentsService;
use Carbon\Carbon;

class GuardianInstallmentsService
{
    public const STATUS_FILTERS = ['all', 'unpaid', 'overdue', 'paid', 'upcoming'];

    public const STATUS_FILTER_LABELS = [
        'all' => 'الكل',
        'unpaid' => 'غير مسدد',
        'overdue' => 'متأخر',
        'paid' => 'مسدد',
        'upcoming' => 'قادم',
    ];

    public function __construct(
        private readonly StudentPaymentsService $paymentsService,
        private readonly InstallmentScheduleGenerator $generator,
    ) {}

    public function getGuardianInstallments(
        Guardian $guardian,
        string $academicYear,
        ?string $statusFilter = null,
        ?Carbon $asOf = null,
    ): array {
        $effectiveAsOf = Carbon::createFromFormat(
            'Y-m-d',
            $this->generator->normalizeCalendarDate($asOf),
            InstallmentScheduleGenerator::BUSINESS_TIMEZONE
        )->startOfDay();
        $filter = $statusFilter && in_array($statusFilter, self::STATUS_FILTERS, true)
            ? $statusFilter
            : 'all';

        $children = Student::query()
            ->where(function ($q) use ($guardian) {
                $q->where('guardian_id', $guardian->id)
                    ->orWhereHas('parents', fn ($pq) => $pq->where('parents.id', $guardian->id));
            })
            ->with(['classroom', 'parents', 'guardian'])
            ->orderByRaw('withdrawn asc')
            ->orderBy('name_in_arabic')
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

        $allInstallments = [];
        $childrenData = [];

        $totalScheduled = 0.0;
        $totalPaid = 0.0;
        $totalRemaining = 0.0;
        $overdueCount = 0;
        $overdueAmount = 0.0;
        $upcomingCount = 0;
        $upcomingAmount = 0.0;
        $nextDueDate = null;
        $childrenWithPlanCount = 0;
        $childrenWithoutPlanCount = 0;

        foreach ($children as $student) {
            $payments = $this->paymentsService->getStudentPayments($student, $academicYear);
            $actualRemaining = round(max(0.0, (float) ($payments['total']['remaining'] ?? 0)), 2);
            $plan = $activePlans->get($student->id);
            $isPaused = (bool) ($student->withdrawn || $student->transferred_out);

            if (! $plan) {
                $childrenWithoutPlanCount++;
                $childrenData[] = [
                    'id' => $student->id,
                    'reg_number' => $student->reg_number,
                    'name' => $student->full_name,
                    'level' => $student->classroom?->level ?? $student->level,
                    'grade' => $student->classroom?->grade ?? $student->grade,
                    'classroom' => $student->classroom?->name,
                    'classroom_display' => $this->formatClassroomDisplay($student),
                    'withdrawn' => (bool) $student->withdrawn,
                    'transferred_out' => (bool) $student->transferred_out,
                    'is_paused' => $isPaused,
                    'has_plan' => false,
                    'plan_id' => null,
                    'schedule_type' => null,
                    'schedule_type_label' => null,
                    'grace_days' => 0,
                    'actual_remaining' => $actualRemaining,
                    'total_scheduled' => 0.0,
                    'total_paid' => 0.0,
                    'total_remaining' => 0.0,
                    'overdue_count' => 0,
                    'overdue_amount' => 0.0,
                    'drift' => 0.0,
                    'installments' => [],
                ];

                continue;
            }

            $childrenWithPlanCount++;
            $sorted = $plan->installments->sortBy([
                ['due_date', 'asc'],
                ['sequence', 'asc'],
                ['id', 'asc'],
            ])->values();

            $childScheduled = 0.0;
            $childPaid = 0.0;
            $childRemaining = 0.0;
            $childOverdueCount = 0;
            $childOverdueAmount = 0.0;
            $childInstallments = [];

            foreach ($sorted as $inst) {
                $amount = (float) $inst->amount;
                $paid = (float) $inst->paid_amount;
                $remaining = round(max(0.0, $amount - $paid), 2);
                $status = $this->generator->computeStatus($amount, $paid, $inst->due_date, (int) $plan->grace_days, $effectiveAsOf);
                $dueDateStr = $inst->due_date->toDateString();

                $childScheduled += $amount;
                $childPaid += $paid;
                $childRemaining += $remaining;

                $totalScheduled += $amount;
                $totalPaid += $paid;
                $totalRemaining += $remaining;

                if ($status === InstallmentStatus::Overdue) {
                    $childOverdueCount++;
                    $childOverdueAmount += $remaining;
                    $overdueCount++;
                    $overdueAmount += $remaining;
                } elseif ($status !== InstallmentStatus::Paid) {
                    $upcomingCount++;
                    $upcomingAmount += $remaining;
                }

                if ($status !== InstallmentStatus::Paid && ($nextDueDate === null || $dueDateStr < $nextDueDate)) {
                    $nextDueDate = $dueDateStr;
                }

                $row = [
                    'id' => $inst->id,
                    'installment_plan_id' => $plan->id,
                    'student_id' => $student->id,
                    'student_name' => $student->full_name,
                    'reg_number' => $student->reg_number,
                    'level' => $student->classroom?->level ?? $student->level,
                    'grade' => $student->classroom?->grade ?? $student->grade,
                    'classroom' => $student->classroom?->name,
                    'classroom_display' => $this->formatClassroomDisplay($student),
                    'is_paused' => $isPaused,
                    'withdrawn' => (bool) $student->withdrawn,
                    'transferred_out' => (bool) $student->transferred_out,
                    'sequence' => $inst->sequence,
                    'due_date' => $dueDateStr,
                    'grace_days' => (int) $plan->grace_days,
                    'amount' => $amount,
                    'paid_amount' => $paid,
                    'remaining' => $remaining,
                    'paid_at' => $inst->paid_at?->toDateString(),
                    'status' => $status->value,
                    'status_label' => $status->label(),
                    'is_partially_paid' => $this->generator->isPartiallyPaid($amount, $paid),
                    'notes' => $inst->notes,
                ];

                $childInstallments[] = $row;
                $allInstallments[] = $row;
            }

            $childScheduled = round($childScheduled, 2);
            $childPaid = round($childPaid, 2);
            $childRemaining = round($childRemaining, 2);

            $childrenData[] = [
                'id' => $student->id,
                'reg_number' => $student->reg_number,
                'name' => $student->full_name,
                'level' => $student->classroom?->level ?? $student->level,
                'grade' => $student->classroom?->grade ?? $student->grade,
                'classroom' => $student->classroom?->name,
                'classroom_display' => $this->formatClassroomDisplay($student),
                'withdrawn' => (bool) $student->withdrawn,
                'transferred_out' => (bool) $student->transferred_out,
                'is_paused' => $isPaused,
                'has_plan' => true,
                'plan_id' => $plan->id,
                'schedule_type' => $plan->schedule_type->value,
                'schedule_type_label' => $plan->schedule_type->label(),
                'grace_days' => (int) $plan->grace_days,
                'actual_remaining' => $actualRemaining,
                'total_scheduled' => $childScheduled,
                'total_paid' => $childPaid,
                'total_remaining' => $childRemaining,
                'overdue_count' => $childOverdueCount,
                'overdue_amount' => round($childOverdueAmount, 2),
                'drift' => round($actualRemaining - $childRemaining, 2),
                'installments' => $childInstallments,
            ];
        }

        usort($allInstallments, fn (array $a, array $b) => [$a['due_date'], $a['student_id'], $a['sequence']] <=> [$b['due_date'], $b['student_id'], $b['sequence']]);

        $filteredInstallments = match ($filter) {
            'unpaid' => array_values(array_filter($allInstallments, fn (array $r) => $r['status'] !== InstallmentStatus::Paid->value)),
            'overdue' => array_values(array_filter($allInstallments, fn (array $r) => $r['status'] === InstallmentStatus::Overdue->value)),
            'paid' => array_values(array_filter($allInstallments, fn (array $r) => $r['status'] === InstallmentStatus::Paid->value)),
            'upcoming' => array_values(array_filter($allInstallments, fn (array $r) => ! in_array($r['status'], [InstallmentStatus::Paid->value, InstallmentStatus::Overdue->value], true))),
            default => $allInstallments,
        };

        return [
            'parent' => [
                'id' => $guardian->id,
                'name' => $guardian->name,
                'nid' => $guardian->nid,
                'phone_number' => $guardian->phone_number,
            ],
            'academic_year' => $academicYear,
            'status_filter' => $filter,
            'status_filter_label' => self::STATUS_FILTER_LABELS[$filter] ?? $filter,
            'as_of' => $effectiveAsOf->toDateString(),
            'summary' => [
                'total_scheduled' => round($totalScheduled, 2),
                'total_paid' => round($totalPaid, 2),
                'total_remaining' => round($totalRemaining, 2),
                'overdue_count' => $overdueCount,
                'overdue_amount' => round($overdueAmount, 2),
                'upcoming_count' => $upcomingCount,
                'upcoming_amount' => round($upcomingAmount, 2),
                'next_due_date' => $nextDueDate,
                'children_with_plan_count' => $childrenWithPlanCount,
                'children_without_plan_count' => $childrenWithoutPlanCount,
            ],
            'installments' => $filteredInstallments,
            'children' => $childrenData,
        ];
    }

    private function formatClassroomDisplay(Student $student): string
    {
        return trim(implode(' ', array_filter([
            $student->classroom?->name,
            $student->classroom?->level ?? $student->level,
        ], fn ($v) => $v !== null && $v !== ''))) ?: '—';
    }
}
