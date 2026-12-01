<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class MarksResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $gradeSubject = $this->gradeSubject ?? $this->exam?->gradeSubject;
        $component = $gradeSubject?->component($this->component_id);

        return [
            'id' => $this->id,
            'student_id' => $this->student_id,
            'grade_subject_id' => $this->grade_subject_id,
            'exam_id' => $this->exam_id,
            'marks' => $this->marks !== null ? (float) $this->marks : null,
            'component_id' => $this->component_id,
            'semester' => $this->semester,
            'round' => $this->round,
            'academic_year' => $this->academic_year,
            'student' => $this->whenLoaded('student', fn () => [
                'id' => $this->student->id,
                'name_in_arabic' => $this->student->full_name ?? $this->student->name_in_arabic,
                'reg_number' => $this->student->reg_number,
            ]),
            'grade_subject' => $this->whenLoaded('gradeSubject', fn () => [
                'id' => $this->gradeSubject->id,
                'subject_name' => $this->gradeSubject->subject?->name,
                'semester' => $this->gradeSubject->semester,
            ]),
            'exam' => $this->whenLoaded('exam', fn () => $this->exam ? [
                'id' => $this->exam->id,
                'name' => $this->exam->name,
                'semester' => $this->exam->semester,
                'type' => $this->exam->type,
            ] : null),
            'component_name' => $component['name'] ?? null,
            'component_max_marks' => $component['marks'] ?? null,
            'created_at' => $this->created_at,
        ];
    }
}
