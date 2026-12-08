<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // Step 1: Add new columns first
        Schema::table('secret_numbers', function (Blueprint $table) {
            $table->unsignedInteger('seat_from')->nullable()->after('academic_year');
            $table->unsignedInteger('seat_to')->nullable()->after('seat_from');
            $table->unsignedInteger('secret_from')->nullable()->after('seat_to');
            $table->unsignedInteger('secret_to')->nullable()->after('secret_from');
            $table->string('group_name')->nullable()->after('secret_to');
            $table->unsignedInteger('total_seats')->nullable()->after('group_name');
        });

        // Step 2: Backfill data from old columns to new columns
        DB::table('secret_numbers')->whereNotNull('starts_at')->whereNotNull('ends_at')->update([
            'secret_from' => DB::raw('CAST(starts_at AS UNSIGNED)'),
            'secret_to' => DB::raw('CAST(ends_at AS UNSIGNED)'),
        ]);

        // Step 3: Drop old columns
        Schema::table('secret_numbers', function (Blueprint $table) {
            $table->dropColumn(['level', 'grade', 'language', 'group_capacity', 'starts_at', 'ends_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Re-add dropped columns as nullable
        Schema::table('secret_numbers', function (Blueprint $table) {
            $table->string('level')->nullable()->after('academic_year');
            $table->string('grade')->nullable()->after('level');
            $table->string('language')->nullable()->after('grade');
            if (! Schema::hasColumn('secret_numbers', 'group_number')) {
                $table->string('group_number')->nullable()->after('language');
            }
            $table->string('group_capacity')->nullable()->after('group_number');
            $table->string('starts_at')->nullable()->after('group_capacity');
            $table->string('ends_at')->nullable()->after('starts_at');
        });

        // Restore backfilled data (this is a best-effort approximation)
        DB::table('secret_numbers')->whereNotNull('secret_from')->whereNotNull('secret_to')->update([
            'starts_at' => DB::raw('CAST(secret_from AS CHAR)'),
            'ends_at' => DB::raw('CAST(secret_to AS CHAR)'),
        ]);

        // Drop new columns
        Schema::table('secret_numbers', function (Blueprint $table) {
            $table->dropColumn(['seat_from', 'seat_to', 'secret_from', 'secret_to', 'group_name', 'total_seats']);
        });
    }
};
