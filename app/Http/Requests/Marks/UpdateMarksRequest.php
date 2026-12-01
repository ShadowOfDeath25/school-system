<?php

namespace App\Http\Requests\Marks;

use App\Models\AcademicYear;
use App\Models\Exam;
use App\Models\GradeSubject;
use App\Models\Marks;
use App\Models\Student;
use App\Services\GradingComponentService;
use Illuminate\Foundation\Http\FormRequest;

class UpdateMarksRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $merge = [];

        if (! $this->filled('academic_year')) {
            $merge['academic_year'] = AcademicYear::activeCached()?->name;
        }

        if ($this->filled('semester')) {
            $merge['semester'] = GradingComponentService::normalizeSemester($this->input('semester'));
        }

        if ($merge !== []) {
            $this->merge($merge);
        }
    }

    public function rules(): array
    {
        return [
            'student_id' => ['exists:students,id'],
            'grade_subject_id' => ['exists:grade_subject,id'],
            'exam_id' => ['nullable', 'exists:exams,id'],
            'marks' => ['nullable', 'numeric', 'min:0'],
            'component_id' => ['string'],
            'semester' => ['string', 'in:الأول,الثاني'],
            'round' => ['string', 'in:first,second'],
            'academic_year' => ['string', 'exists:academic_years,name'],
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            $mark = null;
            $markParam = $this->route('mark');

            if ($markParam) {
                $mark = is_object($markParam) ? $markParam : Marks::find($markParam);
            }

            $componentId = $this->input('component_id', $mark?->component_id);
            $studentId = $this->input('student_id', $mark?->student_id);
            $gradeSubjectId = $this->input('grade_subject_id', $mark?->grade_subject_id);
            $examId = $this->input('exam_id', $mark?->exam_id);

            if (! $gradeSubjectId && $examId) {
                $gradeSubjectId = Exam::where('id', $examId)->value('grade_subject_id');
            }

            if (! $componentId || ! $studentId || ! $gradeSubjectId) {
                return;
            }

            $student = Student::find($studentId);
            $gradeSubject = GradeSubject::with('grade')->find($gradeSubjectId);

            if (! $student || ! $gradeSubject) {
                return;
            }

            $component = $gradeSubject->component($componentId);

            if (! $component) {
                $validator->errors()->add('component_id', 'المكون المختار غير موجود لهذه المادة.');

                return;
            }

            if ($this->filled('marks') && (float) $this->marks > (float) ($component['marks'] ?? 0)) {
                $validator->errors()->add('marks', 'لا يمكن إدخال درجة أكبر من الدرجة الكلية للمكون.');

                return;
            }

            $expectedGrade = $gradeSubject->grade?->grade ?? $gradeSubject->grade_id;
            if ((int) $student->grade !== (int) $expectedGrade || $student->language !== $gradeSubject->language) {
                $validator->errors()->add('grade_subject_id', 'المادة المختارة غير متاحة لهذا الطالب.');
            }
        });
    }
}
