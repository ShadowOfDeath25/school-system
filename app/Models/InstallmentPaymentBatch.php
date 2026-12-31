<?php

namespace App\Models;

use App\Traits\LogsActivityInArabic;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class InstallmentPaymentBatch extends Model
{
    use LogsActivityInArabic;

    protected $fillable = [
        'installment_plan_id',
        'student_id',
        'academic_year',
        'total_amount',
        'payment_date',
        'is_down_payment',
        'recipient_id',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'total_amount' => 'decimal:2',
            'payment_date' => 'date',
            'is_down_payment' => 'boolean',
        ];
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(InstallmentPlan::class, 'installment_plan_id');
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function recipient(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recipient_id');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class, 'installment_payment_batch_id');
    }
}
