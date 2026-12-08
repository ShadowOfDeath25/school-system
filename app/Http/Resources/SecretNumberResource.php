<?php

namespace App\Http\Resources;

use App\Enums\Semester;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SecretNumberResource extends JsonResource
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
            'academic_year' => $this->academic_year,
            'semester' => $this->semester?->value ?? $this->semester,
            'group_number' => $this->group_number,
            'seat_from' => $this->seat_from,
            'seat_to' => $this->seat_to,
            'secret_from' => $this->secret_from,
            'secret_to' => $this->secret_to,
            'assigned_count' => $this->whenLoaded('assignments', fn () => $this->assignments()->count()),
            'is_legacy' => $this->seat_from === null || $this->seat_to === null,
            'created_at' => $this->created_at->toIso8601String(),
        ];
    }
}
