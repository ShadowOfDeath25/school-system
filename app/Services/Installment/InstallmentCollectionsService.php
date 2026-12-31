<?php

namespace App\Services\Installment;

use App\Models\Installment;
use App\Models\Student;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class InstallmentCollectionsService
{
    public const BUCKETS = [
        'overdue',
        'due_today',
        'due_this_week',
        'due_this_month',
        'all_unpaid',
    ];

    public const BUCKET_LABELS = [
        'overdue' => 'متأخر',
        'due_today' => 'مستحق اليوم',
        'due_this_week' => 'مستحق هذا الأسبوع',
        'due_this_month' => 'مستحق هذا الشهر',
        'all_unpaid' => 'كل الأقساط غير المسددة',
    ];

    public function __construct(private readonly InstallmentScheduleGenerator $generator) {}

    public function getCollections(array $filters): array
    {
        $asOf = Carbon::createFromFormat(
            'Y-m-d',
            $this->generator->normalizeCalendarDate($filters['as_of'] ?? null),
            InstallmentScheduleGenerator::BUSINESS_TIMEZONE
        )->startOfDay();
        $bucket = $filters['bucket'] ?? 'overdue';
        $perPage = max(1, min(100, (int) ($filters['per_page'] ?? 25)));

        $baseQuery = $this->buildBaseQuery($filters);
        $summary = $this->computeSummary(clone $baseQuery, $asOf);

        $bucketQuery = $this->applyBucket(clone $baseQuery, $bucket, $asOf)
            ->select('installments.*')
            ->orderBy('installments.due_date')
            ->orderBy('installments.sequence')
            ->orderBy('installments.id');

        $paginator = $bucketQuery->paginate($perPage);
        $rows = $paginator->getCollection()
            ->map(fn (Installment $installment) => $this->formatRow($installment, $asOf))
            ->values()
            ->all();

        return [
            'data' => $rows,
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
            'summary' => $summary,
        ];
    }

    public function getAllRowsForExport(array $filters): array
    {
        $asOf = Carbon::createFromFormat(
            'Y-m-d',
            $this->generator->normalizeCalendarDate($filters['as_of'] ?? null),
            InstallmentScheduleGenerator::BUSINESS_TIMEZONE
        )->startOfDay();
        $bucket = $filters['bucket'] ?? 'overdue';

        $query = $this->applyBucket($this->buildBaseQuery($filters), $bucket, $asOf)
            ->select('installments.*')
            ->orderBy('installments.due_date')
            ->orderBy('installments.sequence')
            ->orderBy('installments.id');

        /** @var Collection<int, Installment> $items */
        $items = $query->get();

        return [
            'rows' => $items->map(fn (Installment $installment) => $this->formatRow($installment, $asOf))->values()->all(),
            'bucket' => $bucket,
            'bucket_label' => self::BUCKET_LABELS[$bucket] ?? $bucket,
            'as_of' => $asOf->toDateString(),
            'academic_year' => $filters['academic_year'],
            'total_remaining' => round($items->sum(fn (Installment $i) => max(0.0, ((float) $i->amount) - ((float) $i->paid_amount))), 2),
        ];
    }

    private function buildBaseQuery(array $filters): Builder
    {
        $academicYear = $filters['academic_year'];
        $includeInactive = (bool) ($filters['include_inactive'] ?? false);

        $query = Installment::query()
            ->join('installment_plans', 'installment_plans.id', '=', 'installments.installment_plan_id')
            ->join('students', 'students.id', '=', 'installment_plans.student_id')
            ->leftJoin('classrooms', 'classrooms.id', '=', 'students.classroom_id')
            ->with([
                'plan',
                'plan.student.classroom',
                'plan.student.parents',
                'plan.student.guardian',
            ])
            ->where('installment_plans.status', 'active')
            ->where('installment_plans.academic_year', $academicYear)
            ->whereColumn('installments.paid_amount', '<', 'installments.amount');

        if (! $includeInactive) {
            $query->where(fn (Builder $q) => $q->whereNull('students.withdrawn')->orWhere('students.withdrawn', false))
                ->where(fn (Builder $q) => $q->whereNull('students.transferred_out')->orWhere('students.transferred_out', false));
        }

        if (! empty($filters['language'])) {
            $query->where('students.language', $filters['language']);
        }

        if (! empty($filters['level'])) {
            $query->where(function (Builder $q) use ($filters) {
                $q->where('classrooms.level', $filters['level'])
                    ->orWhere(function (Builder $sub) use ($filters) {
                        $sub->whereNull('students.classroom_id')->where('students.level', $filters['level']);
                    });
            });
        }

        if (! empty($filters['grade'])) {
            $query->where(function (Builder $q) use ($filters) {
                $q->where('classrooms.grade', (int) $filters['grade'])
                    ->orWhere(function (Builder $sub) use ($filters) {
                        $sub->whereNull('students.classroom_id')->where('students.grade', (int) $filters['grade']);
                    });
            });
        }

        if (! empty($filters['classroom'])) {
            $query->where('students.classroom_id', (int) $filters['classroom']);
        }

        if (! empty($filters['search'])) {
            $search = trim((string) $filters['search']);
            $query->whereHas('plan.student', fn (Builder $sq) => $sq->searchByFullName($search));
        }

        return $query;
    }

    private function applyBucket(Builder $query, string $bucket, Carbon $asOf): Builder
    {
        $today = $asOf->toDateString();
        $weekEnd = $asOf->copy()->addDays(6)->toDateString();
        $monthEnd = $asOf->copy()->endOfMonth()->toDateString();

        return match ($bucket) {
            'overdue' => $query->whereRaw('DATE_ADD(installments.due_date, INTERVAL installment_plans.grace_days DAY) < ?', [$today]),
            'due_today' => $query->whereDate('installments.due_date', $today),
            'due_this_week' => $query->whereBetween('installments.due_date', [$today, $weekEnd]),
            'due_this_month' => $query->whereBetween('installments.due_date', [$today, $monthEnd]),
            default => $query,
        };
    }

    private function computeSummary(Builder $baseQuery, Carbon $asOf): array
    {
        $summary = [];

        foreach (['overdue', 'due_today', 'due_this_week', 'due_this_month'] as $bucket) {
            $row = $this->applyBucket((clone $baseQuery)->setEagerLoads([]), $bucket, $asOf)
                ->reorder()
                ->selectRaw('COUNT(installments.id) as cnt, COALESCE(SUM(installments.amount - installments.paid_amount), 0) as total_remaining')
                ->first();

            $summary[$bucket] = [
                'count' => (int) ($row->cnt ?? 0),
                'amount' => round((float) ($row->total_remaining ?? 0), 2),
            ];
        }

        return $summary;
    }

    private function formatRow(Installment $installment, Carbon $asOf): array
    {
        $plan = $installment->plan;
        $student = $plan->student;
        $amount = (float) $installment->amount;
        $paid = (float) $installment->paid_amount;
        $remaining = round(max(0.0, $amount - $paid), 2);
        $status = $this->generator->computeStatus($amount, $paid, $installment->due_date, (int) $plan->grace_days, $asOf);

        return [
            'id' => $installment->id,
            'installment_plan_id' => $plan->id,
            'student_id' => $student->id,
            'reg_number' => $student->reg_number,
            'student_name' => $student->full_name,
            'level' => $student->classroom?->level ?? $student->level,
            'grade' => $student->classroom?->grade ?? $student->grade,
            'classroom' => $student->classroom?->name,
            'classroom_display' => $this->formatClassroomDisplay($student),
            'parent_phones' => $student->parentPhonesDisplay(),
            'is_paused' => (bool) ($student->withdrawn || $student->transferred_out),
            'withdrawn' => (bool) $student->withdrawn,
            'transferred_out' => (bool) $student->transferred_out,
            'sequence' => $installment->sequence,
            'due_date' => $installment->due_date->toDateString(),
            'grace_days' => (int) $plan->grace_days,
            'amount' => $amount,
            'paid_amount' => $paid,
            'remaining' => $remaining,
            'status' => $status->value,
            'status_label' => $status->label(),
            'is_partially_paid' => $this->generator->isPartiallyPaid($amount, $paid),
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
