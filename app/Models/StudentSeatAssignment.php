<?php

namespace App\Models;

use App\Enums\Semester;
use App\Traits\LogsActivityInArabic;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Builder;

class StudentSeatAssignment extends Model
{
    use LogsActivityInArabic;

    protected $fillable = [
        'student_id',
        'seat_number_id',
        'assigned_number',
        'academic_year',
        'semester',
    ];

    protected $casts = [
        'semester' => Semester::class,
    ];

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function seatNumberConfig(): BelongsTo
    {
        return $this->belongsTo(SeatNumber::class, 'seat_number_id');
    }

    /**
     * Scope a query to get the assignment for a specific year and semester scope.
     * For a semester, returns the row for that semester, otherwise the year-long row.
     * For YearLong, returns the year-long row only.
     */
    public function scopeForScope(Builder $query, string $year, Semester $semester): Builder
    {
        if ($semester === Semester::YearLong) {
            return $query->where('academic_year', $year)->where('semester', Semester::YearLong);
        }

        // For a semester, try to get that semester's assignment, otherwise fall back to year-long
        return $query->where('academic_year', $year)
            ->whereIn('semester', [$semester, Semester::YearLong])
            ->orderBy('semester', 'desc');
    }

    /**
     * Get the seat number for this assignment.
     */
    public function getSeatNumberAttribute(): ?int
    {
        return $this->seatNumberConfig ? $this->seatNumberConfig->starts_at : null;
    }
}
