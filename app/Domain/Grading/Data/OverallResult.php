<?php

namespace App\Domain\Grading\Data;

use Illuminate\Contracts\Support\Arrayable;

/**
 * @implements Arrayable<string, mixed>
 */
readonly class OverallResult implements Arrayable
{
    /**
     * @param  list<string>  $reasons
     */
    public function __construct(
        public float $grandTotal,
        public float $maxTotal,
        public float $average,
        public int $subjectCount,
        public int $excludedCount,
        public string $grade,
        public bool $passed,
        public array $reasons,
    ) {}

    /**
     * @return array{
     *     grand_total: float,
     *     max_total: float,
     *     average: float,
     *     subject_count: int,
     *     excluded_count: int,
     *     grade: string,
     *     passed: bool,
     *     reasons: list<string>
     * }
     */
    public function toArray(): array
    {
        return [
            'grand_total' => $this->grandTotal,
            'max_total' => $this->maxTotal,
            'average' => $this->average,
            'subject_count' => $this->subjectCount,
            'excluded_count' => $this->excludedCount,
            'grade' => $this->grade,
            'passed' => $this->passed,
            'reasons' => $this->reasons,
        ];
    }
}
