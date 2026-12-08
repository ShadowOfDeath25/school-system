<?php

namespace App\Http\Requests\SeatNumber;

use App\Enums\Semester;
use App\Models\SeatNumber;
use Illuminate\Foundation\Http\FormRequest;

class UpdateSeatNumberRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'level' => ['string', 'max:255', 'in:ابتدائي,رياض أطفال,اعدادي'],
            'grade' => ['integer'],
            'academic_year' => ['exists:academic_years,name'],
            'language' => ['string', 'max:255', 'in:عربي,لغات'],
            'starts_at' => ['numeric'],
            'ends_at' => ['numeric'],
            'semester' => ['string', 'in:الأول,الثاني,طوال العام,الاول'],
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            $record = SeatNumber::find((int) $this->route('seat_number'));

            if (! $record) {
                return;
            }

            $level = $this->level ?? $record->level;
            $grade = $this->grade ?? $record->grade;
            $language = $this->language ?? $record->language;
            $academicYear = $this->academic_year ?? $record->academic_year;
            $semester = $this->input('semester', $record->semester);
            $normalizedSemester = Semester::normalize($semester);
            $startsAt = $this->starts_at ?? $record->starts_at;
            $endsAt = $this->ends_at ?? $record->ends_at;

            $overlap = SeatNumber::where('level', $level)
                ->where('grade', (string) $grade)
                ->where('language', $language)
                ->where('academic_year', $academicYear)
                ->where('id', '!=', $record->id)
                ->where('starts_at', '<=', (int) $endsAt)
                ->where('ends_at', '>=', (int) $startsAt)
                ->where(function ($q) use ($normalizedSemester) {
                    // Check for conflicting scopes (same semester or year-long)
                    $q->where('semester', $normalizedSemester->value)
                      ->orWhere('semester', Semester::YearLong->value);
                })
                ->exists();

            if ($overlap) {
                $validator->errors()->add('starts_at', 'نطاق أرقام الجلوس يتداخل مع نطاق موجود لنفس العام');
            }
        });
    }

    protected function prepareForValidation(): void
    {
        $semester = $this->input('semester');
        if ($semester !== null) {
            $this->merge([
                'semester' => Semester::normalize($semester)->value,
            ]);
        }
    }
}
