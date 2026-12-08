<?php

namespace Database\Factories;

use App\Enums\Semester;
use App\Models\SecretNumber;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SecretNumber>
 */
class SecretNumberFactory extends Factory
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
        $capacity = $this->faker->numberBetween(50, 100);

        return [
            'academic_year' => $this->faker->randomElement(['2025/2026', '2026/2025']),
            'semester' => $this->faker->randomElement([Semester::First->value, Semester::Second->value, Semester::YearLong->value]),
            'seat_from' => null,
            'seat_to' => null,
            'secret_from' => $starts_at,
            'secret_to' => $starts_at + $capacity,
        ];
    }
}
