<?php

namespace App\Enums;

enum ClassSessionStatus: string
{
    case Held = 'held';
    case Cancelled = 'cancelled';
    case Makeup = 'makeup';

    public function label(): string
    {
        return match ($this) {
            self::Held => 'Held',
            self::Cancelled => 'Cancelled',
            self::Makeup => 'Makeup',
        };
    }

    public function countsAsHeld(): bool
    {
        return $this === self::Held || $this === self::Makeup;
    }
}
