<?php

namespace App\Http\Requests\AcademicYear;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class StoreAcademicYearRequest extends FormRequest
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
            'name' => ['required', 'unique:academic_years,name', 'regex:/^\d{4}\/\d{4}$/'],
        ];
    }

    public function attributes(): array
    {
        return [
            'name' => 'اسم العام الدراسي',
        ];
    }
}
