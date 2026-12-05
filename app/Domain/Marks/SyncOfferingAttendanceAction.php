<?php

namespace App\Domain\Marks;

use App\Domain\Attendance\Contracts\AttendanceMarksProvider;
use App\Domain\Grading\SubjectResultCalculator;
use App\Enums\MarksWorkflowStatus;
use App\Models\AssessmentMark;
use App\Models\AssessmentScheme;
use App\Models\Offering;
use App\Models\User;
use App\Support\AuditContext;
use Illuminate\Validation\ValidationException;

final class SyncOfferingAttendanceAction
{
    public function __construct(
        private readonly AttendanceMarksProvider $attendanceProvider,
        private readonly SubjectResultCalculator $calculator,
    ) {}

    /**
     * Pull attendance marks from AttendanceMarksProvider into offering rows when configured.
     *
     * @return array{synced_count: int, has_attendance_component: bool}
     */
    public function execute(Offering $offering, User $actor, bool $overwriteManual = false): array
    {
        if ($offering->marks_workflow_status !== MarksWorkflowStatus::Draft) {
            throw ValidationException::withMessages([
                'workflow' => 'Attendance sync is only permitted while marks are in Draft state.',
            ]);
        }

        $scheme = $offering->resolveEffectiveScheme();
        if (! $scheme instanceof AssessmentScheme) {
            throw ValidationException::withMessages([
                'assessment_scheme_id' => 'Offering does not have a valid assessment scheme.',
            ]);
        }

        /** @var array<string, array<string, mixed>> $components */
        $components = $scheme->definition['components'] ?? [];
        $attKey = null;
        $attMax = 0.0;
        foreach ($components as $key => $component) {
            if (str_contains(strtolower((string) ($component['label'] ?? '')), 'attendance')) {
                $attKey = (string) $key;
                $attMax = (float) ($component['max'] ?? 0);
                break;
            }
        }

        if ($attKey === null) {
            return ['synced_count' => 0, 'has_attendance_component' => false];
        }

        $scores = $this->attendanceProvider->scoresForOffering($offering);
        $syncedCount = 0;

        AuditContext::run('Auto-filled attendance marks from attendance provider', function () use (
            $offering,
            $actor,
            $scheme,
            $attKey,
            $attMax,
            $scores,
            $overwriteManual,
            &$syncedCount,
        ): void {
            foreach ($scores as $enrollmentId => $rawScore) {
                $boundedScore = max(0.0, min($attMax, round((float) $rawScore, 2)));
                $mark = AssessmentMark::query()->firstOrNew([
                    'offering_id' => $offering->id,
                    'enrollment_id' => (int) $enrollmentId,
                ]);

                $componentScores = $mark->component_scores ?? [];
                $hasManualOverride = $mark->attendance_override_reason !== null && $mark->attendance_override_reason !== '';

                if (! $hasManualOverride || $overwriteManual) {
                    $componentScores[$attKey] = $boundedScore;
                    if ($overwriteManual) {
                        $mark->attendance_override_reason = null;
                    }
                }

                $calcInput = $componentScores;
                if ($mark->status_code !== null) {
                    $calcInput['status'] = $mark->status_code;
                }
                $result = $this->calculator->calculate($scheme, $calcInput);

                $mark->fill([
                    'component_scores' => $componentScores,
                    'attendance_auto_score' => $boundedScore,
                    'computed_result' => $result->toArray(),
                    'total_score' => $result->total,
                    'grade' => $result->grade,
                    'passed' => $result->passed,
                    'updated_by' => $actor->id,
                ])->save();

                $syncedCount++;
            }
        });

        return [
            'synced_count' => $syncedCount,
            'has_attendance_component' => true,
        ];
    }
}
