<?php

namespace Database\Factories;

use App\Models\Semester;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Semester>
 */
class SemesterFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $order = fake()->unique()->numberBetween(1, 99);

        return [
            'code' => 'SEM-'.$order,
            'name' => 'Semester '.$order,
            'sequence_order' => $order,
            'is_active' => true,
        ];
    }
}
