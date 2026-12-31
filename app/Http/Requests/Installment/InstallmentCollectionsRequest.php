<?php

namespace App\Http\Requests\Installment;

use App\Services\Installment\InstallmentCollectionsService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class InstallmentCollectionsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'academic_year' => ['required', 'string', 'exists:academic_years,name'],
            'bucket' => ['nullable', 'string', Rule::in(InstallmentCollectionsService::BUCKETS)],
            'language' => ['nullable', 'string', Rule::in(['عربي', 'لغات'])],
            'level' => ['nullable', 'string', Rule::in(['ابتدائي', 'اعدادي', 'رياض أطفال'])],
            'grade' => ['nullable', 'integer', 'min:1', 'max:11'],
            'classroom' => ['nullable', 'integer', 'exists:classrooms,id'],
            'search' => ['nullable', 'string', 'max:255'],
            'include_inactive' => ['nullable', 'boolean'],
            'as_of' => ['nullable', 'date'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
            'export' => ['nullable', 'string', Rule::in(['pdf', 'excel'])],
        ];
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('include_inactive')) {
            $this->merge([
                'include_inactive' => filter_var($this->include_inactive, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? false,
            ]);
        }
    }

    public function attributes(): array
    {
        return [
            'academic_year' => 'العام الدراسي',
            'bucket' => 'حالة الاستحقاق',
            'language' => 'اللغة',
            'level' => 'المرحلة',
            'grade' => 'الصف',
            'classroom' => 'الفصل',
            'search' => 'البحث',
            'include_inactive' => 'تضمين المسحوب ملفاتهم والمحولين',
            'as_of' => 'حتى تاريخ',
            'per_page' => 'عدد النتائج في الصفحة',
            'export' => 'صيغة التصدير',
        ];
    }
}
