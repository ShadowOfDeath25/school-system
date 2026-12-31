<?php

namespace App\Http\Requests\Installment;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RebalanceInstallmentPlanRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'strategy' => ['required', 'string', Rule::in(['spread', 'append'])],
            'append_due_date' => ['nullable', 'date'],
        ];
    }

    public function attributes(): array
    {
        return [
            'strategy' => 'طريقة إعادة التوازن',
            'append_due_date' => 'تاريخ استحقاق القسط المضاف',
        ];
    }
}
