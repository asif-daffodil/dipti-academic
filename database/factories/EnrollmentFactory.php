<?php

namespace Database\Factories;

use App\Enums\AccountsStatus;
use App\Enums\EnrollmentStatus;
use App\Enums\StudyMode;
use App\Models\Batch;
use App\Models\Enrollment;
use App\Models\Program;
use App\Models\Student;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Enrollment>
 */
class EnrollmentFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'student_id' => Student::factory(),
            'batch_id' => Batch::factory(),
            'program_id' => Program::factory(),
            'track_id' => null,
            'status' => EnrollmentStatus::Active,
            'study_mode' => StudyMode::Physical,
            'accounts_status' => AccountsStatus::Clear,
            'enrolled_at' => now()->toDateString(),
        ];
    }
}
