<?php

namespace App\Domain\Grading\Data;

use Illuminate\Contracts\Support\Arrayable;

/**
 * @implements Arrayable<string, mixed>
 */
readonly class ComponentResult implements Arrayable
{
    public function __construct(
        public string $key,
        public string $label,
        public string $group,
        public float $max,
        public float $score,
        public int|float|string|null $rawInput,
        public ?string $status,
        public bool $isSpecialStatus,
    ) {}

    /**
     * @return array{
     *     key: string,
     *     label: string,
     *     group: string,
     *     max: float,
     *     score: float,
     *     raw_input: int|float|string|null,
     *     status: string|null,
     *     is_special_status: bool
     * }
     */
    public function toArray(): array
    {
        return [
            'key' => $this->key,
            'label' => $this->label,
            'group' => $this->group,
            'max' => $this->max,
            'score' => $this->score,
            'raw_input' => $this->rawInput,
            'status' => $this->status,
            'is_special_status' => $this->isSpecialStatus,
        ];
    }
}
