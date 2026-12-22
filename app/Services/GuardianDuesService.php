<?php

namespace App\Services;

use App\Models\Guardian;
use App\Models\Student;
use Illuminate\Support\Collection;

class GuardianDuesService
{
    public function __construct(private readonly StudentPaymentsService $paymentsService) {}

    // installment seam: when an installment mechanism lands, each line below
    // becomes per-installment rows keyed by due date; the lines[] output shape stays
    public function getGuardianDues(Guardian $guardian, string $academicYear): array
    {
        $children = Student::query()
            ->where(function ($q) use ($guardian) {
                $q->where('guardian_id', $guardian->id)
                    ->orWhereHas('parents', fn ($pq) => $pq->where('parents.id', $guardian->id));
            })
            ->with('classroom')
            ->orderByRaw('withdrawn asc')
            ->get();

        $childrenData = $children->map(fn (Student $student) => $this->buildChild($student, $academicYear))->values()->all();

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

    private function buildChild(Student $student, string $academicYear): array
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
        ];
    }
}
