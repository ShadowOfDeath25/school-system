<?php

namespace App\Http\Requests\Installment;

use App\Enums\InstallmentGenerationMode;
use App\Enums\InstallmentScheduleType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RegenerateInstallmentPlanRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'schedule_type' => ['required', 'string', Rule::enum(InstallmentScheduleType::class)],
            'generation_mode' => ['required', 'string', Rule::enum(InstallmentGenerationMode::class)],
            'first_payment_date' => ['required', 'date'],
            'count' => [
                Rule::requiredIf(fn () => empty($this->input('installments')) && $this->input('generation_mode') === InstallmentGenerationMode::Count->value && $this->input('schedule_type') !== InstallmentScheduleType::PerSemester->value),
                'nullable',
                'integer',
                'min:1',
                'max:120',
            ],
            'fixed_amount' => [
                Rule::requiredIf(fn () => empty($this->input('installments')) && $this->input('generation_mode') === InstallmentGenerationMode::FixedAmount->value),
                'nullable',
                'numeric',
                'min:0.01',
                'max:99999999.99',
                'decimal:0,2',
            ],
            'second_semester_date' => ['nullable', 'date', 'after:first_payment_date'],
            'grace_days' => ['nullable', 'integer', 'min:0', 'max:365'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'installments' => ['nullable', 'array', 'min:1', 'max:120'],
            'installments.*.due_date' => ['required_with:installments', 'date'],
            'installments.*.amount' => ['required_with:installments', 'numeric', 'min:0.01', 'max:99999999.99', 'decimal:0,2'],
            'installments.*.notes' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function attributes(): array
    {
        return [
            'schedule_type' => 'نظام السداد',
            'generation_mode' => 'طريقة الحساب',
            'first_payment_date' => 'تاريخ أول قسط',
            'count' => 'عدد الأقساط',
            'fixed_amount' => 'قيمة القسط الثابتة',
            'second_semester_date' => 'تاريخ قسط الترم الثاني',
            'grace_days' => 'فترة السماح',
            'notes' => 'ملاحظات',
            'installments' => 'الأقساط',
            'installments.*.due_date' => 'تاريخ استحقاق القسط',
            'installments.*.amount' => 'قيمة القسط',
            'installments.*.notes' => 'ملاحظات القسط',
        ];
    }
}
