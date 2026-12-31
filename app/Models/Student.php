<?php

namespace App\Models;

use App\Enums\PaymentType;
use App\Enums\Semester;
use App\Observers\StudentObserver;
use App\Traits\LogsActivityInArabic;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[ObservedBy([StudentObserver::class])]
class Student extends Model
{
    use HasFactory, LogsActivityInArabic;

    public ?bool $preloadedHasSiblings = null;

    protected $fillable = [
        'name_in_arabic',
        'name_in_english',
        'nid',
        'birth_date',
        'birth_address',
        'note',
        'gender',
        'religion',
        'nationality',
        'classroom_id',
        'withdrawn',
        'transferred_out',
        'reg_number',
        'status',
        'language',
        'level',
        'grade',
        'tuition_id',
        'administrative_id',
        'has_siblings',
        'guardian_id',
        'photo',
    ];

    public function classroom(): BelongsTo
    {
        return $this->belongsTo(Classroom::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function installmentPlans(): HasMany
    {
        return $this->hasMany(InstallmentPlan::class);
    }

    public function activeInstallmentPlanFor(string $academicYear): HasOne
    {
        return $this->hasOne(InstallmentPlan::class)
            ->where('academic_year', $academicYear)
            ->where('status', 'active');
    }

    public function parents(): BelongsToMany
    {
        return $this->belongsToMany(Guardian::class, 'parent_student', 'student_id', 'parent_id');
    }

    public function guardian(): BelongsTo
    {
        return $this->belongsTo(Guardian::class, 'guardian_id');
    }

    public function bookPurchases(): HasMany
    {
        return $this->hasMany(BookPurchase::class);
    }

    public function uniformPurchases(): HasMany
    {
        return $this->hasMany(UniformPurchase::class);
    }

    protected function hasSiblings(): Attribute
    {
        return Attribute::make(
            get: function () {
                if ($this->preloadedHasSiblings !== null) {
                    return $this->preloadedHasSiblings;
                }

                if (! $this->relationLoaded('parents')) {
                    return false;
                }
                $parentIds = $this->parents->pluck('id');
                if ($parentIds->isEmpty()) {
                    return false;
                }

                return GuardianStudent::whereIn('parent_id', $parentIds)
                    ->where('student_id', '!=', $this->id)
                    ->exists();
            }
        );
    }

    public function getFatherAttribute(): ?Guardian
    {
        if ($this->relationLoaded('parents')) {
            return $this->parents->firstWhere('gender', 'male');
        }

        if ($this->relationLoaded('guardian') && $this->guardian?->gender === 'male') {
            return $this->guardian;
        }

        return $this->parents()->where('gender', 'male')->first();
    }

    public function getFatherNameAttribute(): ?string
    {
        return $this->father?->name;
    }

    public function getFullNameAttribute(): string
    {
        $fatherName = $this->father?->name;

        if (! $fatherName || str_contains((string) $this->name_in_arabic, $fatherName)) {
            return $this->name_in_arabic ?? '';
        }

        return trim("{$this->name_in_arabic} {$fatherName}");
    }

    public function parentPhonesDisplay(string $fallback = '—'): string
    {
        $parents = $this->relationLoaded('parents') ? $this->parents : $this->parents()->get();
        $guardian = $this->relationLoaded('guardian') ? $this->guardian : $this->guardian()->first();

        $phones = $parents
            ->sortByDesc(fn (Guardian $parent) => $parent->gender === 'male')
            ->pluck('phone_number')
            ->push($guardian?->phone_number)
            ->map(fn (?string $phone) => trim((string) $phone))
            ->filter()
            ->unique()
            ->values();

        return $phones->isEmpty() ? $fallback : $phones->implode(' / ');
    }

    public function isActive(): bool
    {
        return ! $this->withdrawn
            && ! $this->transferred_out
            && $this->status !== 'متخرج';
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query
            ->where(fn (Builder $q) => $q->whereNull('withdrawn')->orWhere('withdrawn', false))
            ->where(fn (Builder $q) => $q->whereNull('transferred_out')->orWhere('transferred_out', false))
            ->where(fn (Builder $q) => $q->whereNull('status')->orWhere('status', '!=', 'متخرج'));
    }

    public function scopeSearchByFullName(Builder $query, string $search): Builder
    {
        $parts = preg_split('/\s+/', trim($search), 2);

        return $query->where(function (Builder $q) use ($search, $parts) {
            $q->where('name_in_arabic', 'like', "%{$search}%")
                ->orWhere('name_in_english', 'like', "%{$search}%")
                ->orWhere('nid', 'like', "%{$search}%")
                ->orWhere('reg_number', 'like', "%{$search}%")
                ->orWhereHas('parents', fn ($pq) => $pq->where('name', 'like', "%{$search}%"));

            if (count($parts) === 2) {
                $q->orWhere(function (Builder $sub) use ($parts) {
                    $sub->where('name_in_arabic', 'like', "%{$parts[0]}%")
                        ->whereHas('parents', fn ($pq) => $pq->where('name', 'like', "%{$parts[1]}%"));
                });
            }
        });
    }

    public function assignPaymentValues(): void
    {
        if (! $this->classroom_id) {
            return;
        }

        $classroom = $this->classroom ?: Classroom::find($this->classroom_id);

        if (! $classroom) {
            return;
        }

        $values = PaymentValue::where('language', $this->language)
            ->where('level', $classroom->level)
            ->where('academic_year', $classroom->academic_year)
            ->get();

        foreach ($values as $value) {
            if ($value->type === PaymentType::ADMINISTRATIVE->value) {
                $this->administrative()->associate($value);
            }
            if ($value->type === PaymentType::TUITION->value) {
                $this->tuition()->associate($value);
            }
        }
    }

    public function extraDues(): HasMany
    {
        return $this->hasMany(ExtraDue::class);
    }

    public function tuition(): BelongsTo
    {
        return $this->belongsTo(PaymentValue::class, 'tuition_id');
    }

    public function administrative(): BelongsTo
    {
        return $this->belongsTo(PaymentValue::class, 'administrative_id');
    }

    public function assignRegNum(): void
    {
        if ($this->reg_number) {
            return;
        }

        $date = Carbon::parse($this->birth_date);
        $prefix = $date->format('y').$date->format('m');

        $latest = Student::where('reg_number', 'like', $prefix.'%')
            ->orderBy('reg_number', 'desc')
            ->first();

        if (! $latest) {
            $sequence = 1;
        } else {
            $sequence = intval(substr($latest->reg_number, 4)) + 1;
        }

        $this->reg_number = $prefix.str_pad($sequence, 3, '0', STR_PAD_LEFT);
    }

    public function getBooksDueAttribute()
    {
        return $this->bookPurchases?->sum(
            fn ($p) => $p->quantity * ($p->book->price ?? 0)
        ) ?? 0;
    }

    public function getUniformDueAttribute()
    {
        return $this->uniformPurchases?->sum(
            fn ($p) => $p->quantity * ($p->uniform->price ?? 0)
        );
    }

    public function marks(): HasMany
    {
        return $this->hasMany(Marks::class);
    }

    public function transfers(): HasMany
    {
        return $this->hasMany(StudentTransfer::class);
    }

    public function seatAssignments(): HasMany
    {
        return $this->hasMany(StudentSeatAssignment::class);
    }

    public function seatAssignmentForScope(string $year, Semester $semester): HasOne
    {
        return $this->hasOne(StudentSeatAssignment::class)
            ->where('academic_year', $year)
            ->where('semester', $semester);
    }

    public function secretAssignments(): HasMany
    {
        return $this->hasMany(StudentSecretAssignment::class);
    }

    public function secretAssignmentForScope(string $year, Semester $semester): HasOne
    {
        return $this->hasOne(StudentSecretAssignment::class)
            ->where('academic_year', $year)
            ->where('semester', $semester);
    }

    /**
     * Get the seat number for a specific year and semester scope.
     */
    public function seatNumberFor(string $year, Semester $semester): ?int
    {
        $assignment = StudentSeatAssignment::forScope($year, $semester)
            ->where('student_id', $this->id)
            ->first();

        return $assignment?->assigned_number;
    }

    /**
     * Get the secret number for a specific year and semester scope.
     */
    public function secretNumberFor(string $year, Semester $semester): ?int
    {
        $assignment = StudentSecretAssignment::forScope($year, $semester)
            ->where('student_id', $this->id)
            ->first();

        return $assignment?->assigned_number;
    }

    public function getRequiredExamsAttribute()
    {
        if (! $this->classroom_id) {
            return collect();
        }

        $recordedKeys = Marks::where('student_id', $this->id)
            ->whereNotNull('marks')
            ->get(['grade_subject_id', 'component_id'])
            ->map(fn ($m) => $m->grade_subject_id.'|'.$m->component_id)
            ->all();

        return Exam::whereHas('gradeSubject', function ($q) {
            $q->whereHas('grade', fn ($gq) => $gq->where('grade', $this->grade))
                ->where('language', $this->language);
        })
            ->whereDoesntHave('marks', function ($q) {
                $q->where('marks.student_id', $this->id);
            })
            ->get()
            ->reject(fn ($exam) => in_array($exam->grade_subject_id.'|'.$exam->component_id, $recordedKeys, true))
            ->values();
    }
}
