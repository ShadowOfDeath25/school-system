<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class GuardianDuesLookupRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('query') && is_string($this->query('query'))) {
            $this->merge([
                'query' => preg_replace('/[\s\x{200E}\x{200F}-]+/u', '', $this->query('query')),
            ]);
        }
    }

    public function rules(): array
    {
        return [
            'query' => ['required', 'string', 'min:8', 'max:20'],
        ];
    }

    public function messages(): array
    {
        return [
            'query.required' => 'يرجى إدخال رقم الهاتف أو الرقم القومي لولي الأمر',
            'query.min' => 'يجب ألا يقل الإدخال عن ٨ أحرف',
            'query.max' => 'يجب ألا يتجاوز الإدخال ٢٠ حرفاً',
        ];
    }

    public function attributes(): array
    {
        return [
            'query' => 'رقم الهاتف أو الرقم القومي',
        ];
    }
}
