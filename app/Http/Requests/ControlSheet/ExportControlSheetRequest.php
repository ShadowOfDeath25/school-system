<?php

namespace App\Http\Requests\ControlSheet;

use App\Models\AcademicYear;
use Illuminate\Foundation\Http\FormRequest;

class ExportControlSheetRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (! $this->filled('academic_year')) {
            $this->merge([
                'academic_year' => AcademicYear::activeCached()?->name,
            ]);
        }

        if (! $this->filled('round')) {
            $this->merge(['round' => 'first']);
        }

        if (! $this->filled('semester')) {
            $this->merge(['semester' => 'both']);
        }
    }

    public function rules(): array
    {
        return [
            'academic_year' => ['required', 'string', 'exists:academic_years,name'],
            'grade' => ['required', 'integer', 'min:1', 'max:11'],
            'language' => ['required', 'string'],
            'classroom_id' => ['nullable', 'integer', 'exists:classrooms,id'],
            'semester' => ['required', 'string', 'in:both,الأول,الاول,الثاني'],
            'component_name' => ['nullable', 'string'],
            'grade_subject_ids' => ['nullable', 'array'],
            'grade_subject_ids.*' => ['integer', 'exists:grade_subject,id'],
            'round' => ['required', 'string', 'in:first,second'],
        ];
    }
}
