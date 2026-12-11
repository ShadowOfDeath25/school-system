<?php

namespace App\Services\Promotion;

use App\Models\AcademicYear;
use App\Models\GradeSubject;
use App\Models\Student;
use App\Models\StudentSecretAssignment;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class PromotionEligibilityService
{
    protected array $levelMap = [
        1 => 'رياض أطفال', 2 => 'رياض أطفال',
        3 => 'ابتدائي', 4 => 'ابتدائي', 5 => 'ابتدائي', 6 => 'ابتدائي', 7 => 'ابتدائي', 8 => 'ابتدائي',
        9 => 'اعدادي', 10 => 'اعدادي', 11 => 'اعدادي',
    ];

    public function levelForGrade(int $grade): string
    {
        return $this->levelMap[$grade] ?? 'ابتدائي';
    }

    public function evaluateStudent(Student $student, AcademicYear $fromYear, string $round = 'first'): array
    {
        $subjects = $this->getStudentMarksBySubject($student, $fromYear, $round);
        $gradeSubjects = GradeSubject::with('subject')
            ->whereHas('grade', fn ($q) => $q->where('grade', $student->grade))
            ->where('language', $student->language)
            ->get();

        $details = [];

        foreach ($gradeSubjects as $gs) {
            $subjectRow = $subjects->firstWhere('grade_subject_id', $gs->id);
            $totalMarks = (float) ($subjectRow?->total ?? 0);
            $minMarks = (float) $gs->min_marks;
            $achievableMax = $gs->total_marks;
            $effectiveMin = $achievableMax > 0 ? min($minMarks, $achievableMax) : $minMarks;
            $componentMarks = $subjectRow?->component_marks ?? [];
            $finalExamScore = $gs->getFinalExamScore($componentMarks);
            $passedFinal = $gs->passedFinalGate($finalExamScore);
            $passed = $totalMarks >= $effectiveMin && $passedFinal;
            $hasComponents = ! empty($gs->components);

            $details[] = [
                'grade_subject_id' => $gs->id,
                'subject_name' => $gs->subject?->name,
                'total_marks' => $totalMarks,
                'min_marks' => $minMarks,
                'passed' => $hasComponents ? $passed : true,
                'has_components' => $hasComponents,
                'final_exam_score' => $finalExamScore,
                'final_min_marks' => $gs->final_min_marks,
            ];
        }

        $category = $this->determineCategory($student->grade, $details);

        return [
            'student' => $student,
            'subjects' => collect($details),
            'category' => $category,
            'details' => $details,
        ];
    }

    public function getStudentMarksBySubject(Student $student, AcademicYear $year, string $round = 'first'): Collection
    {
        $rawMarks = DB::table('marks')
            ->join('grade_subject', 'marks.grade_subject_id', '=', 'grade_subject.id')
            ->where('marks.student_id', $student->id)
            ->where('marks.academic_year', $year->name)
            ->where('marks.round', $round)
            ->select(
                'grade_subject.id as grade_subject_id',
                'marks.component_id',
                DB::raw('COALESCE(SUM(marks.marks), 0) as total'),
                'grade_subject.min_marks'
            )
            ->groupBy('grade_subject.id', 'marks.component_id', 'grade_subject.min_marks')
            ->get();

        $gradeSubjectModels = GradeSubject::whereIn('id', $rawMarks->pluck('grade_subject_id')->unique())->get()->keyBy('id');

        return $rawMarks->groupBy('grade_subject_id')
            ->map(function ($group, $gsId) use ($gradeSubjectModels) {
                $gs = $gradeSubjectModels->get($gsId);
                $componentMarks = $group->keyBy('component_id')->map(fn ($r) => (float) $r->total);
                $total = $gs ? ($gs->calculateStudentSubjectTotal($componentMarks) ?? 0) : (float) $componentMarks->sum();

                return (object) [
                    'grade_subject_id' => (int) $gsId,
                    'total' => $total,
                    'min_marks' => $group->first()->min_marks,
                    'component_marks' => $componentMarks->all(),
                ];
            })->values();
    }

    public function isSubjectPassed(Student $student, GradeSubject $gradeSubject, AcademicYear $year, string $round = 'first'): bool
    {
        $marks = $this->getStudentMarksBySubject($student, $year, $round);
        $row = $marks->firstWhere('grade_subject_id', $gradeSubject->id);
        $total = (float) ($row?->total ?? 0);
        $minMarks = (float) $gradeSubject->min_marks;
        $achievableMax = $gradeSubject->total_marks;
        $effectiveMin = $achievableMax > 0 ? min($minMarks, $achievableMax) : $minMarks;

        if ($total < $effectiveMin) {
            return false;
        }

        $finalExamScore = $gradeSubject->getFinalExamScore($row?->component_marks ?? []);

        return $gradeSubject->passedFinalGate($finalExamScore);
    }

    public function determineCategory(int $grade, array $subjectResults): string
    {
        $failedCount = collect($subjectResults)->where('passed', false)->count();

        if ($grade === 11 && $failedCount === 0) {
            return 'graduated';
        }

        if ($failedCount === 0) {
            return 'passed';
        }

        return 'دور_ثاني_eligible';
    }

    public function getStudentsWithMissingMarks(int $grade, string $language, string $fromYear): Collection
    {
        $year = AcademicYear::where('name', $fromYear)->firstOrFail();
        $now = $year->name;

        $gradeSubjects = GradeSubject::whereHas('grade', fn ($q) => $q->where('grade', $grade))
            ->where('language', $language)
            ->get();

        $expectedKeys = $gradeSubjects->flatMap(function (GradeSubject $gs) {
            return collect($gs->components ?? [])
                ->pluck('id')
                ->filter()
                ->map(fn ($componentId) => $gs->id.'|'.$componentId);
        })->unique()->values();

        if ($expectedKeys->isEmpty()) {
            return collect();
        }

        $students = Student::query()
            ->with('parents')
            ->where('grade', $grade)
            ->where('language', $language)
            ->where(fn ($q) => $q->whereNull('withdrawn')->orWhere('withdrawn', false))
            ->where(fn ($q) => $q->where('status', '!=', 'متخرج')->orWhereNull('status'))
            ->get();

        $secretNumbers = StudentSecretAssignment::where('academic_year', $now)
            ->whereIn('student_id', $students->pluck('id'))
            ->get()
            ->groupBy('student_id')
            ->map(fn ($group) => $group->pluck('assigned_number')->unique()->implode('، '));

        $existingMarks = DB::table('marks')
            ->whereIn('student_id', $students->pluck('id'))
            ->where('academic_year', $now)
            ->where('round', 'first')
            ->whereIn('grade_subject_id', $gradeSubjects->pluck('id'))
            ->whereNotNull('marks')
            ->select('student_id', 'grade_subject_id', 'component_id')
            ->distinct()
            ->get()
            ->groupBy('student_id');

        return $students->filter(function (Student $s) use ($expectedKeys, $existingMarks) {
            $markedKeys = $existingMarks->get($s->id)
                ?->map(fn ($row) => $row->grade_subject_id.'|'.$row->component_id)
                ?? collect();

            return $expectedKeys->diff($markedKeys)->isNotEmpty();
        })->map(function (Student $s) use ($secretNumbers) {
            return [
                'id' => $s->id,
                'name' => $s->full_name,
                'assigned_number' => $secretNumbers->get($s->id, '—'),
            ];
        })->values();
    }

    public function preview(string $fromYear, int $grade, ?string $language): Collection
    {
        $year = AcademicYear::where('name', $fromYear)->firstOrFail();

        $query = Student::query()
            ->where('grade', $grade)
            ->where(fn ($q) => $q->whereNull('withdrawn')->orWhere('withdrawn', false))
            ->where(function ($q) {
                $q->where('status', '!=', 'متخرج')
                    ->orWhereNull('status');
            });

        if ($language) {
            $query->where('language', $language);
        }

        $students = $query->get();

        return $students->map(fn (Student $s) => $this->evaluateStudent($s, $year));
    }
}
