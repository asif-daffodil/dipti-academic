<?php

namespace Database\Factories;

use App\Models\AssessmentMark;
use App\Models\Enrollment;
use App\Models\Offering;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AssessmentMark>
 */
class AssessmentMarkFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'offering_id' => Offering::factory(),
            'enrollment_id' => Enrollment::factory(),
            'component_scores' => [
                'attendance' => 6,
                'mid' => 15,
                'viva' => 4,
                'assignment' => 6,
                'presentation' => 8,
                'quiz' => 8,
                'final_exam' => 20,
                'practical' => 12,
            ],
            'status_code' => null,
            'attendance_auto_score' => null,
            'attendance_override_reason' => null,
            'computed_result' => null,
            'total_score' => 79,
            'grade' => 'B+',
            'passed' => true,
            'updated_by' => User::factory()->teacher(),
        ];
    }
}
