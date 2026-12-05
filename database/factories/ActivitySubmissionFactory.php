<?php

namespace Database\Factories;

use App\Enums\ActivitySubmissionStatus;
use App\Models\ActivitySubmission;
use App\Models\ClassActivity;
use App\Models\Enrollment;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ActivitySubmission>
 */
class ActivitySubmissionFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'class_activity_id' => ClassActivity::factory(),
            'enrollment_id' => Enrollment::factory(),
            'status' => ActivitySubmissionStatus::Submitted,
            'is_late' => false,
            'is_ans' => false,
            'submitted_at' => now(),
            'marks_obtained' => null,
            'feedback' => null,
            'graded_at' => null,
        ];
    }
}
