<?php

namespace App\Http\Requests\Subject\Concerns;

use App\Models\GradeSubject;
use Illuminate\Validation\Validator;

trait ValidatesFinalExamGate
{
    protected function validateFinalExamGate(
        Validator $validator,
        array $submittedComponents,
        array $effectiveComponents,
        ?string $effectiveSemester,
        mixed $effectiveFinalMinMarks,
    ): void {
        foreach ($submittedComponents as $index => $component) {
            if (! is_array($component)) {
                continue;
            }

            $isMonthly = filter_var($component['is_monthly_exam'] ?? false, FILTER_VALIDATE_BOOLEAN);
            $isFinal = filter_var($component['is_final_exam'] ?? false, FILTER_VALIDATE_BOOLEAN);

            if ($isMonthly && $isFinal) {
                $validator->errors()->add(
                    "components.{$index}.is_final_exam",
                    'لا يمكن أن يكون المكون اختباراً شهرياً واختباراً نهائياً في نفس الوقت.'
                );
            }
        }

        $effectiveComponents = array_values(array_filter($effectiveComponents, 'is_array'));

        if ($effectiveFinalMinMarks === null || $effectiveFinalMinMarks === '' || empty($effectiveComponents)) {
            return;
        }

        $gs = new GradeSubject([
            'components' => $effectiveComponents,
            'semester' => $effectiveSemester,
        ]);

        $maxFinal = $gs->maxFinalExamScore();

        if ((float) $effectiveFinalMinMarks > $maxFinal) {
            $validator->errors()->add(
                'final_min_marks',
                'الحد الأدنى للامتحان النهائي لا يمكن أن يكون أكبر من درجة الامتحان النهائي.'
            );
        }
    }
}
