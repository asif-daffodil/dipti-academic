<?php

namespace Database\Factories;

use App\Enums\MarksWorkflowStatus;
use App\Enums\OfferingAssessmentType;
use App\Enums\OfferingShift;
use App\Enums\OfferingStatus;
use App\Models\AssessmentScheme;
use App\Models\Batch;
use App\Models\Offering;
use App\Models\Semester;
use App\Models\Subject;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Offering>
 */
class OfferingFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'batch_id' => Batch::factory(),
            'subject_id' => Subject::factory(),
            'semester_id' => Semester::factory(),
            'teacher_id' => User::factory()->teacher(),
            'track_id' => null,
            'assessment_scheme_id' => AssessmentScheme::factory(),
            'scheme_variant' => null,
            'assessment_type' => OfferingAssessmentType::Final,
            'shift' => OfferingShift::Afternoon,
            'schedule' => 'Sun / Tue 2:30 PM - 5:00 PM',
            'room' => 'Lab-301',
            'start_date' => now()->subMonths(2)->toDateString(),
            'end_date' => now()->addMonths(1)->toDateString(),
            'course_duration' => '6 Months',
            'class_duration' => '2.5 Hours',
            'status' => OfferingStatus::Active,
            'marks_workflow_status' => MarksWorkflowStatus::Draft,
        ];
    }
}
