<?php

namespace App\Models;

use App\Enums\Semester;
use App\Traits\LogsActivityInArabic;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SecretNumber extends Model
{
    use HasFactory, LogsActivityInArabic;

    protected $fillable = [
        'academic_year',
        'semester',
        'group_number',
        'seat_from',
        'seat_to',
        'secret_from',
        'secret_to',
    ];

    protected $casts = [
        'seat_from' => 'integer',
        'seat_to' => 'integer',
        'secret_from' => 'integer',
        'secret_to' => 'integer',
        'semester' => Semester::class,
    ];

    public function assignments(): HasMany
    {
        return $this->hasMany(StudentSecretAssignment::class, 'secret_number_id');
    }

    /**
     * Check if this is a legacy record (created before the run-based system).
     */
    public function isLegacy(): bool
    {
        return $this->seat_from === null || $this->seat_to === null;
    }
}
