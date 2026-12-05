<?php

namespace Database\Factories;

use App\Enums\ProgramCredentialType;
use App\Models\Program;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Program>
 */
class ProgramFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => strtoupper(fake()->unique()->lexify('PRG???')),
            'name' => ucfirst(fake()->unique()->word()).' '.ucfirst(fake()->word()).' Program',
            'credential_type' => fake()->randomElement(ProgramCredentialType::cases()),
            'duration_months' => fake()->randomElement([6, 12, 18]),
            'has_tracks' => false,
            'is_active' => true,
        ];
    }
}
