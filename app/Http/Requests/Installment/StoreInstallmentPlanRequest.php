<?php

namespace App\Http\Requests\Installment;

use App\Enums\InstallmentGenerationMode;
use App\Enums\InstallmentScheduleType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreInstallmentPlanRequest extends FormRequest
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
            'down_payment_date' => ['nullable', 'date'],
            'grace_days' => ['nullable', 'integer', 'min:0', 'max:365'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'installments' => ['required', 'array', 'min:1', 'max:120'],
            'installments.*.due_date' => ['required', 'date'],
            'installments.*.amount' => ['required', 'numeric', 'min:0.01', 'max:99999999.99', 'decimal:0,2'],
            'installments.*.notes' => ['nullable', 'string', 'max:255'],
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
            'down_payment_date' => 'تاريخ دفع المقدم',
            'grace_days' => 'فترة السماح',
            'notes' => 'ملاحظات',
            'installments' => 'الأقساط',
            'installments.*.due_date' => 'تاريخ استحقاق القسط',
            'installments.*.amount' => 'قيمة القسط',
            'installments.*.notes' => 'ملاحظات القسط',
        ];
    }
}
