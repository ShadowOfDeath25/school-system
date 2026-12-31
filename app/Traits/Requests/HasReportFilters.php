<?php

namespace App\Traits\Requests;

use App\Enums\PaymentType;
use App\Services\StudentReportService;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

trait HasReportFilters
{
    /**
     * Get the common report validation rules.
     *
     * @return array<string, ValidationRule|array<string>|string>
     */
    protected function baseReportFilters(): array
    {
        return [
            'academic_year' => ['required', 'string', 'max:255'],
            'language' => ['nullable', 'string', Rule::in(['عربي', 'لغات'])],
            'level' => ['required_with:grade', 'string', Rule::in(['ابتدائي', 'اعدادي', 'رياض أطفال'])],
            'grade' => ['nullable', 'integer', 'min:1', 'max:12'],
            'classroom' => ['nullable', 'integer', 'exists:classrooms,id'],
            'min' => ['nullable', 'numeric', 'min:0'],
            'sorting' => ['nullable', 'string', Rule::in(['maleFirst', 'femaleFirst'])],
            'type' => ['nullable', 'string', Rule::in([
                PaymentType::ADMINISTRATIVE->value,
                PaymentType::TUITION->value,
                PaymentType::UNIFORM->value,
                PaymentType::BOOK->value,
                PaymentType::ADDITIONAL->value,
                PaymentType::WITHDRAWAL->value,
                StudentReportService::OVERDUE_INSTALLMENTS_TYPE,
            ])],
            'show_notes' => ['nullable', 'boolean'],
            'grouped' => ['nullable', 'boolean'],
            'include_inactive' => ['nullable', 'boolean'],
        ];

    }

    /**
     * Get custom attribute names for validator errors.
     *
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'academic_year' => 'السنة الدراسية',
            'language' => 'اللغة',
            'level' => 'المرحلة',
            'grade' => 'الصف',
            'classroom' => 'الفصل',
            'min' => 'الحد الأدنى للمستحقات',
            'sorting' => 'الترتيب',
            'type' => 'نوع الدفع',
            'show_notes' => 'عرض الملاحظات',
            'grouped' => 'التجميع',
            'include_inactive' => 'تضمين المسحوب ملفاتهم والمحولين',
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'show_notes' => filter_var($this->show_notes, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE),
            'grouped' => filter_var($this->grouped, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE),
            'include_inactive' => filter_var($this->include_inactive, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE),
        ]);
    }
}
