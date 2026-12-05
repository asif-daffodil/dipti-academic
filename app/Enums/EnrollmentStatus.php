<?php

namespace App\Enums;

enum EnrollmentStatus: string
{
    case Active = 'active';
    case Do = 'do';
    case Bt = 'bt';
    case Completed = 'completed';

    public function label(): string
    {
        return match ($this) {
            self::Active => 'Active',
            self::Do => 'Drop Out (DO)',
            self::Bt => 'Batch Transfer (BT)',
            self::Completed => 'Completed',
        };
    }
}
