<?php

namespace App\Domain\Activities;

use App\Domain\Grading\RoundingHelper;
use App\Domain\Grading\SubjectResultCalculator;
use App\Domain\Offerings\OfferingRosterResolver;
use App\Enums\ActivitySubmissionStatus;
use App\Enums\ActivityType;
use App\Enums\EnrollmentStatus;
use App\Enums\MarksWorkflowStatus;
use App\Models\ActivityComponentMapping;
use App\Models\ActivitySubmission;
use App\Models\AssessmentMark;
use App\Models\AssessmentScheme;
use App\Models\ClassActivity;
use App\Models\Enrollment;
use App\Models\InstituteSetting;
use App\Models\Offering;
use App\Models\User;
use App\Support\AuditContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class ActivityComponentMapperService
{
    /**
     * Eligible scheme component keys supported for optional activity mapping.
     *
     * @var list<string>
     */
    public const SUPPORTED_COMPONENTS = [
        'assignment',
        'presentation',
        'quiz',
        'practical',
    ];

    public function __construct(
        private readonly OfferingRosterResolver $rosterResolver,
        private readonly RoundingHelper $roundingHelper,
        private readonly SubjectResultCalculator $calculator,
    ) {}

    /**
     * Resolve mappable scheme components available for an offering.
     *
     * @return list<array{
     *     key: string,
     *     label: string,
     *     max: float,
     *     default_activity_types: list<string>,
     *     last_mapping: ?array{
     *         activity_types: list<string>,
     *         include_homework: bool,
     *         applied_rows_count: int,
     *         confirmed_at: ?string,
     *         confirmed_by_name: ?string,
     *         notes: ?string
     *     }
     * }>
     */
    public function availableComponents(Offering $offering): array
    {
        $scheme = $offering->resolveEffectiveScheme();
        if (! $scheme instanceof AssessmentScheme) {
            return [];
        }

        $settings = InstituteSetting::current()->resolvedActivitySettings();
        $includeHomework = $settings['include_homework_in_assignment_mapping'];

        $savedMappings = ActivityComponentMapping::query()
            ->with('confirmedBy:id,name')
            ->where('offering_id', $offering->id)
            ->get()
            ->keyBy('component_key');

        /** @var array<string, array<string, mixed>> $components */
        $components = $scheme->definition['components'] ?? [];
        $available = [];

        foreach (self::SUPPORTED_COMPONENTS as $key) {
            if (! isset($components[$key])) {
                continue;
            }

            $compDef = $components[$key];
            $defaultTypes = [];
            foreach (ActivityType::cases() as $activityType) {
                if ($activityType->mappedComponentKey($includeHomework) === $key) {
                    $defaultTypes[] = $activityType->value;
                }
            }

            $saved = $savedMappings->get($key);

            $available[] = [
                'key' => $key,
                'label' => (string) ($compDef['label'] ?? ucfirst($key)),
                'max' => (float) ($compDef['max'] ?? 0),
                'default_activity_types' => $defaultTypes,
                'last_mapping' => $saved instanceof ActivityComponentMapping ? [
                    'activity_types' => $saved->activity_types,
                    'include_homework' => $saved->include_homework,
                    'applied_rows_count' => $saved->applied_rows_count,
                    'confirmed_at' => $saved->confirmed_at?->toDateTimeString(),
                    'confirmed_by_name' => $saved->confirmedBy?->name,
                    'notes' => $saved->notes,
                ] : null,
            ];
        }

        return $available;
    }

    /**
     * Build non-mutating preview comparing proposed activity-derived totals vs existing AssessmentMark cells.
     *
     * @param  list<string>|null  $activityTypes
     * @return array{
     *     component_key: string,
     *     component_label: string,
     *     component_max: float,
     *     activity_types: list<string>,
     *     include_homework: bool,
     *     activities_count: int,
     *     total_activity_max: float,
     *     can_apply: bool,
     *     rows: list<array{
     *         enrollment_id: int,
     *         student_code: string,
     *         student_name: string,
     *         enrollment_status: string,
     *         graded_count: int,
     *         missing_or_ans_count: int,
     *         earned_sum: float,
     *         possible_sum: float,
     *         percentage: float,
     *         current_score: float|string|null,
     *         proposed_score: float,
     *         diff: float
     *     }>
     * }
     */
    public function preview(
        Offering $offering,
        string $componentKey,
        ?array $activityTypes = null,
        ?bool $includeHomework = null,
    ): array {
        if (! in_array($componentKey, self::SUPPORTED_COMPONENTS, true)) {
            throw ValidationException::withMessages([
                'component_key' => "Component [{$componentKey}] cannot be mapped from class activities.",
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
        if (! isset($components[$componentKey])) {
            throw ValidationException::withMessages([
                'component_key' => "Component [{$componentKey}] does not exist in effective scheme [{$scheme->name}].",
            ]);
        }

        $settings = InstituteSetting::current()->resolvedActivitySettings();
        $effectiveIncludeHomework = $includeHomework ?? $settings['include_homework_in_assignment_mapping'];

        $resolvedTypes = [];
        if ($activityTypes !== null && $activityTypes !== []) {
            foreach ($activityTypes as $typeValue) {
                $enum = ActivityType::tryFrom((string) $typeValue);
                if ($enum !== null) {
                    $resolvedTypes[] = $enum->value;
                }
            }
            $resolvedTypes = array_values(array_unique($resolvedTypes));
        } else {
            foreach (ActivityType::cases() as $enum) {
                if ($enum->mappedComponentKey($effectiveIncludeHomework) === $componentKey) {
                    $resolvedTypes[] = $enum->value;
                }
            }
        }

        $componentDef = $components[$componentKey];
        $componentMax = max(0.0, (float) ($componentDef['max'] ?? 0));
        $componentLabel = (string) ($componentDef['label'] ?? ucfirst($componentKey));

        $activities = ClassActivity::query()
            ->where('offering_id', $offering->id)
            ->where('is_published', true)
            ->when($resolvedTypes !== [], static fn ($q) => $q->whereIn('type', $resolvedTypes))
            ->orderBy('due_at')
            ->orderBy('id')
            ->get();

        $activityIds = $resolvedTypes !== [] ? $activities->pluck('id')->all() : [];
        $totalActivityMax = $resolvedTypes !== [] ? (float) $activities->sum('max_marks') : 0.0;

        $submissionsByEnrollment = $activityIds !== []
            ? ActivitySubmission::query()
                ->whereIn('class_activity_id', $activityIds)
                ->get()
                ->groupBy('enrollment_id')
            : collect();

        $roster = $this->rosterResolver->resolve($offering);
        $marksByEnrollment = AssessmentMark::query()
            ->where('offering_id', $offering->id)
            ->get()
            ->keyBy('enrollment_id');

        $roundPrecision = $settings['mapping_round_precision'];
        $roundMode = $settings['mapping_round_mode'];
        $rows = [];

        foreach ($roster as $enrollment) {
            /** @var Enrollment $enrollment */
            $enrollmentSubs = $submissionsByEnrollment->get($enrollment->id, collect());
            $subsByActivity = $enrollmentSubs->keyBy('class_activity_id');

            $earnedSum = 0.0;
            $gradedCount = 0;
            $missingOrAnsCount = 0;

            if ($resolvedTypes !== []) {
                foreach ($activities as $activity) {
                    $sub = $subsByActivity->get($activity->id);
                    if ($sub instanceof ActivitySubmission) {
                        if ($sub->status === ActivitySubmissionStatus::Graded && $sub->marks_obtained !== null) {
                            $earnedSum += min($activity->max_marks, max(0.0, (float) $sub->marks_obtained));
                            $gradedCount++;
                        } elseif ($sub->status === ActivitySubmissionStatus::Missing || $sub->is_ans) {
                            $missingOrAnsCount++;
                        }
                    }
                }
            }

            $percentage = $totalActivityMax > 0.0
                ? min(100.0, ($earnedSum / $totalActivityMax) * 100.0)
                : 0.0;

            $rawScore = $totalActivityMax > 0.0 && $componentMax > 0.0
                ? ($earnedSum / $totalActivityMax) * $componentMax
                : 0.0;

            $proposedScore = max(0.0, min(
                $componentMax,
                $this->roundingHelper->round($rawScore, $roundPrecision, $roundMode),
            ));

            $existingMark = $marksByEnrollment->get($enrollment->id);
            $currentScore = $existingMark instanceof AssessmentMark
                ? ($existingMark->component_scores[$componentKey] ?? null)
                : null;

            $numericCurrent = is_numeric($currentScore) ? (float) $currentScore : 0.0;

            $rows[] = [
                'enrollment_id' => $enrollment->id,
                'student_code' => $enrollment->student->student_code,
                'student_name' => $enrollment->student->name,
                'enrollment_status' => $enrollment->status->value,
                'graded_count' => $gradedCount,
                'missing_or_ans_count' => $missingOrAnsCount,
                'earned_sum' => round($earnedSum, 2),
                'possible_sum' => round($totalActivityMax, 2),
                'percentage' => round($percentage, 2),
                'current_score' => $currentScore,
                'proposed_score' => $proposedScore,
                'diff' => round($proposedScore - $numericCurrent, 2),
            ];
        }

        return [
            'component_key' => $componentKey,
            'component_label' => $componentLabel,
            'component_max' => $componentMax,
            'activity_types' => $resolvedTypes,
            'include_homework' => $effectiveIncludeHomework,
            'activities_count' => $resolvedTypes !== [] ? $activities->count() : 0,
            'total_activity_max' => round($totalActivityMax, 2),
            'can_apply' => $offering->marks_workflow_status === MarksWorkflowStatus::Draft && $resolvedTypes !== [] && $activities->isNotEmpty(),
            'rows' => $rows,
        ];
    }

    /**
     * Explicitly apply mapped activity totals to AssessmentMark upon teacher confirmation only.
     *
     * @param  list<string>|null  $activityTypes
     * @return array{applied_count: int, component_key: string, component_label: string}
     */
    public function apply(
        Offering $offering,
        User $actor,
        string $componentKey,
        ?array $activityTypes = null,
        ?bool $includeHomework = null,
        ?string $notes = null,
    ): array {
        if ($offering->marks_workflow_status !== MarksWorkflowStatus::Draft) {
            throw ValidationException::withMessages([
                'workflow' => 'Mapped activity marks can only be applied while marks workflow is in Draft state.',
            ]);
        }

        $preview = $this->preview($offering, $componentKey, $activityTypes, $includeHomework);
        if ($preview['activities_count'] === 0) {
            throw ValidationException::withMessages([
                'activity_types' => 'No published activities matched the selected types to map.',
            ]);
        }

        $scheme = $offering->resolveEffectiveScheme();
        if (! $scheme instanceof AssessmentScheme) {
            throw ValidationException::withMessages([
                'assessment_scheme_id' => 'This offering has no assessment scheme assigned.',
            ]);
        }

        $roster = $this->rosterResolver->resolve($offering)->keyBy('id');
        $existingMarks = AssessmentMark::query()
            ->where('offering_id', $offering->id)
            ->get()
            ->keyBy('enrollment_id');

        $appliedCount = 0;

        AuditContext::run(
            sprintf(
                'Teacher confirmed activity mapping to [%s] (%s) for offering #%d',
                $preview['component_label'],
                implode(',', $preview['activity_types']),
                $offering->id,
            ),
            function () use ($offering, $actor, $scheme, $preview, $roster, $existingMarks, $notes, &$appliedCount): void {
                DB::transaction(function () use ($offering, $actor, $scheme, $preview, $roster, $existingMarks, $notes, &$appliedCount): void {
                    $compKey = $preview['component_key'];

                    foreach ($preview['rows'] as $row) {
                        $enrollment = $roster->get($row['enrollment_id']);
                        if (! $enrollment instanceof Enrollment) {
                            continue;
                        }

                        $mark = $existingMarks->get($enrollment->id) ?? new AssessmentMark([
                            'offering_id' => $offering->id,
                            'enrollment_id' => $enrollment->id,
                        ]);

                        $componentScores = $mark->component_scores ?? [];
                        $componentScores[$compKey] = $row['proposed_score'];

                        $statusCode = $mark->status_code;
                        if ($statusCode === null) {
                            $statusCode = match ($enrollment->status) {
                                EnrollmentStatus::Do => 'DO',
                                EnrollmentStatus::Bt => 'BT',
                                default => null,
                            };
                        }

                        $calcInput = $componentScores;
                        if ($statusCode !== null) {
                            $calcInput['status'] = $statusCode;
                        }

                        $subjectResult = $this->calculator->calculate($scheme, $calcInput);

                        $mark->fill([
                            'component_scores' => $componentScores,
                            'status_code' => $statusCode,
                            'computed_result' => $subjectResult->toArray(),
                            'total_score' => $subjectResult->total,
                            'grade' => $subjectResult->grade,
                            'passed' => $subjectResult->passed,
                            'updated_by' => $actor->id,
                        ]);
                        $mark->save();
                        $appliedCount++;
                    }

                    ActivityComponentMapping::query()->updateOrCreate(
                        [
                            'offering_id' => $offering->id,
                            'component_key' => $compKey,
                        ],
                        [
                            'activity_types' => $preview['activity_types'],
                            'include_homework' => $preview['include_homework'],
                            'strategy' => 'weighted_average',
                            'applied_rows_count' => $appliedCount,
                            'confirmed_by' => $actor->id,
                            'confirmed_at' => now(),
                            'notes' => $notes !== null && trim($notes) !== '' ? trim($notes) : null,
                        ],
                    );
                });
            },
        );

        return [
            'applied_count' => $appliedCount,
            'component_key' => $preview['component_key'],
            'component_label' => $preview['component_label'],
        ];
    }
}
