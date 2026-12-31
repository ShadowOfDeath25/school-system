<?php

use App\Models\InstallmentPlan;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('installments', function (Blueprint $table) {
            $table->id();
            $table->foreignIdFor(InstallmentPlan::class)->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('sequence');
            $table->date('due_date');
            $table->decimal('amount', 10, 2);
            $table->decimal('paid_amount', 10, 2)->default(0);
            $table->date('paid_at')->nullable();
            $table->string('notes')->nullable();
            $table->timestamps();

            $table->index(['installment_plan_id', 'due_date', 'sequence'], 'installments_plan_due_seq_idx');
            $table->index(['due_date', 'paid_amount'], 'installments_due_paid_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('installments');
    }
};
