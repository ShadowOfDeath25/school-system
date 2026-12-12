<?php

namespace App\Models;

use App\Enums\Semester;
use App\Traits\LogsActivityInArabic;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SeatNumber extends Model
{
    use HasFactory, LogsActivityInArabic;

    protected $fillable = [
        'level',
        'grade',
        'language',
        'academic_year',
        'starts_at',
        'ends_at',
        'semester',
        'sorting',
    ];

    protected $casts = [
        'starts_at' => 'integer',
        'ends_at' => 'integer',
        'semester' => Semester::class,
    ];

    public function assignments(): HasMany
    {
        return $this->hasMany(StudentSeatAssignment::class, 'seat_number_id');
    }

    /**
     * Get the seat assignment for a specific year and semester scope.
     */
    public function assignmentForScope(string $year, Semester $semester): ?StudentSeatAssignment
    {
        // For a semester, try to get that semester's assignment, otherwise fall back to year-long
        if ($semester === Semester::YearLong) {
            return StudentSeatAssignment::where('student_id', $this->assignments->first()?->student_id ?? 0)
                ->where('academic_year', $year)
                ->whereHas('seatNumberConfig', fn ($q) => $q->where('academic_year', $year)->where('semester', Semester::YearLong))
                ->first();
        }

        // Try the specific semester first, then fall back to year-long
        return StudentSeatAssignment::where('student_id', $this->assignments->first()?->student_id ?? 0)
            ->where('academic_year', $year)
            ->whereHas('seatNumberConfig', fn ($q) => $q->where('academic_year', $year)->whereIn('semester', [$semester, Semester::YearLong]))
            ->orderBy('semester', 'desc')
            ->first();
    }

    /**
     * Scope a query to get assignments for a specific scope.
     */
    public function scopeForScope(Builder $query, string $year, Semester $semester): Builder
    {
        // For a semester, return assignments for that semester or year-long fallback
        if ($semester === Semester::YearLong) {
            return $query->whereHas('seatNumberConfig', fn ($q) => $q->where('academic_year', $year)->where('semester', Semester::YearLong));
        }

        // Try the specific semester first, then fall back to year-long
        return $query->whereHas('seatNumberConfig', fn ($q) => $q->where('academic_year', $year)->whereIn('semester', [$semester, Semester::YearLong]));
    }
}
