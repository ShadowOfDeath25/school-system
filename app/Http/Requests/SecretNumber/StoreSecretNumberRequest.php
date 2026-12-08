<?php

namespace App\Http\Requests\SecretNumber;

use App\Enums\Semester;
use App\Models\SecretNumber;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreSecretNumberRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'academic_year' => ['required', 'exists:academic_years,name'],
            'semester' => ['nullable', 'string', Rule::in(['الأول', 'الثاني', 'طوال العام', 'الاول'])],
            'group_number' => ['nullable', 'numeric', 'max:255'],
            'seat_from' => ['required', 'integer', 'min:1'],
            'seat_to' => ['required', 'integer', 'gte:seat_from'],
            'secret_from' => ['required', 'integer', 'min:1'],
            'secret_to' => ['required', 'integer', 'gte:secret_from'],
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            // Base rules failed: the range fields may be null/non-int, so skip the cross-field checks.
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $semester = $this->getNormalizedSemester();

            // Validate range lengths match
            $seatRangeLength = $this->seat_to - $this->seat_from;
            $secretRangeLength = $this->secret_to - $this->secret_from;

            if ($seatRangeLength !== $secretRangeLength) {
                $validator->errors()->add('seat_from', 'نطاق أرقام الجلوس يجب أن يكون بنفس طول نطاق الأرقام السرية');
                $validator->errors()->add('secret_from', 'نطاق أرقام الجلوس يجب أن يكون بنفس طول نطاق الأرقام السرية');
            }

            // Validate ranges are valid (from <= to)
            if ($this->seat_from > $this->seat_to) {
                $validator->errors()->add('seat_from', 'نطاق أرقام الجلوس غير صحيح (من يجب أن يكون أصغر من إلى)');
                $validator->errors()->add('seat_to', 'نطاق أرقام الجلوس غير صحيح (من يجب أن يكون أصغر من إلى)');
            }
            if ($this->secret_from > $this->secret_to) {
                $validator->errors()->add('secret_from', 'نطاق الأرقام السرية غير صحيح (من يجب أن يكون أصغر من إلى)');
                $validator->errors()->add('secret_to', 'نطاق الأرقام السرية غير صحيح (من يجب أن يكون أصغر من إلى)');
            }

            // Check for overlapping secret ranges
            try {
                $guard = app(\App\Services\NumberRangeGuard::class);
                $guard->assertNoSecretOverlap(
                    (string) $this->academic_year,
                    $semester,
                    $this->secret_from,
                    $this->secret_to
                );
            } catch (\Illuminate\Validation\ValidationException $e) {
                // The guard repeats one message on both range fields; report it once so `message` isn't suffixed with "(and N more)".
                foreach (collect($e->errors())->flatten()->unique() as $error) {
                    $validator->errors()->add('secret_from', $error);
                }
            }
        });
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
