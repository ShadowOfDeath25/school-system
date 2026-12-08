<?php

namespace Database\Factories;

use App\Enums\Semester;
use App\Models\SeatNumber;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SeatNumber>
 */
class SeatNumberFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $level = $this->faker->randomElement(['اعدادي', 'ابتدائي', 'رياض أطفال']);
        $grades = [
            'رياض أطفال' => $this->faker->numberBetween(1, 2),
            'ابتدائي' => $this->faker->numberBetween(1, 6),
            'اعدادي' => $this->faker->numberBetween(1, 3),
        ];
        $starts_at = $this->faker->numberBetween(100000, 999900);

        return [
            'level' => $level,
            'grade' => $grades[$level],
            'academic_year' => $this->faker->randomElement(['2025/2026', '2026/2025']),
            'language' => $this->faker->randomElement(['لغات', 'عربي']),
            'starts_at' => $starts_at,
            'ends_at' => $starts_at + 100,
            'semester' => $this->faker->randomElement([Semester::First->value, Semester::Second->value, Semester::YearLong->value]),
        ];
    }
}
