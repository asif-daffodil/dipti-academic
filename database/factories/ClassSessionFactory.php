<?php

namespace Database\Factories;

use App\Enums\ClassSessionStatus;
use App\Models\ClassSession;
use App\Models\Offering;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ClassSession>
 */
class ClassSessionFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'offering_id' => Offering::factory(),
            'session_date' => now()->toDateString(),
            'session_number' => fake()->unique()->numberBetween(1, 5000),
            'duration_minutes' => 120,
            'topic' => fake()->sentence(3),
            'status' => ClassSessionStatus::Held,
            'session_credit' => 1.0,
            'marked_at' => now(),
        ];
    }
}
