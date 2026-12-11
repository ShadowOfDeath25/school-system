<?php

namespace App\Http\Requests\Subject;

use App\Http\Requests\Subject\Concerns\ValidatesFinalExamGate;
use App\Models\Grade;
use App\Services\GradingComponentService;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class UpdateGradeSubjectsRequest extends FormRequest
{
    use ValidatesFinalExamGate;
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'min_marks' => ['numeric', 'min:0'],
            'final_min_marks' => ['nullable', 'numeric', 'min:0'],
            'subject_id' => ['required', 'exists:subjects,id'],
            'components' => ['array', 'min:1'],
            'components.*.id' => ['nullable', 'string', 'max:255'],
            'components.*.name' => ['required_with:components', 'string', 'max:255'],
            'components.*.marks' => ['required_with:components', 'numeric', 'gt:0'],
            'components.*.is_final_exam' => ['required_with:components', 'boolean'],
            'components.*.is_monthly_exam' => ['nullable', 'boolean'],
            'use_monthly_median' => ['nullable', 'boolean'],
            'added_to_total' => ['boolean'],
            'added_to_report' => ['boolean'],
            'semester' => ['string', 'in:الاول,الثاني,طوال العام'],
            'language' => ['string', 'in:عربي,لغات'],
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            $components = $this->input('components', []);
            if (! is_array($components)) {
                return;
            }

            $validComponents = array_values(array_filter($components, 'is_array'));
            $grade = $this->route('grade');
            $existingPivot = $grade instanceof Grade && $this->filled('subject_id')
                ? $grade->subjects()->where('subject_id', $this->input('subject_id'))->first()?->pivot
                : null;

            $effectiveComponents = $this->has('components') ? $validComponents : ($existingPivot?->components ?? []);
            $effectiveSemester = $this->input('semester') ?? $existingPivot?->semester;
            $effectiveFinalMin = $this->has('final_min_marks')
                ? $this->input('final_min_marks')
                : $existingPivot?->final_min_marks;

            $this->validateFinalExamGate(
                $validator,
                $components,
                $effectiveComponents,
                $effectiveSemester,
                $effectiveFinalMin,
            );

            if (! $this->filled('min_marks') || empty($validComponents)) {
                return;
            }

            $useMedian = filter_var($this->input('use_monthly_median', false), FILTER_VALIDATE_BOOLEAN);
            $totalMarks = app(GradingComponentService::class)->totalMarks($validComponents, $useMedian, $effectiveSemester);

            if ((float) $this->min_marks > $totalMarks) {
                $validator->errors()->add(
                    'min_marks',
                    'الحد الأدنى للدرجات لا يمكن أن يكون أكبر من مجموع درجات المكونات.'
                );
            }
        });
    }
}