<?php

namespace App\Domain\Grading;

use App\Domain\Grading\Data\OverallResult;
use App\Domain\Grading\Data\SubjectResult;
use App\Models\AssessmentScheme;
use InvalidArgumentException;

class OverallResultCalculator
{
    public function __construct(
        private readonly RoundingHelper $rounding = new RoundingHelper,
        private readonly GradeBandResolver $gradeResolver = new GradeBandResolver,
    ) {}

    /**
     * Aggregate subject results into grand total, average, overall grade, pass flag, and reasons.
     *
     * @param  AssessmentScheme|array<string, mixed>  $scheme
     * @param  list<SubjectResult|array<string, mixed>>  $subjectResults
     */
    public function calculate(AssessmentScheme|array $scheme, array $subjectResults): OverallResult
    {
        if ($subjectResults === []) {
            throw new InvalidArgumentException('At least one subject result is required to compute an overall result.');
        }

        $definition = $scheme instanceof AssessmentScheme ? $scheme->definition : $scheme;
        if (! isset($definition['overall_rules']) || ! is_array($definition['overall_rules'])) {
            throw new InvalidArgumentException('Scheme definition missing required section [overall_rules].');
        }

        /** @var array<string, mixed> $rules */
        $rules = $definition['overall_rules'];

        $method = (string) ($rules['method'] ?? 'average');
        if ($method !== 'average') {
            throw new InvalidArgumentException("Unsupported overall aggregation method [{$method}].");
        }

        $subjectMax = (float) ($rules['subject_max'] ?? 0);
        $scale = (float) ($rules['scale'] ?? 0);
        if ($subjectMax <= 0.0 || $scale <= 0.0) {
            throw new InvalidArgumentException('Overall rules must specify positive [subject_max] and [scale].');
        }

        $anyFailForcesFail = (bool) ($rules['any_fail_forces_fail'] ?? true);
        $anyFailGrade = (string) ($rules['any_fail_grade'] ?? '');
        $failGrade = (string) ($rules['fail_grade'] ?? $definition['fail_grade'] ?? '');
        if ($anyFailGrade === '' || $failGrade === '') {
            throw new InvalidArgumentException('Overall rules must declare [any_fail_grade] and [fail_grade].');
        }

        /** @var list<string> $excludeStatuses */
        $excludeStatuses = $rules['exclude_statuses'] ?? [];
        /** @var list<array{grade: string, min: int|float}> $gradeBands */
        $gradeBands = $rules['grade_bands'] ?? $definition['grade_bands'] ?? [];
        if ($gradeBands === []) {
            throw new InvalidArgumentException('Overall rules must declare [grade_bands].');
        }

        $aplusGrade = isset($rules['aplus_grade']) ? (string) $rules['aplus_grade'] : null;
        $aplusCutoff = isset($rules['aplus_cutoff']) ? (float) $rules['aplus_cutoff'] : null;
        if ($aplusGrade !== null && $aplusCutoff !== null) {
            $gradeBands = $this->applyAplusCutoff($gradeBands, $aplusGrade, $aplusCutoff);
        }

        $grandTotal = 0.0;
        $includedCount = 0;
        $excludedCount = 0;
        $failedSubjects = 0;
        $reasons = [];

        foreach ($subjectResults as $index => $subjectResult) {
            $normalized = $this->normalizeSubjectResult($subjectResult, $index);

            $status = $normalized['status'];
            $isExcluded = $normalized['excluded_from_overall']
                || ($status !== null && in_array($status, $excludeStatuses, true));

            if ($isExcluded) {
                $excludedCount++;
                $reasons[] = "Subject #{$index} excluded ({$status})";

                continue;
            }

            $includedCount++;
            $grandTotal += $normalized['total'];

            if (! $normalized['passed']) {
                $failedSubjects++;
                foreach ($normalized['reasons'] as $subReason) {
                    $reasons[] = "Subject #{$index}: {$subReason}";
                }
            }
        }

        if ($includedCount === 0) {
            return new OverallResult(
                grandTotal: 0.0,
                maxTotal: 0.0,
                average: 0.0,
                subjectCount: 0,
                excludedCount: $excludedCount,
                grade: $failGrade,
                passed: false,
                reasons: array_values(array_unique([...$reasons, 'No gradable subjects remaining'])),
            );
        }

        $maxTotal = $includedCount * $subjectMax;
        $average = ($grandTotal * $scale) / $maxTotal;

        if (isset($rules['rounding']) && is_array($rules['rounding'])) {
            $average = $this->rounding->round(
                $average,
                (int) ($rules['rounding']['precision'] ?? 0),
                (string) ($rules['rounding']['mode'] ?? 'none'),
            );
        }

        if ($anyFailForcesFail && $failedSubjects > 0) {
            return new OverallResult(
                grandTotal: $grandTotal,
                maxTotal: $maxTotal,
                average: $average,
                subjectCount: $includedCount,
                excludedCount: $excludedCount,
                grade: $anyFailGrade,
                passed: false,
                reasons: array_values(array_unique([...$reasons, "Failed {$failedSubjects} subject(s)"])),
            );
        }

        $grade = $this->gradeResolver->resolve($gradeBands, $average, $failGrade);
        $passed = $grade !== $failGrade && $grade !== $anyFailGrade;

        if (! $passed) {
            $reasons[] = 'Overall average falls below passing grade band';
        }

        return new OverallResult(
            grandTotal: $grandTotal,
            maxTotal: $maxTotal,
            average: $average,
            subjectCount: $includedCount,
            excludedCount: $excludedCount,
            grade: $grade,
            passed: $passed,
            reasons: array_values(array_unique($reasons)),
        );
    }

    /**
     * @param  list<array{grade: string, min: int|float}>  $bands
     * @return list<array{grade: string, min: int|float}>
     */
    private function applyAplusCutoff(array $bands, string $aplusGrade, float $aplusCutoff): array
    {
        return array_map(
            static fn (array $band): array => $band['grade'] === $aplusGrade
                ? ['grade' => $band['grade'], 'min' => $aplusCutoff]
                : $band,
            $bands,
        );
    }

    /**
     * @param  SubjectResult|array<string, mixed>  $subjectResult
     * @return array{total: float, passed: bool, status: string|null, excluded_from_overall: bool, reasons: list<string>}
     */
    private function normalizeSubjectResult(SubjectResult|array $subjectResult, int $index): array
    {
        if ($subjectResult instanceof SubjectResult) {
            return [
                'total' => $subjectResult->total,
                'passed' => $subjectResult->passed,
                'status' => $subjectResult->status,
                'excluded_from_overall' => $subjectResult->excludedFromOverall,
                'reasons' => $subjectResult->reasons,
            ];
        }

        if (! array_key_exists('total', $subjectResult) || ! array_key_exists('passed', $subjectResult)) {
            throw new InvalidArgumentException("Subject result at index [{$index}] must contain [total] and [passed].");
        }

        /** @var list<string> $reasons */
        $reasons = $subjectResult['reasons'] ?? [];

        return [
            'total' => (float) $subjectResult['total'],
            'passed' => (bool) $subjectResult['passed'],
            'status' => isset($subjectResult['status']) ? (string) $subjectResult['status'] : null,
            'excluded_from_overall' => (bool) ($subjectResult['excluded_from_overall'] ?? false),
            'reasons' => $reasons,
        ];
    }
}
