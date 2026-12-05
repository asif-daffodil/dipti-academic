<?php

namespace App\Domain\Grading;

use App\Domain\Grading\Data\ComponentResult;
use App\Domain\Grading\Data\GroupResult;
use App\Domain\Grading\Data\SubjectResult;
use App\Models\AssessmentScheme;
use InvalidArgumentException;

class SubjectResultCalculator
{
    public function __construct(
        private readonly RoundingHelper $rounding = new RoundingHelper,
        private readonly GradeBandResolver $gradeResolver = new GradeBandResolver,
    ) {}

    /**
     * Calculate component breakdown, group totals, total, grade, pass flag, and reasons.
     *
     * @param  AssessmentScheme|array<string, mixed>  $scheme
     * @param  array<string, int|float|string|null>  $marks
     */
    public function calculate(AssessmentScheme|array $scheme, array $marks): SubjectResult
    {
        $definition = $scheme instanceof AssessmentScheme ? $scheme->definition : $scheme;

        /** @var array<string, array{key?: string, label?: string, max: int|float, group: string}> $componentDefs */
        $componentDefs = $this->requireArray($definition, 'components');
        /** @var array<string, array{key?: string, label?: string, weight: int|float, scale: int|float, rounding_steps: list<array<string, mixed>>}> $groupDefs */
        $groupDefs = $this->requireArray($definition, 'groups');
        /** @var list<array{grade: string, min: int|float}> $gradeBands */
        $gradeBands = $this->requireArray($definition, 'grade_bands');
        /** @var array<string, mixed> $passRules */
        $passRules = $this->requireArray($definition, 'pass_rules');
        /** @var array<string, array<string, mixed>> $specialStatuses */
        $specialStatuses = $this->arrayOrEmpty($definition, 'special_statuses');

        $statusKey = (string) ($definition['status_key'] ?? 'status');
        $defaultMissingToZero = (bool) ($definition['default_missing_to_zero'] ?? true);
        $failGrade = (string) ($definition['fail_grade'] ?? '');
        if ($failGrade === '') {
            throw new InvalidArgumentException('Scheme definition must declare [fail_grade].');
        }

        $reasons = [];
        $forcedFail = false;
        $forcedFailGrade = null;
        $excludedFromOverall = false;
        $subjectStatus = null;

        /** @var array<string, array{score: float, status: string}> $statusOverrides */
        $statusOverrides = [];

        $rawSubjectStatus = $marks[$statusKey] ?? null;
        if (is_string($rawSubjectStatus) && trim($rawSubjectStatus) !== '') {
            $statusCode = strtoupper(trim($rawSubjectStatus));
            $statusDef = $this->resolveStatus($specialStatuses, $statusCode);
            $subjectStatus = $statusCode;

            if ((bool) ($statusDef['force_fail'] ?? false)) {
                $forcedFail = true;
                if (is_string($statusDef['fail_grade'] ?? null) && $statusDef['fail_grade'] !== '') {
                    $forcedFailGrade = $statusDef['fail_grade'];
                }
            }

            if ((bool) ($statusDef['exclude_from_overall'] ?? false)) {
                $excludedFromOverall = true;
            }

            $this->appendReason(
                $reasons,
                $this->formatStatusReason($statusDef, $statusCode, (string) ($statusDef['label'] ?? $statusCode)),
            );

            $statusScore = (float) ($statusDef['score_value'] ?? 0);
            $zeroAll = (bool) ($statusDef['zero_all_components'] ?? false);
            /** @var list<string> $zeroGroups */
            $zeroGroups = $statusDef['zero_groups'] ?? [];
            /** @var list<string> $zeroComponents */
            $zeroComponents = $statusDef['zero_components'] ?? [];

            foreach ($componentDefs as $compKey => $compDef) {
                if (
                    $zeroAll
                    || in_array($compDef['group'], $zeroGroups, true)
                    || in_array($compKey, $zeroComponents, true)
                ) {
                    $statusOverrides[$compKey] = [
                        'score' => $statusScore,
                        'status' => $statusCode,
                    ];
                }
            }
        }

        $components = [];
        $groupComponents = [];

        foreach ($componentDefs as $compKey => $compDef) {
            $key = (string) ($compDef['key'] ?? $compKey);
            $label = (string) ($compDef['label'] ?? $key);
            $max = (float) $compDef['max'];
            $groupKey = (string) $compDef['group'];
            $rawInput = $marks[$key] ?? null;

            if (array_key_exists($key, $statusOverrides)) {
                $component = new ComponentResult(
                    key: $key,
                    label: $label,
                    group: $groupKey,
                    max: $max,
                    score: $statusOverrides[$key]['score'],
                    rawInput: $rawInput,
                    status: $statusOverrides[$key]['status'],
                    isSpecialStatus: true,
                );
            } elseif (is_string($rawInput) && trim($rawInput) !== '' && ! is_numeric(trim($rawInput))) {
                $statusCode = strtoupper(trim($rawInput));
                $statusDef = $this->resolveStatus($specialStatuses, $statusCode);

                if ((bool) ($statusDef['force_fail'] ?? false)) {
                    $forcedFail = true;
                    if (is_string($statusDef['fail_grade'] ?? null) && $statusDef['fail_grade'] !== '') {
                        $forcedFailGrade = $statusDef['fail_grade'];
                    }
                }

                if ((bool) ($statusDef['exclude_from_overall'] ?? false)) {
                    $excludedFromOverall = true;
                }

                $this->appendReason(
                    $reasons,
                    $this->formatStatusReason($statusDef, $statusCode, $label),
                );

                $component = new ComponentResult(
                    key: $key,
                    label: $label,
                    group: $groupKey,
                    max: $max,
                    score: (float) ($statusDef['score_value'] ?? 0),
                    rawInput: $rawInput,
                    status: $statusCode,
                    isSpecialStatus: true,
                );
            } else {
                $score = $this->resolveNumericScore($key, $rawInput, $max, $defaultMissingToZero);

                $component = new ComponentResult(
                    key: $key,
                    label: $label,
                    group: $groupKey,
                    max: $max,
                    score: $score,
                    rawInput: $rawInput,
                    status: null,
                    isSpecialStatus: false,
                );
            }

            $components[$key] = $component;
            $groupComponents[$groupKey][] = $component;
        }

        $groupTotals = [];
        $total = 0.0;
        $maxTotal = 0.0;

        foreach ($groupDefs as $groupDefKey => $groupDef) {
            $groupKey = (string) ($groupDef['key'] ?? $groupDefKey);
            $groupLabel = (string) ($groupDef['label'] ?? $groupKey);
            $weight = (float) $groupDef['weight'];
            $scale = (float) $groupDef['scale'];
            $steps = $groupDef['rounding_steps'];

            $items = $groupComponents[$groupKey] ?? [];
            $rawSum = 0.0;
            $maxSum = 0.0;
            foreach ($items as $item) {
                $rawSum += $item->score;
                $maxSum += $item->max;
            }

            [$weightedScore, $percentage, $stepValues] = $this->evaluateGroupSteps(
                $rawSum,
                $maxSum,
                $weight,
                $scale,
                $steps,
            );

            $groupTotals[$groupKey] = new GroupResult(
                key: $groupKey,
                label: $groupLabel,
                rawSum: $rawSum,
                maxSum: $maxSum,
                weight: $weight,
                percentage: $percentage,
                weightedScore: $weightedScore,
                stepValues: $stepValues,
            );

            $total += $weightedScore;
            $maxTotal += $weight;
        }

        if (isset($definition['total_rounding']) && is_array($definition['total_rounding'])) {
            $totalRounding = $definition['total_rounding'];
            $total = $this->rounding->round(
                $total,
                (int) ($totalRounding['precision'] ?? 0),
                (string) ($totalRounding['mode'] ?? 'none'),
            );
        }

        $passed = ! $forcedFail;

        /** @var array<string, int|float> $minPerGroup */
        $minPerGroup = $passRules['min_per_group'] ?? [];
        foreach ($minPerGroup as $groupKey => $minScore) {
            if (! array_key_exists($groupKey, $groupTotals)) {
                throw new InvalidArgumentException("Pass rule references unknown group [{$groupKey}].");
            }

            $groupResult = $groupTotals[$groupKey];
            if ($groupResult->weightedScore < (float) $minScore) {
                $passed = false;
                $this->appendReason(
                    $reasons,
                    "{$groupResult->label} below minimum ({$groupResult->weightedScore} < {$minScore})",
                );
            }
        }

        /** @var array<string, int|float> $minPerComponent */
        $minPerComponent = $passRules['min_per_component'] ?? [];
        foreach ($minPerComponent as $compKey => $minScore) {
            if (! array_key_exists($compKey, $components)) {
                throw new InvalidArgumentException("Pass rule references unknown component [{$compKey}].");
            }

            $compResult = $components[$compKey];
            if ($compResult->score < (float) $minScore) {
                $passed = false;
                $this->appendReason(
                    $reasons,
                    "{$compResult->label} below minimum ({$compResult->score} < {$minScore})",
                );
            }
        }

        if (isset($passRules['min_total'])) {
            $minTotal = (float) $passRules['min_total'];
            if ($total < $minTotal) {
                $passed = false;
                $this->appendReason(
                    $reasons,
                    "Total below minimum ({$total} < {$minTotal})",
                );
            }
        }

        $gradeOn = (string) ($definition['grade_on'] ?? 'total');
        $gradeScore = $total;
        if ($gradeOn === 'percentage') {
            $gradeScale = (float) ($definition['scale'] ?? 0);
            $gradeScore = $maxTotal > 0.0 ? ($total * $gradeScale) / $maxTotal : 0.0;
        }

        if (! $passed) {
            $grade = $forcedFailGrade ?? $failGrade;
        } else {
            $grade = $this->gradeResolver->resolve($gradeBands, $gradeScore, $failGrade);
            if ($grade === $failGrade) {
                $passed = false;
                $this->appendReason($reasons, 'Total score falls in failing grade band');
            }
        }

        return new SubjectResult(
            components: $components,
            groupTotals: $groupTotals,
            total: $total,
            grade: $grade,
            passed: $passed,
            reasons: $reasons,
            status: $subjectStatus,
            excludedFromOverall: $excludedFromOverall,
        );
    }

    /**
     * @param  list<array<string, mixed>>  $steps
     * @return array{0: float, 1: float|null, 2: array<string, float>}
     */
    private function evaluateGroupSteps(
        float $rawSum,
        float $maxSum,
        float $weight,
        float $scale,
        array $steps,
    ): array {
        $current = $rawSum;
        $percentage = null;
        $stepValues = [];

        foreach ($steps as $step) {
            $operation = (string) ($step['operation'] ?? '');

            $current = match ($operation) {
                'sum_components' => $rawSum,
                'to_percentage' => $maxSum > 0.0 ? ($current * $scale) / $maxSum : 0.0,
                'apply_weight' => $scale > 0.0 ? ($current * $weight) / $scale : 0.0,
                'round' => $current,
                default => throw new InvalidArgumentException("Unsupported rounding step operation [{$operation}]."),
            };

            if (isset($step['mode'])) {
                $current = $this->rounding->round(
                    $current,
                    (int) ($step['precision'] ?? 0),
                    (string) $step['mode'],
                );
            }

            if ($operation === 'to_percentage') {
                $percentage = $current;
            }

            $stepValues[$operation] = $current;
        }

        return [$current, $percentage, $stepValues];
    }

    private function resolveNumericScore(
        string $key,
        mixed $rawInput,
        float $max,
        bool $defaultMissingToZero,
    ): float {
        if ($rawInput === null || (is_string($rawInput) && trim($rawInput) === '')) {
            if (! $defaultMissingToZero) {
                throw new InvalidArgumentException("Missing mark for component [{$key}].");
            }

            return 0.0;
        }

        if (! is_int($rawInput) && ! is_float($rawInput) && ! (is_string($rawInput) && is_numeric($rawInput))) {
            throw new InvalidArgumentException("Invalid mark value for component [{$key}].");
        }

        $score = (float) $rawInput;

        if ($score < 0.0 || $score > $max) {
            throw new InvalidArgumentException("Mark [{$score}] for component [{$key}] must be between 0 and {$max}.");
        }

        return $score;
    }

    /**
     * @param  array<string, array<string, mixed>>  $specialStatuses
     * @return array<string, mixed>
     */
    private function resolveStatus(array $specialStatuses, string $code): array
    {
        if (! array_key_exists($code, $specialStatuses)) {
            throw new InvalidArgumentException("Unknown assessment status code [{$code}].");
        }

        return $specialStatuses[$code];
    }

    /**
     * @param  array<string, mixed>  $statusDef
     */
    private function formatStatusReason(array $statusDef, string $code, string $componentLabel): string
    {
        $template = (string) ($statusDef['reason_template'] ?? $statusDef['label'] ?? $code);

        return str_replace([':component', ':code'], [$componentLabel, $code], $template);
    }

    /**
     * @param  list<string>  $reasons
     */
    private function appendReason(array &$reasons, string $reason): void
    {
        if (! in_array($reason, $reasons, true)) {
            $reasons[] = $reason;
        }
    }

    /**
     * @param  array<string, mixed>  $source
     * @return array<mixed>
     */
    private function requireArray(array $source, string $key): array
    {
        if (! isset($source[$key]) || ! is_array($source[$key])) {
            throw new InvalidArgumentException("Scheme definition missing required section [{$key}].");
        }

        return $source[$key];
    }

    /**
     * @param  array<string, mixed>  $source
     * @return array<string, array<string, mixed>>
     */
    private function arrayOrEmpty(array $source, string $key): array
    {
        if (! isset($source[$key]) || ! is_array($source[$key])) {
            return [];
        }

        /** @var array<string, array<string, mixed>> $value */
        $value = $source[$key];

        return $value;
    }
}
