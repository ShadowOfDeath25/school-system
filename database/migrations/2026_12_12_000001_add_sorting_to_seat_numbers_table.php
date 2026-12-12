<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('seat_numbers', function (Blueprint $table) {
            // null = unlocked (also every range created before this column existed)
            $table->string('sorting')->nullable()->after('semester');
        });
    }

    public function down(): void
    {
        Schema::table('seat_numbers', function (Blueprint $table) {
            $table->dropColumn('sorting');
        });
    }
};
