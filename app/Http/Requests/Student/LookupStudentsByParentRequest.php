<?php

namespace App\Http\Requests\Student;

use Illuminate\Foundation\Http\FormRequest;

class LookupStudentsByParentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('nid') && is_string($this->nid)) {
            $this->merge([
                'nid' => preg_replace('/[\s\x{200E}\x{200F}-]+/u', '', $this->nid),
            ]);
        }
    }

    public function rules(): array
    {
        return [
            'nid' => ['required', 'string', 'regex:/^[0-9]{14}$/'],
            'include_inactive' => ['sometimes', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'nid.required' => 'يرجى إدخال الرقم القومي لولي الأمر',
            'nid.regex' => 'يجب أن يتكون الرقم القومي لولي الأمر من أربعة عشر رقماً',
        ];
    }

    public function attributes(): array
    {
        return [
            'nid' => 'الرقم القومي لولي الأمر',
            'include_inactive' => 'تضمين الطلاب غير المقيدين حالياً',
        ];
    }
}
