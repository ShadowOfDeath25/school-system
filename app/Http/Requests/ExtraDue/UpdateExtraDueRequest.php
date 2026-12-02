<?php

namespace App\Http\Requests\ExtraDue;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class UpdateExtraDueRequest extends FormRequest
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
            'note' => ['string', 'max:255'],
            'value' => ['numeric'],
            'academic_year' => ['string', 'exists:academic_years,name'],
        ];
    }

    public function attributes(): array
    {
        return [
            'note' => 'البيان',
            'value' => 'قيمة المستحق',
        ];
    }
}
