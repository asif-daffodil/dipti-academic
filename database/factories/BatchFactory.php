<?php

namespace Database\Factories;

use App\Enums\BatchStatus;
use App\Models\Batch;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Batch>
 */
class BatchFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $number = fake()->unique()->numberBetween(70, 999);

        return [
            'batch_number' => $number,
            'label' => 'Batch '.$number,
            'intake_year' => 2026,
            'intake_month' => fake()->numberBetween(1, 12),
            'started_on' => now()->subMonths(2)->toDateString(),
            'status' => BatchStatus::Ongoing,
        ];
    }
}
