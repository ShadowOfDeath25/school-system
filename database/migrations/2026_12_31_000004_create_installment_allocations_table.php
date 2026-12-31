<?php

use App\Models\Installment;
use App\Models\InstallmentPlan;
use App\Models\Payment;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('installment_allocations', function (Blueprint $table) {
            $table->id();
            $table->foreignIdFor(InstallmentPlan::class)->constrained()->cascadeOnDelete();
            $table->foreignIdFor(Installment::class)->constrained()->cascadeOnDelete();
            $table->foreignIdFor(Payment::class)->constrained()->cascadeOnDelete();
            $table->decimal('amount', 10, 2);
            $table->timestamps();

            $table->unique(['installment_id', 'payment_id'], 'installment_allocations_inst_payment_unique');
            $table->index(['installment_plan_id', 'payment_id'], 'installment_allocations_plan_payment_idx');
            $table->index('payment_id', 'installment_allocations_payment_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('installment_allocations');
    }
};
