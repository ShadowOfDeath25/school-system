<?php

use App\Services\GradingComponentService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('marks', function (Blueprint $table) {
            $table->foreignId('grade_subject_id')
                ->nullable()
                ->after('student_id')
                ->constrained('grade_subject')
                ->cascadeOnDelete();
            $table->string('semester', 32)
                ->nullable()
                ->after('component_id');
        });

        // Backfill grade_subject_id and semester from existing exams + grade_subject without losing any marks.
        $examMeta = DB::table('exams')
            ->join('grade_subject', 'exams.grade_subject_id', '=', 'grade_subject.id')
            ->select(
                'exams.id',
                'exams.grade_subject_id',
                'exams.semester as exam_semester',
                'grade_subject.semester as gs_semester',
                'grade_subject.components as gs_components'
            )
            ->get()
            ->keyBy('id');

        DB::table('marks')
            ->orderBy('id')
            ->chunkById(500, function ($rows) use ($examMeta) {
                foreach ($rows as $row) {
                    $meta = $examMeta->get($row->exam_id);
                    if (! $meta) {
                        continue;
                    }

                    $rawSemester = $meta->exam_semester ?: $meta->gs_semester;
                    $semester = GradingComponentService::normalizeSemester($rawSemester);

                    if ($semester === 'طوال العام' || $semester === '') {
                        $components = json_decode((string) $meta->gs_components, true) ?? [];
                        $component = collect($components)->firstWhere('id', $row->component_id) ?? ['id' => $row->component_id];
                        $semester = GradingComponentService::inferComponentSemester((string) $meta->gs_semester, $component);
                    }

                    DB::table('marks')
                        ->where('id', $row->id)
                        ->update([
                            'grade_subject_id' => $meta->grade_subject_id,
                            'semester' => $semester,
                        ]);
                }
            });

        // Deduplicate only if multiple legacy exams produced overlapping
        // (student_id, grade_subject_id, component_id, semester, academic_year, round) rows.
        $duplicates = DB::table('marks')
            ->select(
                'student_id',
                'grade_subject_id',
                'component_id',
                'semester',
                'academic_year',
                'round',
                DB::raw('COUNT(*) as cnt')
            )
            ->whereNotNull('grade_subject_id')
            ->groupBy('student_id', 'grade_subject_id', 'component_id', 'semester', 'academic_year', 'round')
            ->having('cnt', '>', 1)
            ->get();

        foreach ($duplicates as $dup) {
            $idsToDelete = DB::table('marks')
                ->where('student_id', $dup->student_id)
                ->where('grade_subject_id', $dup->grade_subject_id)
                ->where('component_id', $dup->component_id)
                ->where('semester', $dup->semester)
                ->where('academic_year', $dup->academic_year)
                ->where('round', $dup->round)
                ->orderByRaw('CASE WHEN marks IS NOT NULL THEN 0 ELSE 1 END')
                ->orderByDesc('updated_at')
                ->orderByDesc('id')
                ->pluck('id')
                ->slice(1)
                ->all();

            if ($idsToDelete !== []) {
                DB::table('marks')->whereIn('id', $idsToDelete)->delete();
            }
        }

        // Keep composite unique key within MySQL's 3072-byte utf8mb4 index limit.
        $maxCompLen = (int) DB::table('marks')->selectRaw('COALESCE(MAX(CHAR_LENGTH(component_id)), 0) as len')->value('len');
        $compColLen = max(191, $maxCompLen);
        $maxYearLen = (int) DB::table('marks')->selectRaw('COALESCE(MAX(CHAR_LENGTH(academic_year)), 0) as len')->value('len');
        $yearColLen = max(32, $maxYearLen);
        $maxRoundLen = (int) DB::table('marks')->selectRaw('COALESCE(MAX(CHAR_LENGTH(round)), 0) as len')->value('len');
        $roundColLen = max(20, $maxRoundLen);

        Schema::table('marks', function (Blueprint $table) use ($compColLen, $yearColLen, $roundColLen) {
            // Ensure standalone indexes exist for existing foreign keys before dropping old unique index.
            $table->index('student_id', 'marks_student_id_index');
            $table->index('exam_id', 'marks_exam_id_index');

            $table->dropForeign(['exam_id']);
            $table->dropUnique('marks_student_exam_component_round_unique');

            $table->unsignedBigInteger('exam_id')->nullable()->change();
            $table->foreign('exam_id')->references('id')->on('exams')->nullOnDelete();

            $table->string('component_id', $compColLen)->change();
            $table->string('academic_year', $yearColLen)->change();
            $table->string('round', $roundColLen)->default('first')->change();

            $table->index(['grade_subject_id', 'academic_year', 'round'], 'marks_gs_year_round_index');
            $table->unique(
                ['student_id', 'grade_subject_id', 'component_id', 'semester', 'academic_year', 'round'],
                'marks_student_gs_comp_sem_year_round_unique'
            );
        });
    }

    public function down(): void
    {
        // Note: rows created with exam_id = null cannot be restored to NOT NULL exam_id automatically.
        Schema::table('marks', function (Blueprint $table) {
            $table->dropForeign(['grade_subject_id']);
            $table->dropUnique('marks_student_gs_comp_sem_year_round_unique');
            $table->dropIndex('marks_gs_year_round_index');
            $table->dropForeign(['exam_id']);
            $table->dropIndex('marks_exam_id_index');
        });

        DB::table('marks')->whereNull('exam_id')->delete();

        Schema::table('marks', function (Blueprint $table) {
            $table->unsignedBigInteger('exam_id')->nullable(false)->change();
            $table->foreign('exam_id')->references('id')->on('exams')->cascadeOnDelete();
            $table->unique(['student_id', 'exam_id', 'component_id', 'round'], 'marks_student_exam_component_round_unique');

            $table->dropIndex('marks_student_id_index');

            $table->dropColumn(['grade_subject_id', 'semester']);
        });
    }
};
