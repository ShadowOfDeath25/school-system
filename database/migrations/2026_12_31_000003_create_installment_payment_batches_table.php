<?php

use App\Models\InstallmentPlan;
use App\Models\Student;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('installment_payment_batches', function (Blueprint $table) {
            $table->id();
            $table->foreignIdFor(InstallmentPlan::class)->constrained()->cascadeOnDelete();
            $table->foreignIdFor(Student::class)->constrained()->cascadeOnDelete();
            $table->string('academic_year');
            $table->decimal('total_amount', 10, 2);
            $table->date('payment_date');
            $table->boolean('is_down_payment')->default(false);
            $table->foreignId('recipient_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('installment_payment_batches');
    }
};
