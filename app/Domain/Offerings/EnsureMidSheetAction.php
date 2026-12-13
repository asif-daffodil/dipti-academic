<?php

namespace App\Domain\Offerings;

use App\Enums\MarksWorkflowStatus;
use App\Enums\OfferingAssessmentType;
use App\Models\AssessmentScheme;
use App\Models\Offering;

final class EnsureMidSheetAction
{
    /**
     * Return the Mid sheet of a class, creating it on first use and keeping its class details in step.
     * Classes without a Mid exam (for example a Project) return null.
     */
    public function execute(Offering $class): ?Offering
    {
        if (! $class->hasMidExam()) {
            return null;
        }

        $details = $class->only([
            'batch_id', 'subject_id', 'semester_id', 'teacher_id', 'track_id', 'shift',
            'schedule', 'room', 'start_date', 'end_date', 'course_duration', 'class_duration', 'status',
        ]);

        $midSheet = Offering::query()->where('main_offering_id', $class->id)->first();

        if ($midSheet instanceof Offering) {
            $midSheet->update($details);
        } else {
            $midSheet = Offering::query()->create([
                ...$details,
                'main_offering_id' => $class->id,
                'assessment_type' => OfferingAssessmentType::MidTerm,
                'assessment_scheme_id' => AssessmentScheme::query()->where('code', '2026-mid-term')->value('id')
                    ?? $class->assessment_scheme_id,
                'marks_workflow_status' => MarksWorkflowStatus::Draft,
            ]);
        }

        $class->setRelation('midSheet', $midSheet);

        return $midSheet;
    }
}
