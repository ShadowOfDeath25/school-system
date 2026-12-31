<?php

namespace App\Http\Requests\Installment;

use App\Services\Installment\GuardianInstallmentsService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class GuardianInstallmentsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'guardian_id' => ['required', 'integer', 'exists:parents,id'],
            'academic_year' => ['required', 'string', 'exists:academic_years,name'],
            'status' => ['nullable', 'string', Rule::in(GuardianInstallmentsService::STATUS_FILTERS)],
            'as_of' => ['nullable', 'date'],
            'export' => ['nullable', 'string', Rule::in(['pdf', 'excel'])],
        ];
    }

    public function attributes(): array
    {
        return [
            'guardian_id' => 'ولي الأمر',
            'academic_year' => 'العام الدراسي',
            'status' => 'حالة القسط',
            'as_of' => 'حتى تاريخ',
            'export' => 'صيغة التصدير',
        ];
    }
}
