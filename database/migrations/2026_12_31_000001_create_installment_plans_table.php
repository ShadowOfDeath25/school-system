<?php

use App\Models\Student;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('installment_plans', function (Blueprint $table) {
            $table->id();
            $table->foreignIdFor(Student::class)->constrained()->cascadeOnDelete();
            $table->string('academic_year');
            $table->string('status')->default('active');
            $table->string('active_scope')->nullable()->unique();
            $table->string('schedule_type');
            $table->string('generation_mode');
            $table->date('first_payment_date');
            $table->decimal('down_payment_amount', 10, 2)->default(0);
            $table->unsignedSmallInteger('grace_days')->default(0);
            $table->decimal('total_scheduled_amount', 10, 2);
            $table->decimal('baseline_remaining_amount', 10, 2);
            $table->unsignedBigInteger('payments_watermark_id')->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('cancelled_at')->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['student_id', 'academic_year', 'status'], 'installment_plans_student_year_status_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('installment_plans');
    }
};
