<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('grade_subject', function (Blueprint $table) {
            $table->float('final_min_marks')->nullable()->default(null)->after('min_marks');
        });
    }

    public function down(): void
    {
        Schema::table('grade_subject', function (Blueprint $table) {
            $table->dropColumn('final_min_marks');
        });
    }
};
