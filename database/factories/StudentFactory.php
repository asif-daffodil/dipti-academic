<?php

namespace Database\Factories;

use App\Enums\StudentStatus;
use App\Models\Student;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Student>
 */
class StudentFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'student_code' => sprintf('DSE-260088-%02d', fake()->unique()->numberBetween(10, 9999)),
            'name' => fake()->name(),
            'phone' => '017'.fake()->numerify('########'),
            'secondary_phone' => null,
            'email' => fake()->unique()->safeEmail(),
            'status' => StudentStatus::Active,
            'notes' => null,
        ];
    }
}
