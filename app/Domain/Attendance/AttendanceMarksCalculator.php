<?php

namespace App\Domain\Attendance;

use App\Domain\Grading\RoundingHelper;
use App\Domain\Offerings\OfferingRosterResolver;
use App\Enums\AttendanceStatus;
use App\Enums\ClassSessionStatus;
use App\Models\AssessmentScheme;
use App\Models\AttendanceRecord;
use App\Models\ClassSession;
use App\Models\Offering;

final class AttendanceMarksCalculator
{
    public function __construct(
        private readonly RoundingHelper $roundingHelper,
        private readonly OfferingRosterResolver $rosterResolver,
    ) {}

    /**
     * Compute attendance mark for a single credit aggregate using explicit configurable rules.
     *
     * @param  array<string, mixed>  $config
     * @return array{
     *     attended_credit: float,
     *     held_credit: float,
     *     effective_denominator: float,
     *     percentage: float,
     *     raw_score: float,
     *     score: float
     * }
     */
    public function calculateScore(
        float $attendedCredit,
        float $heldCredit,
        float $componentMax,
        array $config = [],
    ): array {
        $formula = (string) $this->configValue('formula', $config, 'credit_ratio');
        $roundPrecision = max(0, min(4, (int) $this->configValue('round_precision', $config, 0)));
        $roundMode = (string) $this->configValue('round_mode', $config, 'half_up');
        $targetCredit = isset($config['target_held_credit']) && is_numeric($config['target_held_credit'])
            ? max(0.0, (float) $config['target_held_credit'])
            : 0.0;

        $denominator = $formula === 'fixed_target_credit' && $targetCredit > 0.0
            ? $targetCredit
            : $heldCredit;

        if ($denominator <= 0.0 || $componentMax <= 0.0) {
            return [
                'attended_credit' => round(max(0.0, $attendedCredit), 2),
                'held_credit' => round(max(0.0, $heldCredit), 2),
                'effective_denominator' => round(max(0.0, $denominator), 2),
                'percentage' => 0.0,
                'raw_score' => 0.0,
                'score' => 0.0,
            ];
        }

        $safeAttended = max(0.0, $attendedCredit);
        $percentage = min(100.0, ($safeAttended / $denominator) * 100.0);
        $rawScore = ($safeAttended / $denominator) * $componentMax;
        $roundedScore = $this->roundingHelper->round($rawScore, $roundPrecision, $roundMode);
        $boundedScore = max(0.0, min($componentMax, $roundedScore));

        return [
            'attended_credit' => round($safeAttended, 2),
            'held_credit' => round(max(0.0, $heldCredit), 2),
            'effective_denominator' => round($denominator, 2),
            'percentage' => round($percentage, 2),
            'raw_score' => round($rawScore, 4),
            'score' => $boundedScore,
        ];
    }

    /**
     * Compute attendance summary & marks keyed by enrollment_id for all students in an offering.
     *
     * @return array<int, array{
     *     enrollment_id: int,
     *     attended_credit: float,
     *     held_credit: float,
     *     effective_denominator: float,
     *     percentage: float,
     *     raw_score: float,
     *     score: float
     * }>
     */
    public function calculateForOffering(Offering $offering, ?float $componentMaxOverride = null): array
    {
        $componentMax = $componentMaxOverride ?? $this->resolveAttendanceComponentMax($offering);
        if ($componentMax === null || $componentMax <= 0.0) {
            return [];
        }

        $config = $offering->resolvedAttendanceConfig();

        $heldSessions = ClassSession::query()
            ->where('offering_id', $offering->id)
            ->whereIn('status', [ClassSessionStatus::Held->value, ClassSessionStatus::Makeup->value])
            ->get(['id', 'session_credit']);

        $heldSessionIds = $heldSessions->pluck('id')->all();
        $heldCredit = (float) $heldSessions->sum('session_credit');

        if ($heldSessionIds === [] || $heldCredit <= 0.0) {
            return [];
        }

        /** @var array<int, float> $attendedByEnrollment */
        $attendedByEnrollment = AttendanceRecord::query()
            ->whereIn('class_session_id', $heldSessionIds)
            ->selectRaw('enrollment_id, SUM(credit) as total_credit')
            ->groupBy('enrollment_id')
            ->pluck('total_credit', 'enrollment_id')
            ->map(static fn (mixed $v): float => (float) $v)
            ->all();

        $roster = $this->rosterResolver->resolve($offering);
        $results = [];

        foreach ($roster as $enrollment) {
            $attended = $attendedByEnrollment[$enrollment->id] ?? 0.0;
            $calc = $this->calculateScore($attended, $heldCredit, $componentMax, $config);
            $results[$enrollment->id] = [
                'enrollment_id' => $enrollment->id,
                ...$calc,
            ];
        }

        return $results;
    }

    public function resolveAttendanceComponentMax(Offering $offering): ?float
    {
        $scheme = $offering->resolveEffectiveScheme();
        if (! $scheme instanceof AssessmentScheme) {
            return null;
        }

        /** @var array<string, array<string, mixed>> $components */
        $components = $scheme->definition['components'] ?? [];
        foreach ($components as $component) {
            $label = strtolower((string) ($component['label'] ?? ''));
            if (str_contains($label, 'attendance')) {
                return (float) ($component['max'] ?? 0);
            }
        }

        return null;
    }

    /**
     * Resolve default credit for a given attendance status against a session's base credit.
     *
     * @param  array<string, mixed>  $config
     */
    public function defaultCreditForStatus(AttendanceStatus $status, float $sessionCredit, array $config = []): float
    {
        $lateFactor = (float) $this->configValue('late_credit_factor', $config, 1.0);
        $excusedFactor = (float) $this->configValue('excused_credit_factor', $config, 1.0);

        return match ($status) {
            AttendanceStatus::Present => round(max(0.0, $sessionCredit), 2),
            AttendanceStatus::Absent => 0.0,
            AttendanceStatus::Late => round(max(0.0, $sessionCredit * $lateFactor), 2),
            AttendanceStatus::Excused => round(max(0.0, $sessionCredit * $excusedFactor), 2),
        };
    }

    /**
     * @param  array<string, mixed>  $config
     */
    private function configValue(string $key, array $config, mixed $fallback): mixed
    {
        if (array_key_exists($key, $config) && $config[$key] !== null) {
            return $config[$key];
        }

        if (function_exists('app') && app()->bound('config')) {
            return config("academic.attendance.{$key}", $fallback);
        }

        return $fallback;
    }
}
