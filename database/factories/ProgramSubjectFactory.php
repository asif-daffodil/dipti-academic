<?php

namespace Database\Factories;

use App\Models\Program;
use App\Models\ProgramSubject;
use App\Models\Semester;
use App\Models\Subject;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ProgramSubject>
 */
class ProgramSubjectFactory extends Factory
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
            'subject_id' => Subject::factory(),
            'semester_id' => Semester::factory(),
        ];
    }
}
