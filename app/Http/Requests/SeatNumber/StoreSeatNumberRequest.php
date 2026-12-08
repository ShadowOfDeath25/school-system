<?php

namespace App\Http\Requests\SeatNumber;

use App\Enums\Semester;
use App\Models\SeatNumber;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreSeatNumberRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'level' => ['required', 'string', 'max:255', 'in:ابتدائي,رياض أطفال,اعدادي'],
            'grade' => ['required', 'integer', 'max:255'],
            'academic_year' => ['required', 'exists:academic_years,name'],
            'language' => ['required', 'string', 'max:255', 'in:عربي,لغات'],
            'starts_at' => [
                'required',
                'numeric',
                function ($attribute, $value, $fail) {
                    $semester = $this->getNormalizedSemester();

                    $overlap = SeatNumber::where('level', $this->level)
                        ->where('grade', (string) $this->grade)
                        ->where('language', $this->language)
                        ->where('academic_year', $this->academic_year)
                        ->where('starts_at', '<=', (int) $this->ends_at)
                        ->where('ends_at', '>=', (int) $value)
                        ->where(function ($q) use ($semester) {
                            // Check for conflicting scopes (same semester or year-long)
                            $q->where('semester', $semester->value)
                              ->orWhere('semester', Semester::YearLong->value);
                        })
                        ->exists();

                    if ($overlap) {
                        $fail('نطاق أرقام الجلوس يتداخل مع نطاق موجود لنفس العام');
                    }
                },
            ],
            'ends_at' => ['required', 'numeric'],
            'sorting' => ['nullable', 'string', Rule::in(['alphabetical', 'males_first', 'females_first'])],
            'semester' => ['nullable', 'string', Rule::in(['الأول', 'الثاني', 'طوال العام', 'الاول'])],
        ];
    }

    protected function getNormalizedSemester(): \App\Enums\Semester
    {
        $value = $this->input('semester', 'طوال العام');
        return Semester::normalize($value);
    }

    protected function prepareForValidation(): void
    {
        $semester = $this->input('semester');
        $this->merge([
            'semester' => Semester::normalize($semester)->value,
        ]);
    }
}
