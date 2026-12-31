<?php

namespace App\Services;

use App\Enums\InstallmentStatus;
use App\Enums\PaymentType;
use App\Models\Classroom;
use App\Models\InstallmentPlan;
use App\Models\Student;
use App\Services\Installment\InstallmentScheduleGenerator;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class StudentReportService
{
    public const OVERDUE_INSTALLMENTS_TYPE = 'الأقساط المتأخرة';
    /**
     * Returns total number of students, total number of classrooms,
     * and the number of students grouped by student status.
     */
    public function getStudentSummary(?string $academicYear = null): array
    {
        $students = Student::query()
            ->when($academicYear, fn ($query) => $query->whereHas(
                'classroom',
                fn ($classrooms) => $classrooms->where('academic_year', $academicYear)
            ));

        $totalStudents = (clone $students)->count();
        $totalClassrooms = Classroom::query()
            ->when($academicYear, fn ($query) => $query->where('academic_year', $academicYear))
            ->count();

        $studentsByStatus = $students
            ->select('status', DB::raw('count(*) as count'))
            ->groupBy('status')
            ->pluck('count', 'status')
            ->toArray();

        return [
            'total_students' => $totalStudents,
            'total_classrooms' => $totalClassrooms,
            'students_by_status' => $studentsByStatus,
        ];
    }

    public function getStudentsByClassrooms(
        ?string $academicYear = null,
        ?string $language = null,
        ?string $level = null,
        ?int $grade = null,
        ?int $classroom = null,
        ?float $min = null,
        ?string $sorting = null,
        ?string $type = null,
        ?bool $includePayments = false,
        ?bool $showNotes = false
    ): Collection {
        $query = $this->buildBaseStudentQuery($academicYear, $language, $level, $grade, $classroom, $sorting, $showNotes);

        if ($includePayments) {
            $query = $this->addPaymentCalculations($query, $academicYear, $min ?? 0, $type);
        }

        $students = $query->get();

        if ($includePayments && $academicYear && $students->isNotEmpty()) {
            $students = $this->applyInstallmentArrearsGuard($students, $academicYear, $min ?? 0);
        }

        return $students;
    }

    /**
     * Get students grouped by classrooms.
     */
    public function getStudentsGroupedByClassrooms(
        ?string $academicYear = null,
        ?string $language = null,
        ?string $level = null,
        ?int $grade = null,
        ?int $classroom = null,
        ?float $min = null,
        ?string $sorting = null,
        ?string $type = null,
        ?int $per_chunk = 15,
        ?bool $includePayments = false,
        ?bool $show_notes = false
    ): Collection {
        $students = $this->getStudentsByClassrooms(
            $academicYear,
            $language,
            $level,
            $grade,
            $classroom,
            $min,
            $sorting,
            $type,
            $includePayments,
            $show_notes,
        );

        return $this->groupStudentsByClassroom($students, $per_chunk);
    }

    /**
     * Transform flat student data into grouped structure by classroom.
     */
    private function groupStudentsByClassroom(Collection $students, int $perChunk = 12): Collection
    {

        return $students
            ->groupBy('classroom_id')
            ->map(function ($classroomStudents) use ($perChunk) {
                $firstStudent = $classroomStudents->first();

                return [
                    'classroom' => $firstStudent->classroom,
                    'students' => $classroomStudents->chunk($perChunk)->map(fn ($chunk) => $chunk->values())->values(),
                ];
            })
            ->values();
    }

    /**
     * Build the base query for students with classroom filtering.
     */
    private function buildBaseStudentQuery(
        ?string $academicYear,
        ?string $language,
        ?string $level,
        ?int $grade,
        ?int $classroom,
        ?string $sorting,
        ?bool $showNotes = false
    ): Builder|EloquentBuilder {
        $query = Student::query()
            ->with([
                'guardian',
                'parents',
                'classroom' => fn ($q) => $q->select('id', 'name', 'level', 'language', 'academic_year', 'grade', 'max_capacity')->withCount('students'),
            ])
            ->when($academicYear, fn ($query) => $query->whereHas('classroom', fn ($q) => $q->where('academic_year', $academicYear))
            )
            ->when($language, fn ($query) => $query->whereHas('classroom', fn ($q) => $q->where('language', $language))
            )
            ->when($level, fn ($query) => $query->whereHas('classroom', fn ($q) => $q->where('level', $level))
            )
            ->when($grade, fn ($query) => $query->whereHas('classroom', fn ($q) => $q->where('grade', $grade))
            )
            ->when($classroom, fn ($query) => $query->where('classroom_id', $classroom)
            )
            ->when($sorting, fn ($query) => $query
                ->orderBy('gender', $sorting === 'maleFirst' ? 'asc' : 'desc')
                ->orderBy('name_in_arabic')
            )
            ->select('id', 'name_in_arabic', 'reg_number', 'tuition_id', 'administrative_id', 'classroom_id', 'withdrawn', 'transferred_out');
        if ($showNotes) {
            $query->addSelect('note');
        }

        return $query;
    }

    /**
     * Add payment calculations to the query and filter by minimum amount due.
     */
    private function addPaymentCalculations(
        Builder|EloquentBuilder $query,
        ?string $academicYear,
        float $min,
        ?string $type = PaymentType::TUITION->value
    ): Builder|EloquentBuilder {

        $type = PaymentType::tryFrom($type);

        if (! $type) {
            abort(422, 'نوع الدفع غير صالح');
        }

        match ($type) {

            PaymentType::TUITION => $query->selectSub(function ($q) {
                $q->from('payment_values')
                    ->selectRaw('COALESCE(SUM(payment_values.value), 0) - (SELECT COALESCE(SUM(exemptions.value), 0) FROM exemptions WHERE exemptions.student_id = students.id AND exemptions.type = students.note)')
                    ->whereColumn('payment_values.id', 'students.tuition_id');
            }, 'total_sum')
                ->selectSub(function ($q) {
                    $q->from('exemptions')
                        ->selectRaw('COALESCE(SUM(exemptions.value), 0)')
                        ->whereColumn('exemptions.student_id', 'students.id')
                        ->whereColumn('exemptions.type', 'students.note');
                }, 'exemption_amount'),

            PaymentType::ADMINISTRATIVE => $query->selectSub(function ($q) {
                $q->selectRaw('
                    COALESCE((SELECT value FROM payment_values WHERE id = students.administrative_id LIMIT 1), 0)
                    +
                    CASE
                        WHEN students.withdrawn = 1 THEN COALESCE((SELECT value FROM payment_values WHERE type = ? LIMIT 1), 0)
                        ELSE 0
                    END
                ', ['مصروفات سحب الملف']);
            }, 'total_sum'),

            PaymentType::ADDITIONAL => $query->withSum('extra_dues as total_sum', 'value'),

            PaymentType::BOOK => $query->selectSub(function ($q) use ($academicYear) {
                $q->from('book_purchases')
                    ->join('books', 'books.id', '=', 'book_purchases.book_id')
                    ->selectRaw('COALESCE(SUM(book_purchases.quantity * books.price),0)')
                    ->whereColumn('book_purchases.student_id', 'students.id')
                    ->when($academicYear, fn ($b) => $b->where('books.academic_year', $academicYear)
                    );
            }, 'total_sum')
            ,

            PaymentType::UNIFORM => $query->selectSub(function ($q) use ($academicYear) {
                $q->from('uniform_purchases')
                    ->join('uniforms', 'uniforms.id', '=', 'uniform_purchases.uniform_id')
                    ->selectRaw('COALESCE(SUM(uniform_purchases.quantity * uniforms.price),0)')
                    ->whereColumn('uniform_purchases.student_id', 'students.id')
                    ->when($academicYear, fn ($b) => $b->where('uniforms.academic_year', $academicYear)
                    );
            }, 'total_sum'),
        };

        $query->withSum([
            'payments as paid_sum' => fn ($q) => $q->where('type', $type->value),
        ], 'value');

        if ($min > 0) {
            $query->havingRaw('(COALESCE(total_sum,0) - COALESCE(paid_sum,0)) >= ?', [$min]);
        } else {
            $query->havingRaw(
                '(COALESCE(total_sum,0) - COALESCE(paid_sum,0)) >= 0'
            );
        }

        return $query;
    }

    /**
     * Get arrears report data grouped by grade and classroom.
     */
    public function getArrearsGroupedByGrade(
        ?string $academicYear = null,
        ?string $language = null,
        ?string $level = null,
        ?int $grade = null,
        ?int $classroom = null,
        ?float $min = null,
        ?string $sorting = null,
        ?string $type = null,
    ): Collection {
        $students = $this->getStudentsByClassrooms(
            $academicYear,
            $language,
            $level,
            $grade,
            $classroom,
            $min,
            $sorting,
            $type,
            true, // includePayments
            false // showNotes
        );

        return $students->groupBy(function ($student) {
            return $student->classroom->grade ?? 'N/A';
        })->sortKeys()->map(function ($gradeStudents, $grade) {
            $classrooms = $gradeStudents->groupBy('classroom_id')->map(function ($classroomStudents) {
                $classroom = $classroomStudents->first()->classroom;

                return [
                    'name' => $classroom->name ?? 'الغير مقيدون',
                    'language' => $classroom?->language,
                    'max_capacity' => $classroom->max_capacity ?? 0,
                    'students_count' => $classroom->students_count ?? $classroomStudents->count(),
                    'required_sum' => $classroomStudents->sum(fn ($s) => ($s->total_sum ?? 0) + ($s->exemption_amount ?? 0)),
                    'paid_sum' => $classroomStudents->sum('paid_sum'),
                    'exemption_sum' => $classroomStudents->sum('exemption_amount'),
                    'remaining_sum' => $classroomStudents->sum(fn ($s) => $s->remaining_due ?? (($s->total_sum ?? 0) - ($s->paid_sum ?? 0))),
                ];
            })->values();

            return [
                'grade' => $grade,
                'classrooms' => $classrooms,
                'totals' => [
                    'classrooms_count' => $classrooms->count(),
                    'max_capacity' => $classrooms->sum('max_capacity'),
                    'students_count' => $classrooms->sum('students_count'),
                    'required_sum' => $classrooms->sum('required_sum'),
                    'paid_sum' => $classrooms->sum('paid_sum'),
                    'exemption_sum' => $classrooms->sum('exemption_sum'),
                    'remaining_sum' => $classrooms->sum('remaining_sum'),
                ],
            ];
        })->values();
    }

    public function getOverdueInstallmentStudentsGroupedByClassrooms(
        ?string $academicYear = null,
        ?string $language = null,
        ?string $level = null,
        ?int $grade = null,
        ?int $classroom = null,
        ?float $min = 0,
        ?string $sorting = null,
        int $perChunk = 18,
        bool $showNotes = false,
        bool $includeInactive = false,
        ?Carbon $asOf = null,
    ): Collection {
        $students = $this->getOverdueInstallmentStudents(
            academicYear: $academicYear,
            language: $language,
            level: $level,
            grade: $grade,
            classroom: $classroom,
            min: $min ?? 0,
            sorting: $sorting,
            showNotes: $showNotes,
            includeInactive: $includeInactive,
            asOf: $asOf,
        );

        return $this->groupStudentsByClassroom($students, $perChunk);
    }

    public function getOverdueInstallmentsGroupedByGrade(
        ?string $academicYear = null,
        ?string $language = null,
        ?string $level = null,
        ?int $grade = null,
        ?int $classroom = null,
        ?float $min = 0,
        ?string $sorting = null,
        bool $includeInactive = false,
        ?Carbon $asOf = null,
    ): Collection {
        $students = $this->getOverdueInstallmentStudents(
            academicYear: $academicYear,
            language: $language,
            level: $level,
            grade: $grade,
            classroom: $classroom,
            min: $min ?? 0,
            sorting: $sorting,
            showNotes: false,
            includeInactive: $includeInactive,
            asOf: $asOf,
        );

        return $students->groupBy(fn ($student) => $student->classroom->grade ?? 'N/A')
            ->sortKeys()
            ->map(function ($gradeStudents, $gradeKey) {
                $classrooms = $gradeStudents->groupBy('classroom_id')->map(function ($classroomStudents) {
                    $classroom = $classroomStudents->first()->classroom;

                    return [
                        'name' => $classroom->name ?? 'الغير مقيدون',
                        'language' => $classroom?->language,
                        'max_capacity' => $classroom->max_capacity ?? 0,
                        'students_count' => $classroom->students_count ?? $classroomStudents->count(),
                        'overdue_students_count' => $classroomStudents->count(),
                        'plan_total_sum' => round($classroomStudents->sum('plan_total'), 2),
                        'plan_paid_sum' => round($classroomStudents->sum('plan_paid'), 2),
                        'overdue_sum' => round($classroomStudents->sum('overdue_amount'), 2),
                    ];
                })->values();

                return [
                    'grade' => $gradeKey,
                    'classrooms' => $classrooms,
                    'totals' => [
                        'classrooms_count' => $classrooms->count(),
                        'max_capacity' => $classrooms->sum('max_capacity'),
                        'students_count' => $classrooms->sum('students_count'),
                        'overdue_students_count' => $classrooms->sum('overdue_students_count'),
                        'plan_total_sum' => round($classrooms->sum('plan_total_sum'), 2),
                        'plan_paid_sum' => round($classrooms->sum('plan_paid_sum'), 2),
                        'overdue_sum' => round($classrooms->sum('overdue_sum'), 2),
                    ],
                ];
            })->values();
    }

    private function getOverdueInstallmentStudents(
        ?string $academicYear,
        ?string $language,
        ?string $level,
        ?int $grade,
        ?int $classroom,
        float $min,
        ?string $sorting,
        bool $showNotes,
        bool $includeInactive,
        ?Carbon $asOf,
    ): Collection {
        $query = $this->buildBaseStudentQuery($academicYear, $language, $level, $grade, $classroom, $sorting, $showNotes);

        if (! $includeInactive) {
            $query->where(fn (EloquentBuilder $q) => $q->whereNull('withdrawn')->orWhere('withdrawn', false))
                ->where(fn (EloquentBuilder $q) => $q->whereNull('transferred_out')->orWhere('transferred_out', false));
        }

        $query->whereHas('installmentPlans', function (EloquentBuilder $pq) use ($academicYear) {
            $pq->active()->when($academicYear, fn ($q) => $q->where('academic_year', $academicYear));
        });

        $students = $query->get();
        if ($students->isEmpty()) {
            return collect();
        }

        $plans = InstallmentPlan::query()
            ->active()
            ->when($academicYear, fn ($q) => $q->where('academic_year', $academicYear))
            ->whereIn('student_id', $students->pluck('id'))
            ->with(['installments'])
            ->get()
            ->keyBy('student_id');

        $generator = app(InstallmentScheduleGenerator::class);

        return $students->map(function (Student $student) use ($plans, $generator, $asOf) {
            $plan = $plans->get($student->id);
            if (! $plan) {
                return null;
            }

            $overdueAmount = 0.0;
            $overdueCount = 0;
            $oldestOverdueDate = null;
            $planPaid = 0.0;

            foreach ($plan->installments as $inst) {
                $amount = (float) $inst->amount;
                $paid = (float) $inst->paid_amount;
                $planPaid += $paid;
                $status = $generator->computeStatus($amount, $paid, $inst->due_date, (int) $plan->grace_days, $asOf);

                if ($status === InstallmentStatus::Overdue) {
                    $overdueAmount += max(0.0, $amount - $paid);
                    $overdueCount++;
                    $dateStr = $inst->due_date->toDateString();
                    if ($oldestOverdueDate === null || $dateStr < $oldestOverdueDate) {
                        $oldestOverdueDate = $dateStr;
                    }
                }
            }

            if ($overdueCount === 0 || $overdueAmount <= 0.001) {
                return null;
            }

            $student->overdue_amount = round($overdueAmount, 2);
            $student->overdue_count = $overdueCount;
            $student->oldest_overdue_date = $oldestOverdueDate;
            $student->plan_total = (float) $plan->total_scheduled_amount;
            $student->plan_paid = round($planPaid, 2);

            return $student;
        })
            ->filter()
            ->filter(fn (Student $s) => $s->overdue_amount >= $min)
            ->values();
    }

    private function applyInstallmentArrearsGuard(Collection $students, string $academicYear, float $min): Collection
    {
        $plans = InstallmentPlan::query()
            ->active()
            ->where('academic_year', $academicYear)
            ->whereIn('student_id', $students->pluck('id'))
            ->with(['installments'])
            ->get()
            ->keyBy('student_id');

        if ($plans->isEmpty()) {
            return $students;
        }

        $generator = app(InstallmentScheduleGenerator::class);

        return $students->filter(function (Student $student) use ($plans, $generator, $min) {
            $plan = $plans->get($student->id);
            if (! $plan) {
                return true;
            }

            $overdueRemaining = 0.0;
            foreach ($plan->installments as $inst) {
                $amount = (float) $inst->amount;
                $paid = (float) $inst->paid_amount;
                $status = $generator->computeStatus($amount, $paid, $inst->due_date, (int) $plan->grace_days);
                if ($status === InstallmentStatus::Overdue) {
                    $overdueRemaining += max(0.0, $amount - $paid);
                }
            }

            if ($overdueRemaining <= 0.001) {
                return false;
            }

            $paidSum = (float) ($student->paid_sum ?? 0);
            $typeRemaining = max(0.0, (float) ($student->total_sum ?? 0) - $paidSum);
            $capped = round(min($typeRemaining, $overdueRemaining), 2);

            if ($capped <= 0.001 || $capped < $min) {
                return false;
            }

            $student->remaining_due = $capped;
            $student->is_installment_capped = $capped < $typeRemaining;

            return true;
        })->values();
    }
}
