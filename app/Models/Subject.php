<?php

namespace App\Models;

use App\Traits\LogsActivityInArabic;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Subject extends Model
{
    use HasFactory, LogsActivityInArabic;

    protected $fillable = [
        'name',
        'type',
        'language',
    ];

    public function books(): HasMany
    {
        return $this->hasMany(Book::class);
    }

    public function exams(): HasMany
    {
        return $this->hasMany(Exam::class);
    }

    public function grades(): BelongsToMany
    {
        return $this->BelongsToMany(Grade::class)
            ->using(GradeSubject::class)
            ->withPivot(['id', 'min_marks', 'final_min_marks', 'max_marks', 'grade_id', 'added_to_total', 'added_to_report', 'semester', 'components', 'use_monthly_median']);
    }
}
