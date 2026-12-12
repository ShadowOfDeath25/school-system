<?php

namespace App\Http\Resources;

use App\Enums\Grade;
use App\Enums\Semester;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SeatNumberResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'level' => $this->level,
            'grade' => Grade::from((int) $this->grade)->label(),
            'grade_value' => (int) $this->grade,
            'language' => $this->language,
            'academic_year' => $this->academic_year,
            'starts_at' => $this->starts_at,
            'ends_at' => $this->ends_at,
            'semester' => $this->semester?->value ?? $this->semester,
            'sorting' => $this->sorting,
        ];
    }
}
