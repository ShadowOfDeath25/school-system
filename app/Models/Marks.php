<?php

namespace App\Models;

use App\Traits\LogsActivityInArabic;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Marks extends Model
{
    use HasFactory, LogsActivityInArabic;

    protected $fillable = [
        'student_id',
        'grade_subject_id',
        'exam_id',
        'marks',
        'component_id',
        'semester',
        'academic_year',
        'round',
    ];

    protected $attributes = [
        'round' => 'first',
    ];

    protected $casts = [
        'marks' => 'decimal:1',
        'round' => 'string',
    ];

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function gradeSubject(): BelongsTo
    {
        return $this->belongsTo(GradeSubject::class, 'grade_subject_id');
    }

    public function exam(): BelongsTo
    {
        return $this->belongsTo(Exam::class);
    }

    public function getComponentAttribute(): ?array
    {
        return ($this->gradeSubject ?? $this->exam?->gradeSubject)?->component($this->component_id);
    }
}
