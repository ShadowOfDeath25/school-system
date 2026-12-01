<?php

namespace App\Http\Requests\Marks;

use App\Models\AcademicYear;
use App\Models\Exam;
use App\Models\GradeSubject;
use App\Models\Student;
use App\Services\GradingComponentService;
use Illuminate\Foundation\Http\FormRequest;

class StoreMarksRequest extends FormRequest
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

        if (! $this->filled('round')) {
            $merge['round'] = 'first';
        }

        if (! $this->filled('grade_subject_id') && $this->filled('exam_id')) {
            $exam = Exam::find($this->input('exam_id'));
            if ($exam) {
                $merge['grade_subject_id'] = $exam->grade_subject_id;
                if (! $this->filled('semester')) {
                    $merge['semester'] = $exam->semester;
                }
            }
        }

        if ($this->filled('semester')) {
            $merge['semester'] = GradingComponentService::normalizeSemester($this->input('semester'));
        } elseif ($this->filled('grade_subject_id') && $this->filled('component_id')) {
            $gs = GradeSubject::find($this->input('grade_subject_id'));
            if ($gs) {
                $component = $gs->component((string) $this->input('component_id')) ?? ['id' => (string) $this->input('component_id')];
                $merge['semester'] = GradingComponentService::inferComponentSemester((string) $gs->semester, $component);
            }
        }

        if ($merge !== []) {
            $this->merge($merge);
        }
    }

    public function rules(): array
    {
        return [
            'student_id' => ['required', 'exists:students,id'],
            'grade_subject_id' => ['required', 'exists:grade_subject,id'],
            'exam_id' => ['nullable', 'exists:exams,id'],
            'marks' => ['nullable', 'numeric', 'min:0'],
            'component_id' => ['required', 'string'],
            'semester' => ['required', 'string', 'in:الأول,الثاني'],
            'round' => ['nullable', 'string', 'in:first,second'],
            'academic_year' => ['required', 'string', 'exists:academic_years,name'],
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            $student = Student::find($this->student_id);
            $gradeSubject = GradeSubject::with('grade')->find($this->grade_subject_id);

            if (! $student || ! $gradeSubject) {
                return;
            }

            if ($this->filled('exam_id')) {
                $exam = Exam::find($this->exam_id);
                if ($exam && ($exam->grade_subject_id != $gradeSubject->id || $this->component_id !== $exam->component_id)) {
                    $validator->errors()->add('component_id', 'المكون المختار لا يتطابق مع مكون الامتحان.');

                    return;
                }
            }

            $component = $gradeSubject->component($this->component_id);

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
