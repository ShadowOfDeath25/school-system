<?php

namespace App\Http\Requests\Parent;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateParentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['string'],
            'gender' => ['in:male,female'],
            'phone_number' => ['nullable', 'string',
                'regex:/^(?:\+20|0)?1[0125][0-9]{8}$/',
                Rule::unique('parents', 'phone_number')
                    ->ignore($this->route('parent'))],
            'edu' => ['string'],
            'student_id' => ['exists:students,id'],
            'job' => ['string'],
            'nid' => ['string', 'regex:/^[0-9]{14}$/'],
        ];
    }

    public function attributes(): array
    {
        return [
            'name' => 'اسم ولي الأمر',
        ];
    }
}
