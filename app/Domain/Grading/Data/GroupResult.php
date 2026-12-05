<?php

namespace App\Domain\Grading\Data;

use Illuminate\Contracts\Support\Arrayable;

/**
 * @implements Arrayable<string, mixed>
 */
readonly class GroupResult implements Arrayable
{
    /**
     * @param  array<string, float>  $stepValues
     */
    public function __construct(
        public string $key,
        public string $label,
        public float $rawSum,
        public float $maxSum,
        public float $weight,
        public ?float $percentage,
        public float $weightedScore,
        public array $stepValues,
    ) {}

    /**
     * @return array{
     *     key: string,
     *     label: string,
     *     raw_sum: float,
     *     max_sum: float,
     *     weight: float,
     *     percentage: float|null,
     *     weighted_score: float,
     *     step_values: array<string, float>
     * }
     */
    public function toArray(): array
    {
        return [
            'key' => $this->key,
            'label' => $this->label,
            'raw_sum' => $this->rawSum,
            'max_sum' => $this->maxSum,
            'weight' => $this->weight,
            'percentage' => $this->percentage,
            'weighted_score' => $this->weightedScore,
            'step_values' => $this->stepValues,
        ];
    }
}
