<?php

namespace App\Http\Requests\Installment;

use Illuminate\Foundation\Http\FormRequest;

class UpdateInstallmentsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'grace_days' => ['nullable', 'integer', 'min:0', 'max:365'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'installments' => ['required', 'array', 'min:1', 'max:120'],
            'installments.*.id' => ['nullable', 'integer', 'distinct'],
            'installments.*.due_date' => ['required', 'date'],
            'installments.*.amount' => ['required', 'numeric', 'min:0.01', 'max:99999999.99', 'decimal:0,2'],
            'installments.*.notes' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function attributes(): array
    {
        return [
            'grace_days' => 'فترة السماح',
            'notes' => 'ملاحظات',
            'installments' => 'الأقساط',
            'installments.*.id' => 'معرف القسط',
            'installments.*.due_date' => 'تاريخ استحقاق القسط',
            'installments.*.amount' => 'قيمة القسط',
            'installments.*.notes' => 'ملاحظات القسط',
        ];
    }
}
