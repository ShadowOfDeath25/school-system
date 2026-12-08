<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A student may hold one seat per (year, semester) and one secret per
     * (year, semester). The "no mixing year-long with per-semester" rule is
     * enforced in the application layer, not by these indexes.
     *
     * In MySQL, a foreign key needs an index on the referencing column(s).
     * The old student_year_unique covered (student_id, academic_year), so
     * dropping it requires adding a student_id index first.
     */
    public function up(): void
    {
        Schema::table('student_seat_assignments', function (Blueprint $table) {
            // Add a separate index on student_id before dropping the unique
            $table->index('student_id', 'student_id_index');

            // Drop the old unique that covers (student_id, academic_year)
            $table->dropUnique('student_year_unique');

            // Add new unique that covers (student_id, academic_year, semester)
            $table->unique(['student_id', 'academic_year', 'semester'], 'student_year_semester_seat_unique');
        });

        Schema::table('student_secret_assignments', function (Blueprint $table) {
            // Drop the old unique that covers (assigned_number, academic_year)
            $table->dropUnique('secret_number_academic_year_unique');

            // Add new unique that covers (assigned_number, academic_year, semester)
            $table->unique(['assigned_number', 'academic_year', 'semester'], 'secret_number_year_semester_unique');
        });
    }

    public function down(): void
    {
        Schema::table('student_secret_assignments', function (Blueprint $table) {
            $table->dropUnique('secret_number_year_semester_unique');
            $table->unique(['assigned_number', 'academic_year'], 'secret_number_academic_year_unique');
        });

        Schema::table('student_seat_assignments', function (Blueprint $table) {
            $table->dropUnique('student_year_semester_seat_unique');
            $table->index('student_id', 'student_id_index');
            $table->unique(['student_id', 'academic_year'], 'student_year_unique');
        });
    }
};
