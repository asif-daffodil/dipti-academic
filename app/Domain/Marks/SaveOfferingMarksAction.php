<?php

namespace App\Domain\Marks;

use App\Domain\Grading\SubjectResultCalculator;
use App\Domain\Offerings\OfferingRosterResolver;
use App\Enums\MarksWorkflowStatus;
use App\Models\AssessmentMark;
use App\Models\AssessmentScheme;
use App\Models\Offering;
use App\Models\User;
use App\Support\AuditContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class SaveOfferingMarksAction
{
    public function __construct(
        private readonly SubjectResultCalculator $calculator,
        private readonly OfferingRosterResolver $rosterResolver,
        private readonly SyncLinkedMarksToFinalAction $syncLinkedMarks,
    ) {}

    /**
     * Save or update marks for students in a Draft offering, computing authoritative server totals.
     *
     * @param  list<array{
     *     enrollment_id: int,
     *     component_scores?: array<string, int|float|string|null>,
     *     status_code?: ?string,
     *     attendance_override_reason?: ?string
     * }>  $entries
     * @return list<AssessmentMark>
     */
    public function execute(Offering $offering, User $actor, array $entries, ?string $auditReason = null): array
    {
        if ($offering->marks_workflow_status !== MarksWorkflowStatus::Draft) {
            throw ValidationException::withMessages([
                'workflow' => "Marks cannot be edited while the class is in [{$offering->marks_workflow_status->label()}] state.",
            ]);
        }

        if ($offering->mainOffering instanceof Offering && $offering->mainOffering->marks_workflow_status !== MarksWorkflowStatus::Draft) {
            throw ValidationException::withMessages([
                'workflow' => 'The Final sheet is already submitted. Send the Final sheet back first, then change Mid marks.',
            ]);
        }

        $scheme = $offering->resolveEffectiveScheme();
        if (! $scheme instanceof AssessmentScheme) {
            throw ValidationException::withMessages([
                'assessment_scheme_id' => 'This offering has no assessment scheme assigned.',
            ]);
        }

        /** @var array<string, array<string, mixed>> $components */
        $components = $scheme->definition['components'] ?? [];
        /** @var array<string, mixed> $specialStatuses */
        $specialStatuses = $scheme->definition['special_statuses'] ?? [];
        $validStatusTokens = array_map('strtoupper', array_keys($specialStatuses));

        $roster = $this->rosterResolver->resolve($offering)->keyBy('id');
        $attendanceComponentKey = $this->findAttendanceComponentKey($components);
        $linkedScores = $this->syncLinkedMarks->linkedScoresFor($offering);

        $existingMarks = AssessmentMark::query()
            ->where('offering_id', $offering->id)
            ->get()
            ->keyBy('enrollment_id');

        $validationErrors = [];
        $preparedRows = [];

        foreach ($entries as $index => $entry) {
            $enrollmentId = (int) $entry['enrollment_id'];
            $enrollment = $roster->get($enrollmentId);
            if ($enrollment === null) {
                $validationErrors["entries.{$index}.enrollment_id"] = "Enrollment [{$enrollmentId}] does not belong to this class roster.";

                continue;
            }

            $existing = $existingMarks->get($enrollmentId);
            $rawScores = $entry['component_scores'] ?? [];
            foreach ($linkedScores as $component => $scores) {
                $rawScores[$component] = $scores[$enrollmentId] ?? null;
            }

            $rowStatus = isset($entry['status_code']) && trim((string) $entry['status_code']) !== ''
                ? strtoupper(trim((string) $entry['status_code']))
                : null;

            $rowStatus ??= $enrollment->status->marksCode();

            if ($rowStatus !== null && ! in_array($rowStatus, $validStatusTokens, true)) {
                $validationErrors["entries.{$index}.status_code"] = "Unsupported status code [{$rowStatus}] for this scheme.";

                continue;
            }

            $normalizedScores = [];
            foreach ($components as $compKey => $compDef) {
                $compMax = (float) ($compDef['max'] ?? 0);
                $rawVal = $rawScores[$compKey] ?? null;

                if ($rawVal === null || $rawVal === '') {
                    $normalizedScores[$compKey] = null;

                    continue;
                }

                if (is_string($rawVal)) {
                    $upperToken = strtoupper(trim($rawVal));
                    if ($upperToken === '') {
                        $normalizedScores[$compKey] = null;

                        continue;
                    }
                    if (in_array($upperToken, $validStatusTokens, true)) {
                        $normalizedScores[$compKey] = $upperToken;

                        continue;
                    }
                    if (! is_numeric($upperToken)) {
                        $validationErrors["entries.{$index}.component_scores.{$compKey}"] = "Value [{$rawVal}] must be a number (0..{$compMax}) or a valid code.";

                        continue;
                    }
                    $numVal = (float) $upperToken;
                } else {
                    $numVal = (float) $rawVal;
                }

                if ($numVal < 0 || $numVal > $compMax) {
                    $label = (string) ($compDef['label'] ?? $compKey);
                    $validationErrors["entries.{$index}.component_scores.{$compKey}"] = "{$label} mark ({$numVal}) must be between 0 and {$compMax}.";

                    continue;
                }

                $normalizedScores[$compKey] = $numVal;
            }

            $overrideReason = isset($entry['attendance_override_reason'])
                ? trim((string) $entry['attendance_override_reason'])
                : ($existing?->attendance_override_reason);

            if (
                $attendanceComponentKey !== null
                && $existing?->attendance_auto_score !== null
            ) {
                $enteredAtt = $normalizedScores[$attendanceComponentKey] ?? null;
                $autoScore = $existing->attendance_auto_score;
                $differsFromAuto = $enteredAtt === null
                    || (is_numeric($enteredAtt) && abs((float) $enteredAtt - $autoScore) > 0.0001)
                    || is_string($enteredAtt);

                if ($differsFromAuto && ($overrideReason === null || $overrideReason === '')) {
                    $validationErrors["entries.{$index}.attendance_override_reason"] = 'An override reason is required when changing auto-filled attendance.';

                    continue;
                }
            }

            $calcInput = $normalizedScores;
            if ($rowStatus !== null) {
                $calcInput['status'] = $rowStatus;
            }

            $subjectResult = $this->calculator->calculate($scheme, $calcInput);

            $preparedRows[] = [
                'enrollment_id' => $enrollmentId,
                'component_scores' => $normalizedScores,
                'status_code' => $rowStatus,
                'attendance_override_reason' => $overrideReason !== '' ? $overrideReason : null,
                'computed_result' => $subjectResult->toArray(),
                'total_score' => $subjectResult->total,
                'grade' => $subjectResult->grade,
                'passed' => $subjectResult->passed,
            ];
        }

        if ($validationErrors !== []) {
            throw ValidationException::withMessages($validationErrors);
        }

        $effectiveReason = $auditReason ?? 'Marks draft updated';

        return AuditContext::run($effectiveReason, function () use ($offering, $actor, $preparedRows): array {
            return DB::transaction(function () use ($offering, $actor, $preparedRows): array {
                $saved = [];
                foreach ($preparedRows as $row) {
                    $mark = AssessmentMark::query()->updateOrCreate(
                        [
                            'offering_id' => $offering->id,
                            'enrollment_id' => $row['enrollment_id'],
                        ],
                        [
                            'component_scores' => $row['component_scores'],
                            'status_code' => $row['status_code'],
                            'attendance_override_reason' => $row['attendance_override_reason'],
                            'computed_result' => $row['computed_result'],
                            'total_score' => $row['total_score'],
                            'grade' => $row['grade'],
                            'passed' => $row['passed'],
                            'updated_by' => $actor->id,
                        ],
                    );
                    $saved[] = $mark;
                }

                $this->syncLinkedMarks->execute($offering, $actor);

                return $saved;
            });
        });
    }

    /**
     * @param  array<string, array<string, mixed>>  $components
     */
    private function findAttendanceComponentKey(array $components): ?string
    {
        foreach ($components as $key => $component) {
            if (str_contains(strtolower((string) ($component['label'] ?? '')), 'attendance')) {
                return (string) $key;
            }
        }

        return null;
    }
}
