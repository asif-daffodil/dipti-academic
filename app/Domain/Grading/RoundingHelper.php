<?php

namespace App\Domain\Grading;

use InvalidArgumentException;

class RoundingHelper
{
    private const int DECIMAL_BASE = 10;

    public function round(float $value, int $precision = 0, string $mode = 'half_up'): float
    {
        return match ($mode) {
            'none' => $value,
            'half_up' => round($value, $precision, PHP_ROUND_HALF_UP),
            'half_down' => round($value, $precision, PHP_ROUND_HALF_DOWN),
            'half_even' => round($value, $precision, PHP_ROUND_HALF_EVEN),
            'ceil' => $this->scaleCeil($value, $precision),
            'floor' => $this->scaleFloor($value, $precision),
            default => throw new InvalidArgumentException("Unsupported rounding mode [{$mode}]."),
        };
    }

    private function scaleCeil(float $value, int $precision): float
    {
        $factor = self::DECIMAL_BASE ** $precision;

        return ceil($value * $factor) / $factor;
    }

    private function scaleFloor(float $value, int $precision): float
    {
        $factor = self::DECIMAL_BASE ** $precision;

        return floor($value * $factor) / $factor;
    }
}
