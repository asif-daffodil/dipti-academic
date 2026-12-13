<?php

namespace App\Domain\Marks;

use App\Domain\Grading\SubjectResultCalculator;
use App\Enums\MarksWorkflowStatus;
use App\Models\AssessmentMark;
use App\Models\AssessmentScheme;
use App\Models\Offering;
use App\Models\User;
use App\Support\AuditContext;

final class SyncMidMarksToFinalAction
{
    private const string MID_COMPONENT = 'mid';

    public function __construct(
        private readonly SubjectResultCalculator $calculator,
    ) {}

    /**
     * Copy every Mid mark (or absence code) into the Mid Term column of the class's Final sheet.
     */
    public function execute(Offering $midSheet, User $actor): void
    {
        $class = $midSheet->mainOffering;
        if (! $class instanceof Offering || $class->marks_workflow_status !== MarksWorkflowStatus::Draft) {
            return;
        }

        $scheme = $class->resolveEffectiveScheme();
        $midScores = $this->midScoresFor($class);
        if (! $scheme instanceof AssessmentScheme || $midScores === null) {
            return;
        }

        AuditContext::run('Mid marks copied to the Final sheet', function () use ($class, $scheme, $midScores, $actor): void {
            foreach ($midScores as $enrollmentId => $midScore) {
                $mark = AssessmentMark::query()->firstOrNew([
                    'offering_id' => $class->id,
                    'enrollment_id' => $enrollmentId,
                ]);

                $scores = [...($mark->component_scores ?? []), self::MID_COMPONENT => $midScore];
                $statusCode = $mark->exists ? $mark->status_code : $mark->enrollment?->status->marksCode();
                $result = $this->calculator->calculate(
                    $scheme,
                    $statusCode !== null ? [...$scores, 'status' => $statusCode] : $scores,
                );

                $mark->fill([
                    'component_scores' => $scores,
                    'status_code' => $statusCode,
                    'computed_result' => $result->toArray(),
                    'total_score' => $result->total,
                    'grade' => $result->grade,
                    'passed' => $result->passed,
                    'updated_by' => $actor->id,
                ])->save();
            }
        });
    }

    /**
     * Mid marks keyed by enrollment, or null when the class has no Mid sheet in use and the
     * Mid Term column is typed by hand on the Final sheet.
     *
     * @return array<int, int|float|string|null>|null
     */
    public function midScoresFor(Offering $class): ?array
    {
        $midSheet = $class->midSheet;
        if (! $midSheet instanceof Offering || ! isset($class->resolveEffectiveScheme()?->definition['components'][self::MID_COMPONENT])) {
            return null;
        }

        $scores = AssessmentMark::query()
            ->where('offering_id', $midSheet->id)
            ->get()
            ->mapWithKeys(static fn (AssessmentMark $mark): array => [
                $mark->enrollment_id => $mark->component_scores[self::MID_COMPONENT] ?? null,
            ])
            ->all();

        return $scores === [] ? null : $scores;
    }
}
