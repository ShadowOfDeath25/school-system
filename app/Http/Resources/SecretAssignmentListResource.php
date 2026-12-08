<?php

namespace App\Http\Resources;

use App\Enums\Semester;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SecretAssignmentListResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'student_id' => $this->student_id,
            'student_name' => $this->whenLoaded('student', fn () => $this->student->full_name ?? $this->student->name_in_arabic),
            'assigned_number' => $this->assigned_number,
            'academic_year' => $this->academic_year,
            'semester' => $this->semester?->value ?? $this->semester,
            'secret_number_config_id' => $this->secret_number_id,
        ];
    }
}
