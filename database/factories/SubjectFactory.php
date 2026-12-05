<?php

namespace Database\Factories;

use App\Models\Subject;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Subject>
 */
class SubjectFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = ucfirst(fake()->unique()->word()).' '.ucfirst(fake()->word());

        return [
            'code' => strtoupper(fake()->unique()->lexify('SUB???')),
            'name' => $name,
            'short_name' => strtoupper(substr(preg_replace('/[^A-Za-z]/', '', $name) ?: 'SUB', 0, 8)),
            'is_project' => false,
            'default_credit_hours' => 3.0,
            'is_active' => true,
        ];
    }
}
