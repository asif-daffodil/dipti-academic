<?php

namespace App\Domain\Activities;

use App\Domain\Offerings\OfferingRosterResolver;
use App\Enums\ActivitySubmissionStatus;
use App\Enums\EnrollmentStatus;
use App\Models\ActivitySubmission;
use App\Models\ClassActivity;
use App\Models\Enrollment;
use App\Models\InstituteSetting;
use App\Models\User;
use App\Support\AuditContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class SaveActivitySubmissionsAction
{
    public function __construct(
        private readonly OfferingRosterResolver $rosterResolver,
        private readonly ActivityLatenessEvaluator $latenessEvaluator,
    ) {}

    /**
     * Save or grade submissions for a single class activity in bulk.
     *
     * @param  list<array{
     *     enrollment_id: int,
     *     status?: ?string,
     *     submitted_at?: ?string,
     *     marks_obtained?: int|float|string|null,
     *     is_ans?: bool,
     *     is_late?: bool,
     *     feedback?: ?string
     * }>  $entries
     */
    public function executeForActivity(ClassActivity $activity, User $actor, array $entries): int
    {
        $activity->loadMissing('offering');
        $roster = $this->rosterResolver->resolve($activity->offering)->keyBy('id');
        $settings = InstituteSetting::current()->resolvedActivitySettings();

        $existingByEnrollment = ActivitySubmission::query()
            ->where('class_activity_id', $activity->id)
            ->get()
            ->keyBy('enrollment_id');

        $validationErrors = [];
        $prepared = [];

        foreach ($entries as $index => $entry) {
            $enrollmentId = (int) $entry['enrollment_id'];
            if (! $roster->has($enrollmentId)) {
                $validationErrors["entries.{$index}.enrollment_id"] = "Enrollment [{$enrollmentId}] does not belong to this offering roster.";

                continue;
            }

            $existing = $existingByEnrollment->get($enrollmentId);
            $rawMarks = $entry['marks_obtained'] ?? null;
            $rawStatus = isset($entry['status']) && trim((string) $entry['status']) !== ''
                ? strtolower(trim((string) $entry['status']))
                : null;
            $explicitAns = (bool) ($entry['is_ans'] ?? false);

            if (is_string($rawMarks) && strtoupper(trim($rawMarks)) === 'ANS') {
                $explicitAns = true;
                $rawMarks = null;
            }

            if ($rawStatus === ActivitySubmissionStatus::Missing->value || $explicitAns) {
                $prepared[$enrollmentId] = [
                    'status' => ActivitySubmissionStatus::Missing,
                    'is_late' => false,
                    'is_ans' => true,
                    'submitted_at' => null,
                    'marks_obtained' => null,
                    'feedback' => isset($entry['feedback']) && trim((string) $entry['feedback']) !== ''
                        ? trim((string) $entry['feedback'])
                        : ($existing?->feedback),
                    'graded_by' => null,
                    'graded_at' => null,
                ];

                continue;
            }

            $marksObtained = null;
            if ($rawMarks !== null && $rawMarks !== '') {
                if (! is_numeric($rawMarks)) {
                    $validationErrors["entries.{$index}.marks_obtained"] = 'Marks must be numeric or ANS.';

                    continue;
                }
                $numMarks = (float) $rawMarks;
                if ($numMarks < 0.0 || $numMarks > $activity->max_marks) {
                    $validationErrors["entries.{$index}.marks_obtained"] = "Marks ({$numMarks}) must be between 0 and {$activity->max_marks}.";

                    continue;
                }
                $marksObtained = $numMarks;
            }

            $submittedAt = null;
            if (isset($entry['submitted_at']) && trim((string) $entry['submitted_at']) !== '') {
                $submittedAt = CarbonImmutable::parse((string) $entry['submitted_at']);
            } elseif ($existing instanceof ActivitySubmission && $existing->submitted_at !== null) {
                $submittedAt = CarbonImmutable::instance($existing->submitted_at);
            } elseif (
                $rawStatus === ActivitySubmissionStatus::Submitted->value
                || $rawStatus === ActivitySubmissionStatus::Late->value
                || $marksObtained !== null
            ) {
                $submittedAt = CarbonImmutable::now();
            }

            $explicitLate = (bool) ($entry['is_late'] ?? false) || $rawStatus === ActivitySubmissionStatus::Late->value;
            $computedLate = $this->latenessEvaluator->isLate($activity, $submittedAt, $settings);
            $isLate = $explicitLate || $computedLate;

            $feedback = array_key_exists('feedback', $entry)
                ? (trim((string) ($entry['feedback'] ?? '')) !== '' ? trim((string) $entry['feedback']) : null)
                : $existing?->feedback;

            if ($marksObtained !== null) {
                $effectiveMarks = $this->latenessEvaluator->applyPenalty($marksObtained, $activity->max_marks, $isLate, $settings);
                $prepared[$enrollmentId] = [
                    'status' => ActivitySubmissionStatus::Graded,
                    'is_late' => $isLate,
                    'is_ans' => false,
                    'submitted_at' => $submittedAt,
                    'marks_obtained' => $effectiveMarks,
                    'feedback' => $feedback,
                    'graded_by' => $actor->id,
                    'graded_at' => CarbonImmutable::now(),
                ];
            } else {
                $status = $isLate ? ActivitySubmissionStatus::Late : ActivitySubmissionStatus::Submitted;
                $prepared[$enrollmentId] = [
                    'status' => $status,
                    'is_late' => $isLate,
                    'is_ans' => false,
                    'submitted_at' => $submittedAt,
                    'marks_obtained' => null,
                    'feedback' => $feedback,
                    'graded_by' => null,
                    'graded_at' => null,
                ];
            }
        }

        if ($validationErrors !== []) {
            throw ValidationException::withMessages($validationErrors);
        }

        $savedCount = 0;

        AuditContext::run(
            "Saved submissions/grades for activity [{$activity->title}] (#{$activity->id})",
            function () use ($activity, $prepared, &$savedCount): void {
                DB::transaction(function () use ($activity, $prepared, &$savedCount): void {
                    foreach ($prepared as $enrollmentId => $payload) {
                        $submission = ActivitySubmission::query()->firstOrNew([
                            'class_activity_id' => $activity->id,
                            'enrollment_id' => $enrollmentId,
                        ]);

                        $submission->fill($payload);
                        $submission->save();
                        $savedCount++;
                    }
                });
            },
        );

        return $savedCount;
    }

    /**
     * Bulk mark eligible unsubmitted students as Missing / ANS for an activity.
     *
     * @param  list<int>|null  $enrollmentIds
     */
    public function bulkMarkNotSubmitted(
        ClassActivity $activity,
        User $actor,
        ?array $enrollmentIds = null,
        bool $overwriteExisting = false,
    ): int {
        $activity->loadMissing('offering');
        $roster = $this->rosterResolver->resolve($activity->offering);
        $targetSet = $enrollmentIds !== null ? array_flip($enrollmentIds) : null;

        $existingByEnrollment = ActivitySubmission::query()
            ->where('class_activity_id', $activity->id)
            ->get()
            ->keyBy('enrollment_id');

        $markedCount = 0;

        AuditContext::run(
            "Bulk marked Not Submitted (ANS) for activity [{$activity->title}] (#{$activity->id})",
            function () use ($activity, $roster, $targetSet, $existingByEnrollment, $overwriteExisting, $actor, &$markedCount): void {
                DB::transaction(function () use ($activity, $roster, $targetSet, $existingByEnrollment, $overwriteExisting, $actor, &$markedCount): void {
                    foreach ($roster as $enrollment) {
                        /** @var Enrollment $enrollment */
                        if ($targetSet !== null) {
                            if (! isset($targetSet[$enrollment->id])) {
                                continue;
                            }
                        } elseif (in_array($enrollment->status, [EnrollmentStatus::Do, EnrollmentStatus::Bt], true)) {
                            continue;
                        }

                        $existing = $existingByEnrollment->get($enrollment->id);
                        if ($existing instanceof ActivitySubmission && ! $overwriteExisting) {
                            if ($existing->status !== ActivitySubmissionStatus::Missing && ! $existing->is_ans) {
                                continue;
                            }
                        }

                        $submission = $existing ?? new ActivitySubmission([
                            'class_activity_id' => $activity->id,
                            'enrollment_id' => $enrollment->id,
                        ]);

                        $submission->fill([
                            'status' => ActivitySubmissionStatus::Missing,
                            'is_late' => false,
                            'is_ans' => true,
                            'submitted_at' => null,
                            'marks_obtained' => null,
                            'graded_by' => $actor->id,
                            'graded_at' => now(),
                        ]);
                        $submission->save();
                        $markedCount++;
                    }
                });
            },
        );

        return $markedCount;
    }
}
