<?php

namespace Database\Factories;

use App\Enums\ActivityType;
use App\Models\ClassActivity;
use App\Models\Offering;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ClassActivity>
 */
class ClassActivityFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'offering_id' => Offering::factory(),
            'type' => ActivityType::Assignment,
            'title' => fake()->sentence(3),
            'description' => fake()->sentence(8),
            'due_at' => now()->addDays(5)->endOfDay(),
            'max_marks' => (float) config('academic.activities.default_max_marks', 10.0),
            'is_published' => true,
        ];
    }
}
