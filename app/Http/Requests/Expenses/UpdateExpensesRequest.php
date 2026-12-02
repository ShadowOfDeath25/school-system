<?php

namespace App\Http\Requests\Expenses;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class UpdateExpensesRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'description' => ['string'],
            'value' => ['numeric'],
            'date' => ['date'],
            'academic_year' => ['exists:academic_years,name'],
            'type' => ['exists:expense_types,name'],
        ];
    }

    public function attributes(): array
    {
        return [
            'type' => 'نوع المصروف',
            'value' => 'قيمة المصروف',
        ];
    }
}
