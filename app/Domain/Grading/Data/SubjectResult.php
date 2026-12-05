<?php

namespace App\Domain\Grading\Data;

use Illuminate\Contracts\Support\Arrayable;

/**
 * @implements Arrayable<string, mixed>
 */
readonly class SubjectResult implements Arrayable
{
    /**
     * @param  array<string, ComponentResult>  $components
     * @param  array<string, GroupResult>  $groupTotals
     * @param  list<string>  $reasons
     */
    public function __construct(
        public array $components,
        public array $groupTotals,
        public float $total,
        public string $grade,
        public bool $passed,
        public array $reasons,
        public ?string $status = null,
        public bool $excludedFromOverall = false,
    ) {}

    /**
     * @return array{
     *     components: array<string, array<string, mixed>>,
     *     group_totals: array<string, array<string, mixed>>,
     *     total: float,
     *     grade: string,
     *     passed: bool,
     *     reasons: list<string>,
     *     status: string|null,
     *     excluded_from_overall: bool
     * }
     */
    public function toArray(): array
    {
        return [
            'components' => array_map(
                static fn (ComponentResult $component): array => $component->toArray(),
                $this->components,
            ),
            'group_totals' => array_map(
                static fn (GroupResult $group): array => $group->toArray(),
                $this->groupTotals,
            ),
            'total' => $this->total,
            'grade' => $this->grade,
            'passed' => $this->passed,
            'reasons' => $this->reasons,
            'status' => $this->status,
            'excluded_from_overall' => $this->excludedFromOverall,
        ];
    }
}
