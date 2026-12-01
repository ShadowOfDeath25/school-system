<?php

namespace Database\Factories;

use App\Models\AcademicYear;
use App\Models\GradeSubject;
use App\Models\Marks;
use App\Models\Student;
use App\Services\GradingComponentService;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Marks>
 */
class MarksFactory extends Factory
{
    protected $model = Marks::class;

    public function definition(): array
    {
        $gradeSubject = GradeSubject::inRandomOrder()->first() ?? GradeSubject::factory()->create();
        $components = $gradeSubject->components ?? [];
        $component = $this->faker->randomElement($components);
        $semester = GradingComponentService::inferComponentSemester((string) $gradeSubject->semester, $component);

        return [
            'student_id' => Student::inRandomOrder()->first()?->id ?? Student::factory(),
            'grade_subject_id' => $gradeSubject->id,
            'exam_id' => null,
            'marks' => $this->faker->optional(0.8)->randomFloat(1, 0, (float) ($component['marks'] ?? 100)),
            'component_id' => $component['id'] ?? 'final',
            'semester' => $semester,
            'academic_year' => AcademicYear::activeCached()?->name ?? $this->faker->randomElement(['2025/2026', '2026/2027']),
            'round' => 'first',
        ];
    }
}
