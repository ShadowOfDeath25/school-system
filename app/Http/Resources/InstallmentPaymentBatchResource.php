<?php

namespace App\Http\Resources;

use App\Models\Payment;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class InstallmentPaymentBatchResource extends JsonResource
{
    public static $wrap = null;

    public function toArray(Request $request): array
    {
        $student = $this->relationLoaded('student') ? $this->student : null;

        return [
            'id' => $this->id,
            'installment_plan_id' => $this->installment_plan_id,
            'student_id' => $this->student_id,
            'academic_year' => $this->academic_year,
            'total_amount' => (float) $this->total_amount,
            'payment_date' => $this->payment_date?->toDateString(),
            'is_down_payment' => (bool) $this->is_down_payment,
            'notes' => $this->notes,
            'recipient' => $this->recipient ? [
                'id' => $this->recipient->id,
                'name' => $this->recipient->name,
            ] : null,
            'student' => $student ? [
                'id' => $student->id,
                'name_in_arabic' => $student->name_in_arabic,
                'full_name' => $student->full_name,
                'nid' => $student->nid,
                'father' => $student->father ? ['name' => $student->father->name] : null,
                'classroom' => $student->classroom ? [
                    'name' => $student->classroom->name,
                    'grade' => $student->classroom->grade,
                    'level' => $student->classroom->level,
                ] : null,
            ] : null,
            'allocations' => $this->payments->map(fn (Payment $payment) => [
                'id' => $payment->id,
                'type' => $payment->type,
                'value' => (float) $payment->value,
                'date' => Carbon::parse($payment->date)->toDateString(),
            ])->values()->all(),
        ];
    }
}
