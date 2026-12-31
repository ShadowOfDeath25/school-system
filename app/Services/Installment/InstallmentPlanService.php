<?php

namespace App\Services\Installment;

use App\Enums\InstallmentGenerationMode;
use App\Enums\InstallmentScheduleType;
use App\Enums\InstallmentStatus;
use App\Models\Installment;
use App\Models\InstallmentPaymentBatch;
use App\Models\InstallmentPlan;
use App\Models\Payment;
use App\Models\Student;
use App\Models\User;
use App\Services\StudentPaymentsService;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class InstallmentPlanService
{
    public function __construct(
        private readonly StudentPaymentsService $studentPaymentsService,
        private readonly InstallmentScheduleGenerator $generator,
        private readonly InstallmentAllocationService $allocationService,
    ) {}

    public function getPlanSummary(Student $student, string $academicYear, ?Carbon $asOf = null): array
    {
        $studentPayments = $this->studentPaymentsService->getStudentPayments($student, $academicYear);
        $actualRemaining = round(max(0.0, (float) ($studentPayments['total']['remaining'] ?? 0)), 2);

        $activePlan = InstallmentPlan::query()
            ->active()
            ->where('student_id', $student->id)
            ->where('academic_year', $academicYear)
            ->with(['installments'])
            ->first();

        $formattedActivePlan = null;
        $paymentBatches = [];

        if ($activePlan) {
            $formattedActivePlan = $this->formatPlan($activePlan, $student, $actualRemaining, $asOf);

            $paymentBatches = $activePlan->paymentBatches()
                ->with(['payments', 'recipient'])
                ->orderByDesc('payment_date')
                ->orderByDesc('id')
                ->get()
                ->map(fn (InstallmentPaymentBatch $batch) => [
                    'id' => $batch->id,
                    'installment_plan_id' => $batch->installment_plan_id,
                    'student_id' => $batch->student_id,
                    'academic_year' => $batch->academic_year,
                    'total_amount' => (float) $batch->total_amount,
                    'payment_date' => $batch->payment_date->toDateString(),
                    'is_down_payment' => (bool) $batch->is_down_payment,
                    'notes' => $batch->notes,
                    'recipient' => $batch->recipient ? [
                        'id' => $batch->recipient->id,
                        'name' => $batch->recipient->name,
                    ] : null,
                    'allocations' => $batch->payments->map(fn (Payment $p) => [
                        'id' => $p->id,
                        'type' => $p->type,
                        'value' => (float) $p->value,
                        'date' => Carbon::parse($p->date)->toDateString(),
                    ])->values()->all(),
                ])->values()->all();
        }

        $cancelledPlans = InstallmentPlan::query()
            ->where('student_id', $student->id)
            ->where('academic_year', $academicYear)
            ->where('status', 'cancelled')
            ->withCount('installments')
            ->with('canceller')
            ->orderByDesc('cancelled_at')
            ->get()
            ->map(fn (InstallmentPlan $plan) => [
                'id' => $plan->id,
                'schedule_type' => $plan->schedule_type->value,
                'schedule_type_label' => $plan->schedule_type->label(),
                'first_payment_date' => $plan->first_payment_date->toDateString(),
                'down_payment_amount' => (float) $plan->down_payment_amount,
                'total_scheduled_amount' => (float) $plan->total_scheduled_amount,
                'installments_count' => $plan->installments_count,
                'cancelled_at' => $plan->cancelled_at?->toISOString(),
                'cancelled_by' => $plan->canceller?->name,
                'notes' => $plan->notes,
            ])->values()->all();

        return [
            'student_payments' => $studentPayments,
            'actual_remaining' => $actualRemaining,
            'active_plan' => $formattedActivePlan,
            'payment_batches' => $paymentBatches,
            'cancelled_plans' => $cancelledPlans,
        ];
    }

    public function previewSchedule(Student $student, string $academicYear, array $params): array
    {
        $studentPayments = $this->studentPaymentsService->getStudentPayments($student, $academicYear);
        $actualRemaining = round(max(0.0, (float) ($studentPayments['total']['remaining'] ?? 0)), 2);

        $downPayment = round((float) ($params['down_payment_amount'] ?? 0), 2);
        if ($downPayment < 0) {
            throw ValidationException::withMessages([
                'down_payment_amount' => ['قيمة المقدم يجب أن تكون صفراً أو أكثر'],
            ]);
        }

        $netToSchedule = round($actualRemaining - $downPayment, 2);
        if ($actualRemaining <= 0) {
            throw ValidationException::withMessages([
                'plan' => ['لا توجد مستحقات متبقية على الطالب لجدولتها'],
            ]);
        }
        if ($netToSchedule <= 0) {
            throw ValidationException::withMessages([
                'down_payment_amount' => ['يجب أن يكون المقدم أقل من إجمالي المتبقي على الطالب'],
            ]);
        }

        $scheduleType = InstallmentScheduleType::from($params['schedule_type']);
        $mode = InstallmentGenerationMode::from($params['generation_mode']);

        try {
            $rows = $this->generator->generate(
                totalAmount: $netToSchedule,
                firstPaymentDate: $params['first_payment_date'],
                scheduleType: $scheduleType,
                mode: $mode,
                count: isset($params['count']) ? (int) $params['count'] : null,
                fixedAmount: isset($params['fixed_amount']) ? (float) $params['fixed_amount'] : null,
                secondSemesterDate: $params['second_semester_date'] ?? null,
            );
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['schedule' => [$e->getMessage()]]);
        }

        return [
            'actual_remaining' => $actualRemaining,
            'down_payment_amount' => $downPayment,
            'net_to_schedule' => $netToSchedule,
            'installments' => $rows,
        ];
    }

    /**
     * @return array{plan: InstallmentPlan, down_payment_batch: ?InstallmentPaymentBatch}
     */
    public function createPlan(Student $student, array $data, ?User $actor = null): array
    {
        $academicYear = $data['academic_year'];
        $rows = $data['installments'] ?? [];
        if (empty($rows)) {
            throw ValidationException::withMessages([
                'installments' => ['يجب إضافة قسط واحد على الأقل'],
            ]);
        }

        try {
            return DB::transaction(function () use ($student, $academicYear, $data, $actor, $rows) {
                $lockedStudent = Student::whereKey($student->id)->lockForUpdate()->firstOrFail();

                $studentPayments = $this->studentPaymentsService->getStudentPayments($lockedStudent, $academicYear);
                $actualRemaining = round(max(0.0, (float) ($studentPayments['total']['remaining'] ?? 0)), 2);

                if ($actualRemaining <= 0) {
                    throw ValidationException::withMessages([
                        'plan' => ['لا توجد مستحقات متبقية على الطالب لجدولتها'],
                    ]);
                }

                $downPayment = round((float) ($data['down_payment_amount'] ?? 0), 2);
                if ($downPayment < 0 || $downPayment >= $actualRemaining) {
                    throw ValidationException::withMessages([
                        'down_payment_amount' => ['يجب أن يكون المقدم أكبر من أو يساوي صفراً وأقل من إجمالي المتبقي'],
                    ]);
                }

                $netToSchedule = round($actualRemaining - $downPayment, 2);
                $netToScheduleCents = (int) round($netToSchedule * 100);
                $rowSumCents = 0;
                foreach ($rows as $row) {
                    $amtCents = (int) round(((float) ($row['amount'] ?? 0)) * 100);
                    if ($amtCents <= 0) {
                        throw ValidationException::withMessages([
                            'installments' => ['يجب أن تكون قيمة كل قسط أكبر من صفر'],
                        ]);
                    }
                    $rowSumCents += $amtCents;
                }
                $rowSum = round($rowSumCents / 100, 2);

                if ($rowSumCents !== $netToScheduleCents) {
                    throw ValidationException::withMessages([
                        'installments' => ['مجموع الأقساط لا يطابق المبلغ المتبقي بعد المقدم'],
                    ]);
                }

                $existsActive = InstallmentPlan::query()
                    ->active()
                    ->where('student_id', $lockedStudent->id)
                    ->where('academic_year', $academicYear)
                    ->exists();

                if ($existsActive) {
                    throw ValidationException::withMessages([
                        'plan' => ['توجد خطة تقسيط نشطة بالفعل لهذا الطالب في هذا العام الدراسي'],
                    ]);
                }

                $plan = InstallmentPlan::create([
                    'student_id' => $lockedStudent->id,
                    'academic_year' => $academicYear,
                    'status' => 'active',
                    'active_scope' => InstallmentPlan::activeScopeKey($lockedStudent->id, $academicYear),
                    'schedule_type' => InstallmentScheduleType::from($data['schedule_type']),
                    'generation_mode' => InstallmentGenerationMode::from($data['generation_mode']),
                    'first_payment_date' => $data['first_payment_date'],
                    'down_payment_amount' => $downPayment,
                    'grace_days' => max(0, (int) ($data['grace_days'] ?? 0)),
                    'total_scheduled_amount' => $rowSum,
                    'baseline_remaining_amount' => $netToSchedule,
                    'payments_watermark_id' => null,
                    'notes' => $data['notes'] ?? null,
                    'created_by' => $actor?->id,
                ]);

                $downPaymentBatch = null;
                if ($downPayment > 0) {
                    $downPaymentDate = $data['down_payment_date'] ?? $data['first_payment_date'];
                    $downPaymentBatch = $this->allocationService->collectPayment(
                        plan: $plan,
                        amount: $downPayment,
                        paymentDate: $downPaymentDate,
                        notes: $data['notes'] ?? 'دفعة مقدمة عند إنشاء خطة التقسيط',
                        isDownPayment: true,
                        actor: $actor,
                    );
                }

                $watermarkId = (int) (Payment::query()
                    ->where('student_id', $lockedStudent->id)
                    ->where('academic_year', $academicYear)
                    ->max('id') ?? 0);

                $plan->forceFill(['payments_watermark_id' => $watermarkId])->save();

                usort($rows, fn ($a, $b) => strcmp(
                    Carbon::parse($a['due_date'])->toDateString(),
                    Carbon::parse($b['due_date'])->toDateString()
                ));
                foreach ($rows as $index => $row) {
                    Installment::create([
                        'installment_plan_id' => $plan->id,
                        'sequence' => $index + 1,
                        'due_date' => Carbon::parse($row['due_date'])->toDateString(),
                        'amount' => round((float) $row['amount'], 2),
                        'paid_amount' => 0,
                        'notes' => $row['notes'] ?? null,
                    ]);
                }

                return [
                    'plan' => $plan->fresh(['installments']),
                    'down_payment_batch' => $downPaymentBatch,
                ];
            });
        } catch (UniqueConstraintViolationException|QueryException $e) {
            if ($this->isUniqueConstraintViolation($e)) {
                throw ValidationException::withMessages([
                    'plan' => ['توجد خطة تقسيط نشطة بالفعل لهذا الطالب في هذا العام الدراسي'],
                ]);
            }

            throw $e;
        }
    }

    public function updateInstallments(
        InstallmentPlan $plan,
        array $rows,
        ?int $graceDays = null,
        ?string $notes = null,
        bool $hasNotes = false,
    ): InstallmentPlan {
        return DB::transaction(function () use ($plan, $rows, $graceDays, $notes, $hasNotes) {
            $lockedPlan = InstallmentPlan::whereKey($plan->id)->lockForUpdate()->firstOrFail();
            if ($lockedPlan->status !== 'active') {
                throw ValidationException::withMessages([
                    'plan' => ['لا يمكن تعديل خطة تقسيط غير نشطة'],
                ]);
            }

            if (empty($rows)) {
                throw ValidationException::withMessages([
                    'installments' => ['يجب الإبقاء على قسط واحد على الأقل'],
                ]);
            }

            $existing = $lockedPlan->installments()->get()->keyBy('id');
            $submittedIds = [];
            $maxPaidDueDate = $existing
                ->filter(fn (Installment $inst) => ((float) $inst->paid_amount) + 0.001 >= ((float) $inst->amount))
                ->map(fn (Installment $inst) => $inst->due_date->toDateString())
                ->max();
            $maxFrozenDueDate = $existing
                ->filter(fn (Installment $inst) => ((float) $inst->paid_amount) > 0.001)
                ->map(fn (Installment $inst) => $inst->due_date->toDateString())
                ->max();

            foreach ($rows as $row) {
                $amtCents = (int) round(((float) ($row['amount'] ?? 0)) * 100);
                $amount = round($amtCents / 100, 2);
                if ($amtCents <= 0) {
                    throw ValidationException::withMessages([
                        'installments' => ['يجب أن تكون قيمة كل قسط أكبر من صفر'],
                    ]);
                }

                $newDate = Carbon::parse($row['due_date'])->toDateString();

                if (! empty($row['id'])) {
                    $id = (int) $row['id'];
                    if (in_array($id, $submittedIds, true)) {
                        throw ValidationException::withMessages([
                            'installments' => ['لا يمكن تكرار نفس القسط أكثر من مرة'],
                        ]);
                    }
                    if (! $existing->has($id)) {
                        throw ValidationException::withMessages([
                            'installments' => ['أحد الأقساط المحددة لا ينتمي لهذه الخطة'],
                        ]);
                    }
                    $submittedIds[] = $id;
                    $current = $existing->get($id);
                    $paid = (float) $current->paid_amount;
                    $currentAmount = (float) $current->amount;
                    $isPaid = ($paid + 0.001) >= $currentAmount;

                    if ($isPaid) {
                        if (abs($amount - $currentAmount) > 0.001 || $newDate !== $current->due_date->toDateString()) {
                            throw ValidationException::withMessages([
                                'installments' => ['لا يمكن تعديل قسط تم سداده بالكامل'],
                            ]);
                        }
                    } else {
                        if ($amount + 0.001 < $paid) {
                            throw ValidationException::withMessages([
                                'installments' => ['لا يمكن تقليل قيمة قسط مسدد جزئياً عن المبلغ المدفوع بالفعل'],
                            ]);
                        }
                        if ($paid > 0.001) {
                            if ($maxPaidDueDate !== null && $newDate < $maxPaidDueDate) {
                                throw ValidationException::withMessages([
                                    'installments' => ["لا يمكن تحديد تاريخ استحقاق أقدم من آخر قسط مسدد ({$maxPaidDueDate})"],
                                ]);
                            }
                        } elseif ($maxFrozenDueDate !== null && $newDate < $maxFrozenDueDate) {
                            throw ValidationException::withMessages([
                                'installments' => ["لا يمكن تحديد تاريخ استحقاق أقدم من آخر قسط مسدد أو مسدد جزئياً ({$maxFrozenDueDate})"],
                            ]);
                        }
                    }
                } elseif ($maxFrozenDueDate !== null && $newDate < $maxFrozenDueDate) {
                    throw ValidationException::withMessages([
                        'installments' => ["لا يمكن إضافة قسط بتاريخ أقدم من آخر قسط مسدد أو مسدد جزئياً ({$maxFrozenDueDate})"],
                    ]);
                }
            }

            foreach ($existing as $current) {
                if (! in_array($current->id, $submittedIds, true) && ((float) $current->paid_amount) > 0.001) {
                    throw ValidationException::withMessages([
                        'installments' => ['لا يمكن حذف قسط تم سداد جزء منه أو سداده بالكامل'],
                    ]);
                }
            }

            // Delete removed unpaid rows
            $idsToDelete = $existing->keys()->diff($submittedIds)->all();
            if (! empty($idsToDelete)) {
                Installment::where('installment_plan_id', $lockedPlan->id)
                    ->whereIn('id', $idsToDelete)
                    ->delete();
            }

            $indexedRows = [];
            foreach (array_values($rows) as $originalIndex => $row) {
                $existingInst = ! empty($row['id']) ? $existing->get((int) $row['id']) : null;
                $isFrozen = $existingInst !== null && ((float) $existingInst->paid_amount) > 0.001;
                $indexedRows[] = [
                    'row' => $row,
                    'due_date' => Carbon::parse($row['due_date'])->toDateString(),
                    'frozen_rank' => $isFrozen ? 0 : 1,
                    'old_sequence' => $existingInst?->sequence ?? PHP_INT_MAX,
                    'old_id' => $existingInst?->id ?? PHP_INT_MAX,
                    'original_index' => $originalIndex,
                ];
            }

            usort($indexedRows, fn (array $a, array $b) => [
                $a['due_date'],
                $a['frozen_rank'],
                $a['old_sequence'],
                $a['old_id'],
                $a['original_index'],
            ] <=> [
                $b['due_date'],
                $b['frozen_rank'],
                $b['old_sequence'],
                $b['old_id'],
                $b['original_index'],
            ]);

            $rows = array_column($indexedRows, 'row');

            $totalScheduled = 0.0;
            foreach ($rows as $index => $row) {
                $amount = round((float) $row['amount'], 2);
                $dueDate = Carbon::parse($row['due_date'])->toDateString();
                $totalScheduled += $amount;

                if (! empty($row['id'])) {
                    $current = $existing->get((int) $row['id']);
                    $current->forceFill([
                        'sequence' => $index + 1,
                        'due_date' => $dueDate,
                        'amount' => $amount,
                        'notes' => array_key_exists('notes', $row) ? $row['notes'] : $current->notes,
                    ])->save();
                } else {
                    Installment::create([
                        'installment_plan_id' => $lockedPlan->id,
                        'sequence' => $index + 1,
                        'due_date' => $dueDate,
                        'amount' => $amount,
                        'paid_amount' => 0,
                        'notes' => $row['notes'] ?? null,
                    ]);
                }
            }

            $updates = ['total_scheduled_amount' => round($totalScheduled, 2)];
            if ($graceDays !== null) {
                $updates['grace_days'] = max(0, $graceDays);
            }
            if ($hasNotes || $notes !== null) {
                $updates['notes'] = $notes;
            }
            $lockedPlan->forceFill($updates)->save();

            $this->allocationService->reconcilePlan($lockedPlan);

            return $lockedPlan->fresh(['installments']);
        });
    }

    public function rebalancePlan(InstallmentPlan $plan, string $strategy, ?string $appendDueDate = null): InstallmentPlan
    {
        return DB::transaction(function () use ($plan, $strategy, $appendDueDate) {
            $lockedPlan = InstallmentPlan::whereKey($plan->id)->lockForUpdate()->firstOrFail();
            if ($lockedPlan->status !== 'active') {
                throw ValidationException::withMessages([
                    'plan' => ['لا يمكن إعادة توازن خطة تقسيط غير نشطة'],
                ]);
            }

            $student = $lockedPlan->student()->firstOrFail();
            $paymentsSummary = $this->studentPaymentsService->getStudentPayments($student, $lockedPlan->academic_year);
            $actualRemainingCents = max(0, (int) round(((float) ($paymentsSummary['total']['remaining'] ?? 0)) * 100));

            $installments = $lockedPlan->installments()
                ->orderBy('due_date')
                ->orderBy('sequence')
                ->orderBy('id')
                ->get();

            $scheduledUnpaidCents = $installments->sum(
                fn (Installment $inst) => max(0, (int) round((((float) $inst->amount) - ((float) $inst->paid_amount)) * 100))
            );
            $driftCents = $actualRemainingCents - $scheduledUnpaidCents;

            if ($strategy === 'append' && $driftCents <= 0) {
                throw ValidationException::withMessages([
                    'strategy' => ['لا يمكن إضافة قسط جديد إلا عند وجود فرق مستحقات موجب'],
                ]);
            }

            if ($driftCents === 0) {
                return $lockedPlan->fresh(['installments']);
            }

            $maxFrozenDueDate = $installments
                ->filter(fn (Installment $inst) => ((float) $inst->paid_amount) > 0.001)
                ->map(fn (Installment $inst) => $inst->due_date->toDateString())
                ->max();

            if ($strategy === 'append') {
                if ($installments->count() >= InstallmentScheduleGenerator::MAX_INSTALLMENTS) {
                    throw ValidationException::withMessages([
                        'strategy' => ['يتجاوز الجدول الحد الأقصى البالغ '.InstallmentScheduleGenerator::MAX_INSTALLMENTS.' قسطاً'],
                    ]);
                }

                $lastDue = $installments->last()?->due_date?->toDateString() ?? $lockedPlan->first_payment_date->toDateString();
                $dueDate = $appendDueDate
                    ? Carbon::parse($appendDueDate)->toDateString()
                    : $this->generator->nextDueDate($lastDue, $lockedPlan->schedule_type, $lockedPlan->first_payment_date->day);

                if ($maxFrozenDueDate !== null && $dueDate < $maxFrozenDueDate) {
                    throw ValidationException::withMessages([
                        'append_due_date' => ["لا يمكن إضافة قسط تسوية بتاريخ أقدم من آخر قسط مسدد أو مسدد جزئياً ({$maxFrozenDueDate})"],
                    ]);
                }

                Installment::create([
                    'installment_plan_id' => $lockedPlan->id,
                    'sequence' => $installments->count() + 1,
                    'due_date' => $dueDate,
                    'amount' => round($driftCents / 100, 2),
                    'paid_amount' => 0,
                    'notes' => 'تسوية فرق مستحقات',
                ]);
            } elseif ($strategy === 'spread') {
                $editable = $installments->filter(
                    fn (Installment $inst) => ((float) $inst->paid_amount) + 0.001 < ((float) $inst->amount)
                )->values();

                if ($driftCents > 0) {
                    if ($editable->isEmpty()) {
                        if ($installments->count() >= InstallmentScheduleGenerator::MAX_INSTALLMENTS) {
                            throw ValidationException::withMessages([
                                'strategy' => ['يتجاوز الجدول الحد الأقصى البالغ '.InstallmentScheduleGenerator::MAX_INSTALLMENTS.' قسطاً'],
                            ]);
                        }

                        $lastDue = $installments->last()?->due_date?->toDateString() ?? $lockedPlan->first_payment_date->toDateString();
                        $dueDate = $appendDueDate
                            ? Carbon::parse($appendDueDate)->toDateString()
                            : $this->generator->nextDueDate($lastDue, $lockedPlan->schedule_type, $lockedPlan->first_payment_date->day);

                        if ($maxFrozenDueDate !== null && $dueDate < $maxFrozenDueDate) {
                            throw ValidationException::withMessages([
                                'append_due_date' => ["لا يمكن إضافة قسط تسوية بتاريخ أقدم من آخر قسط مسدد أو مسدد جزئياً ({$maxFrozenDueDate})"],
                            ]);
                        }

                        Installment::create([
                            'installment_plan_id' => $lockedPlan->id,
                            'sequence' => $installments->count() + 1,
                            'due_date' => $dueDate,
                            'amount' => round($driftCents / 100, 2),
                            'paid_amount' => 0,
                            'notes' => 'تسوية فرق مستحقات',
                        ]);
                    } else {
                        $count = $editable->count();
                        $base = intdiv($driftCents, $count);
                        $remainder = $driftCents - ($base * $count);

                        foreach ($editable as $idx => $inst) {
                            $delta = $base + ($idx === $count - 1 ? $remainder : 0);
                            $newAmountCents = (int) round(((float) $inst->amount) * 100) + $delta;
                            $inst->forceFill(['amount' => round($newAmountCents / 100, 2)])->save();
                        }
                    }
                } else {
                    // Negative drift: reduce editable rows without going below paid_amount
                    $toReduce = abs($driftCents);
                    $rowsState = $editable->map(function (Installment $inst) {
                        $amountCents = (int) round(((float) $inst->amount) * 100);
                        $paidCents = (int) round(((float) $inst->paid_amount) * 100);

                        return [
                            'model' => $inst,
                            'amount_cents' => $amountCents,
                            'paid_cents' => $paidCents,
                            'slack_cents' => max(0, $amountCents - $paidCents),
                        ];
                    })->all();

                    while ($toReduce > 0) {
                        $activeIndices = [];
                        foreach ($rowsState as $i => $state) {
                            if ($state['slack_cents'] > 0) {
                                $activeIndices[] = $i;
                            }
                        }

                        if (empty($activeIndices)) {
                            throw ValidationException::withMessages([
                                'strategy' => ['إجمالي المدفوع بالأقساط يتجاوز الرصيد المتبقي الحالي ولا يمكن تقليصه تلقائياً'],
                            ]);
                        }

                        $share = max(1, intdiv($toReduce, count($activeIndices)));
                        foreach ($activeIndices as $i) {
                            if ($toReduce <= 0) {
                                break;
                            }
                            $take = min($share, $rowsState[$i]['slack_cents'], $toReduce);
                            $rowsState[$i]['amount_cents'] -= $take;
                            $rowsState[$i]['slack_cents'] -= $take;
                            $toReduce -= $take;
                        }
                    }

                    $survivingCount = $installments->count() - collect($rowsState)
                        ->filter(fn (array $state) => $state['amount_cents'] <= 0 && $state['paid_cents'] === 0)
                        ->count();

                    if ($survivingCount === 0) {
                        throw ValidationException::withMessages([
                            'strategy' => ['لا يوجد رصيد متبقٍ على الطالب؛ يرجى إلغاء خطة التقسيط بدلاً من التوزيع'],
                        ]);
                    }

                    foreach ($rowsState as $state) {
                        if ($state['amount_cents'] <= 0 && $state['paid_cents'] === 0) {
                            $state['model']->delete();
                        } else {
                            $state['model']->forceFill(['amount' => round($state['amount_cents'] / 100, 2)])->save();
                        }
                    }
                }
            } else {
                throw ValidationException::withMessages([
                    'strategy' => ['استراتيجية إعادة التوازن غير صالحة'],
                ]);
            }

            $this->resequenceAndUpdateTotals($lockedPlan, $actualRemainingCents);
            $this->allocationService->reconcilePlan($lockedPlan);

            return $lockedPlan->fresh(['installments']);
        });
    }

    public function regenerateRemaining(InstallmentPlan $plan, array $params): InstallmentPlan
    {
        return DB::transaction(function () use ($plan, $params) {
            $lockedPlan = InstallmentPlan::whereKey($plan->id)->lockForUpdate()->firstOrFail();
            if ($lockedPlan->status !== 'active') {
                throw ValidationException::withMessages([
                    'plan' => ['لا يمكن إعادة جدولة خطة تقسيط غير نشطة'],
                ]);
            }

            $student = $lockedPlan->student()->firstOrFail();
            $paymentsSummary = $this->studentPaymentsService->getStudentPayments($student, $lockedPlan->academic_year);
            $actualRemaining = round(max(0.0, (float) ($paymentsSummary['total']['remaining'] ?? 0)), 2);

            if ($actualRemaining <= 0) {
                throw ValidationException::withMessages([
                    'plan' => ['لا يوجد رصيد متبقٍ لإعادة جدولته'],
                ]);
            }

            $scheduleType = InstallmentScheduleType::from($params['schedule_type']);
            $mode = InstallmentGenerationMode::from($params['generation_mode']);

            if (! empty($params['installments'])) {
                $newRows = $params['installments'];
                $targetCents = (int) round($actualRemaining * 100);
                $sumCents = 0;
                foreach ($newRows as $row) {
                    $amtCents = (int) round(((float) ($row['amount'] ?? 0)) * 100);
                    if ($amtCents <= 0) {
                        throw ValidationException::withMessages([
                            'installments' => ['يجب أن تكون قيمة كل قسط أكبر من صفر'],
                        ]);
                    }
                    $sumCents += $amtCents;
                }
                if ($sumCents !== $targetCents) {
                    throw ValidationException::withMessages([
                        'installments' => ['مجموع الأقساط الجديدة لا يطابق الرصيد المتبقي الحالي'],
                    ]);
                }
            } else {
                try {
                    $newRows = $this->generator->generate(
                        totalAmount: $actualRemaining,
                        firstPaymentDate: $params['first_payment_date'],
                        scheduleType: $scheduleType,
                        mode: $mode,
                        count: isset($params['count']) ? (int) $params['count'] : null,
                        fixedAmount: isset($params['fixed_amount']) ? (float) $params['fixed_amount'] : null,
                        secondSemesterDate: $params['second_semester_date'] ?? null,
                    );
                } catch (InvalidArgumentException $e) {
                    throw ValidationException::withMessages(['schedule' => [$e->getMessage()]]);
                }
            }

            $existing = $lockedPlan->installments()->get();
            $frozenCount = $existing->filter(fn (Installment $inst) => ((float) $inst->paid_amount) > 0.001)->count();
            if (($frozenCount + count($newRows)) > InstallmentScheduleGenerator::MAX_INSTALLMENTS) {
                throw ValidationException::withMessages([
                    'schedule' => ['يتجاوز الجدول الحد الأقصى البالغ '.InstallmentScheduleGenerator::MAX_INSTALLMENTS.' قسطاً'],
                ]);
            }

            $lastFrozenDueDate = $existing
                ->filter(fn (Installment $inst) => ((float) $inst->paid_amount) > 0.001)
                ->map(fn (Installment $inst) => $inst->due_date->toDateString())
                ->max();

            if ($lastFrozenDueDate !== null) {
                foreach ($newRows as $row) {
                    $rowDate = Carbon::parse($row['due_date'])->toDateString();
                    if ($rowDate < $lastFrozenDueDate) {
                        throw ValidationException::withMessages([
                            'first_payment_date' => ["لا يمكن إعادة الجدولة بتاريخ أقدم من آخر قسط مسدد أو مسدد جزئياً ({$lastFrozenDueDate})"],
                        ]);
                    }
                }
            }

            foreach ($existing as $inst) {
                $paid = (float) $inst->paid_amount;
                $amount = (float) $inst->amount;

                if ($paid <= 0.001) {
                    $inst->delete();
                } elseif ($paid + 0.001 < $amount) {
                    $inst->forceFill([
                        'amount' => round($paid, 2),
                    ])->save();
                }
            }

            foreach ($newRows as $row) {
                Installment::create([
                    'installment_plan_id' => $lockedPlan->id,
                    'sequence' => 999,
                    'due_date' => Carbon::parse($row['due_date'])->toDateString(),
                    'amount' => round((float) $row['amount'], 2),
                    'paid_amount' => 0,
                    'notes' => $row['notes'] ?? null,
                ]);
            }

            $lockedPlan->forceFill([
                'schedule_type' => $scheduleType,
                'generation_mode' => $mode,
                'first_payment_date' => $params['first_payment_date'],
                'grace_days' => isset($params['grace_days']) ? max(0, (int) $params['grace_days']) : $lockedPlan->grace_days,
                'notes' => array_key_exists('notes', $params) ? $params['notes'] : $lockedPlan->notes,
            ])->save();

            $this->resequenceAndUpdateTotals($lockedPlan, (int) round($actualRemaining * 100));
            $this->allocationService->reconcilePlan($lockedPlan);

            return $lockedPlan->fresh(['installments']);
        });
    }

    public function cancelPlan(InstallmentPlan $plan, ?User $actor = null): InstallmentPlan
    {
        return DB::transaction(function () use ($plan, $actor) {
            $lockedPlan = InstallmentPlan::whereKey($plan->id)->lockForUpdate()->firstOrFail();

            if ($lockedPlan->status !== 'active') {
                throw ValidationException::withMessages([
                    'plan' => ['هذه الخطة ملغاة بالفعل'],
                ]);
            }

            $lockedPlan->forceFill([
                'status' => 'cancelled',
                'active_scope' => null,
                'cancelled_at' => now(),
                'cancelled_by' => $actor?->id,
            ])->save();

            return $lockedPlan->fresh();
        });
    }

    public function formatPlan(InstallmentPlan $plan, Student $student, float $actualRemaining, ?Carbon $asOf = null): array
    {
        $installments = $plan->relationLoaded('installments')
            ? $plan->installments
            : $plan->installments()->get();

        $sorted = $installments->sortBy([
            ['due_date', 'asc'],
            ['sequence', 'asc'],
            ['id', 'asc'],
        ])->values();

        $scheduledUnpaid = 0.0;
        $overdueAmount = 0.0;
        $overdueCount = 0;
        $nextInstallment = null;
        $formattedRows = [];

        foreach ($sorted as $inst) {
            $amount = (float) $inst->amount;
            $paid = (float) $inst->paid_amount;
            $remaining = round(max(0.0, $amount - $paid), 2);
            $status = $this->generator->computeStatus($amount, $paid, $inst->due_date, $plan->grace_days, $asOf);

            $scheduledUnpaid += $remaining;

            if ($status === InstallmentStatus::Overdue) {
                $overdueAmount += $remaining;
                $overdueCount++;
            }

            $row = [
                'id' => $inst->id,
                'sequence' => $inst->sequence,
                'due_date' => $inst->due_date->toDateString(),
                'amount' => $amount,
                'paid_amount' => $paid,
                'remaining' => $remaining,
                'paid_at' => $inst->paid_at?->toDateString(),
                'notes' => $inst->notes,
                'status' => $status->value,
                'status_label' => $status->label(),
                'is_partially_paid' => $this->generator->isPartiallyPaid($amount, $paid),
            ];

            if ($nextInstallment === null && $remaining > 0.001) {
                $nextInstallment = $row;
            }

            $formattedRows[] = $row;
        }

        $scheduledUnpaid = round($scheduledUnpaid, 2);

        return [
            'id' => $plan->id,
            'status' => $plan->status,
            'schedule_type' => $plan->schedule_type->value,
            'schedule_type_label' => $plan->schedule_type->label(),
            'generation_mode' => $plan->generation_mode->value,
            'generation_mode_label' => $plan->generation_mode->label(),
            'first_payment_date' => $plan->first_payment_date->toDateString(),
            'down_payment_amount' => (float) $plan->down_payment_amount,
            'grace_days' => (int) $plan->grace_days,
            'total_scheduled_amount' => (float) $plan->total_scheduled_amount,
            'baseline_remaining_amount' => (float) $plan->baseline_remaining_amount,
            'scheduled_unpaid' => $scheduledUnpaid,
            'drift' => round($actualRemaining - $scheduledUnpaid, 2),
            'is_paused' => (bool) ($student->withdrawn || $student->transferred_out),
            'overdue_amount' => round($overdueAmount, 2),
            'overdue_count' => $overdueCount,
            'next_installment' => $nextInstallment,
            'notes' => $plan->notes,
            'updated_marker' => md5(json_encode([
                $plan->id,
                $plan->status,
                $plan->schedule_type->value,
                $plan->generation_mode->value,
                $plan->first_payment_date->toDateString(),
                (float) $plan->down_payment_amount,
                (int) $plan->grace_days,
                (float) $plan->total_scheduled_amount,
                $plan->notes,
                $formattedRows,
            ])),
            'installments' => $formattedRows,
        ];
    }

    private function resequenceAndUpdateTotals(InstallmentPlan $plan, int $actualRemainingCents): void
    {
        $rows = $plan->installments()
            ->orderBy('due_date')
            ->orderBy('sequence')
            ->orderBy('id')
            ->get();

        $totalScheduled = 0.0;
        foreach ($rows as $index => $inst) {
            $inst->forceFill(['sequence' => $index + 1])->save();
            $totalScheduled += (float) $inst->amount;
        }

        $plan->forceFill([
            'total_scheduled_amount' => round($totalScheduled, 2),
            'baseline_remaining_amount' => round($actualRemainingCents / 100, 2),
        ])->save();
    }

    private function isUniqueConstraintViolation(QueryException $e): bool
    {
        return $e instanceof UniqueConstraintViolationException
            || (int) ($e->errorInfo[1] ?? 0) === 1062
            || str_contains(strtolower($e->getMessage()), 'unique constraint');
    }
}
