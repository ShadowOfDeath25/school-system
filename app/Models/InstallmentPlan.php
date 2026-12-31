<?php

namespace App\Models;

use App\Enums\InstallmentGenerationMode;
use App\Enums\InstallmentScheduleType;
use App\Traits\LogsActivityInArabic;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class InstallmentPlan extends Model
{
    use LogsActivityInArabic;

    protected $fillable = [
        'student_id',
        'academic_year',
        'status',
        'active_scope',
        'schedule_type',
        'generation_mode',
        'first_payment_date',
        'down_payment_amount',
        'grace_days',
        'total_scheduled_amount',
        'baseline_remaining_amount',
        'payments_watermark_id',
        'notes',
        'created_by',
        'cancelled_at',
        'cancelled_by',
    ];

    protected function casts(): array
    {
        return [
            'schedule_type' => InstallmentScheduleType::class,
            'generation_mode' => InstallmentGenerationMode::class,
            'first_payment_date' => 'date',
            'down_payment_amount' => 'decimal:2',
            'grace_days' => 'integer',
            'total_scheduled_amount' => 'decimal:2',
            'baseline_remaining_amount' => 'decimal:2',
            'payments_watermark_id' => 'integer',
            'cancelled_at' => 'datetime',
        ];
    }

    public static function activeScopeKey(int $studentId, string $academicYear): string
    {
        return "{$studentId}|{$academicYear}";
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', 'active');
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function installments(): HasMany
    {
        return $this->hasMany(Installment::class)->orderBy('due_date')->orderBy('sequence');
    }

    public function paymentBatches(): HasMany
    {
        return $this->hasMany(InstallmentPaymentBatch::class);
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(InstallmentAllocation::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function canceller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }
}
