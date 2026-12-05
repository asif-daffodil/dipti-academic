<?php

namespace Database\Factories;

use App\Models\Program;
use App\Models\Track;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Track>
 */
class TrackFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'program_id' => Program::factory(),
            'code' => strtoupper(fake()->unique()->lexify('TRK???')),
            'name' => ucfirst(fake()->word()).' '.ucfirst(fake()->word()).' Track',
            'is_active' => true,
        ];
    }
}
