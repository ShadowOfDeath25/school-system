<?php

namespace App\Http\Requests\Exemption;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class UpdateExemptionRequest extends FormRequest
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
            'type' => ['string'],
            'value' => ['numeric'],
        ];
    }

    public function attributes(): array
    {
        return [
            'type' => 'نوع الإعفاء',
            'value' => 'قيمة الإعفاء',
        ];
    }
}
