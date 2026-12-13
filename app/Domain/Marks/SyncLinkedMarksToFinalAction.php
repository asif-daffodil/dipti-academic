<?php

namespace App\Domain\Marks;

use App\Domain\Activities\ClassWorkSheetBuilder;
use App\Domain\Grading\SubjectResultCalculator;
use App\Enums\ClassWorkKind;
use App\Enums\MarksWorkflowStatus;
use App\Models\AssessmentMark;
use App\Models\AssessmentScheme;
use App\Models\Enrollment;
use App\Models\Offering;
use App\Models\User;
use App\Support\AuditContext;

/**
 * Some Final sheet columns are marked elsewhere during the semester: Mid on its own sheet, class
 * tests and assignments on theirs. This keeps those columns the same as their source.
 */
final class SyncLinkedMarksToFinalAction
{
    private const string MID_COMPONENT = 'mid';

    public function __construct(
        private readonly SubjectResultCalculator $calculator,
        private readonly ClassWorkSheetBuilder $classWork,
    ) {}

    /**
     * Copy every linked mark (or absence code) into the Final sheet of the class.
     *
     * @param  Offering  $sheet  The class itself or its Mid sheet.
     * @param  list<string>  $emptiedComponents  Columns whose source was deleted, so their marks go too.
     */
    public function execute(Offering $sheet, User $actor, array $emptiedComponents = []): void
    {
        $class = $sheet->mainOffering ?? $sheet;
        $scheme = $class->resolveEffectiveScheme();
        if ($class->marks_workflow_status !== MarksWorkflowStatus::Draft || ! $scheme instanceof AssessmentScheme) {
            return;
        }

        $marks = AssessmentMark::query()->where('offering_id', $class->id)->get()->keyBy('enrollment_id');
        $changes = [];
        foreach ($this->linkedScoresFor($class) as $component => $scores) {
            foreach ($scores + array_fill_keys($marks->keys()->all(), null) as $enrollmentId => $score) {
                $changes[$enrollmentId][$component] = $score;
            }
        }
        foreach ($emptiedComponents as $component) {
            foreach ($marks->keys() as $enrollmentId) {
                $changes[$enrollmentId][$component] = null;
            }
        }

        AuditContext::run('Marks copied to the Final sheet', function () use ($class, $scheme, $marks, $changes, $actor): void {
            foreach ($changes as $enrollmentId => $linked) {
                $mark = $marks->get($enrollmentId);
                $current = $mark->component_scores ?? [];
                $scores = [...$current, ...$linked];
                if ($mark !== null ? $scores == $current : array_filter($linked, static fn (mixed $score): bool => $score !== null) === []) {
                    continue;
                }

                $mark ??= new AssessmentMark(['offering_id' => $class->id, 'enrollment_id' => $enrollmentId]);
                $statusCode = $mark->exists
                    ? $mark->status_code
                    : Enrollment::query()->find($enrollmentId)?->status->marksCode();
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
     * Final sheet columns that are in use elsewhere, each with its marks keyed by enrollment. A
     * column that is not listed is typed by hand on the Final sheet.
     *
     * @return array<string, array<int, int|float|string|null>>
     */
    public function linkedScoresFor(Offering $class): array
    {
        if ($class->main_offering_id !== null) {
            return [];
        }

        $linked = [self::MID_COMPONENT => $this->midScoresFor($class)];
        foreach (ClassWorkKind::cases() as $kind) {
            $linked[$kind->componentKey()] = $this->classWork->finalScores($class, $kind);
        }

        return array_filter($linked, static fn (?array $scores): bool => $scores !== null);
    }

    /**
     * @return array<int, int|float|string|null>|null
     */
    private function midScoresFor(Offering $class): ?array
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
