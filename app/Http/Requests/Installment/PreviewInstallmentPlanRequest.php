<?php

namespace App\Http\Requests\Installment;

use App\Enums\InstallmentGenerationMode;
use App\Enums\InstallmentScheduleType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PreviewInstallmentPlanRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'academic_year' => ['required', 'string', 'exists:academic_years,name'],
            'schedule_type' => ['required', 'string', Rule::enum(InstallmentScheduleType::class)],
            'generation_mode' => ['required', 'string', Rule::enum(InstallmentGenerationMode::class)],
            'first_payment_date' => ['required', 'date'],
            'down_payment_amount' => ['nullable', 'numeric', 'min:0', 'max:99999999.99', 'decimal:0,2'],
            'count' => [
                Rule::requiredIf(fn () => $this->input('generation_mode') === InstallmentGenerationMode::Count->value && $this->input('schedule_type') !== InstallmentScheduleType::PerSemester->value),
                'nullable',
                'integer',
                'min:1',
                'max:120',
            ],
            'fixed_amount' => [
                'required_if:generation_mode,fixed_amount',
                'nullable',
                'numeric',
                'min:0.01',
                'max:99999999.99',
                'decimal:0,2',
            ],
            'second_semester_date' => ['nullable', 'date', 'after:first_payment_date'],
        ];
    }

    public function attributes(): array
    {
        return [
            'academic_year' => 'العام الدراسي',
            'schedule_type' => 'نظام السداد',
            'generation_mode' => 'طريقة الحساب',
            'first_payment_date' => 'تاريخ أول قسط',
            'down_payment_amount' => 'المقدم',
            'count' => 'عدد الأقساط',
            'fixed_amount' => 'قيمة القسط الثابتة',
            'second_semester_date' => 'تاريخ قسط الترم الثاني',
        ];
    }
}
