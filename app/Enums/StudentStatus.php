<?php

namespace App\Enums;

enum StudentStatus: string
{
    case Active = 'active';
    case Do = 'do';
    case Bt = 'bt';
    case Hold = 'hold';
    case Completed = 'completed';

    public function label(): string
    {
        return match ($this) {
            self::Active => 'Active',
            self::Do => 'Drop Out (DO)',
            self::Bt => 'Batch Transfer (BT)',
            self::Hold => 'On Hold',
            self::Completed => 'Completed',
        };
    }
}
