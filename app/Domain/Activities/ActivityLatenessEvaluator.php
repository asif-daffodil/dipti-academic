<?php

namespace App\Domain\Activities;

use App\Domain\Grading\RoundingHelper;
use App\Models\ClassActivity;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

final class ActivityLatenessEvaluator
{
    public function __construct(
        private readonly RoundingHelper $roundingHelper,
    ) {}

    /**
     * Parse an activity due date/datetime string; date-only inputs normalize to end-of-day (23:59:59).
     */
    public function parseDueAt(?string $input): ?CarbonImmutable
    {
        if ($input === null) {
            return null;
        }

        $trimmed = trim($input);
        if ($trimmed === '') {
            return null;
        }

        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $trimmed) === 1) {
            return CarbonImmutable::parse($trimmed)->endOfDay();
        }

        return CarbonImmutable::parse($trimmed);
    }

    /**
     * Determine whether a submission timestamp exceeds the activity due timestamp plus configurable grace minutes.
     *
     * @param  array<string, mixed>  $activitySettings
     */
    public function isLate(ClassActivity $activity, ?CarbonInterface $submittedAt, array $activitySettings = []): bool
    {
        if ($activity->due_at === null || $submittedAt === null) {
            return false;
        }

        $graceMinutes = max(0, (int) ($activitySettings['late_grace_minutes'] ?? config('academic.activities.late_grace_minutes', 0)));
        $deadline = CarbonImmutable::instance($activity->due_at)->addMinutes($graceMinutes);

        return CarbonImmutable::instance($submittedAt)->gt($deadline);
    }

    /**
     * Apply configurable late penalty percentage while keeping scores bounded within 0..max_marks.
     *
     * @param  array<string, mixed>  $activitySettings
     */
    public function applyPenalty(float $rawMarks, float $maxMarks, bool $isLate, array $activitySettings = []): float
    {
        $bounded = max(0.0, min($maxMarks, $rawMarks));
        $penaltyPercent = max(
            0.0,
            min(100.0, (float) ($activitySettings['late_penalty_percent'] ?? config('academic.activities.late_penalty_percent', 0.0))),
        );

        if (! $isLate || $penaltyPercent <= 0.0) {
            return $this->roundingHelper->round($bounded, 2, 'half_up');
        }

        $adjusted = $bounded * (1.0 - ($penaltyPercent / 100.0));

        return $this->roundingHelper->round(max(0.0, min($maxMarks, $adjusted)), 2, 'half_up');
    }
}
