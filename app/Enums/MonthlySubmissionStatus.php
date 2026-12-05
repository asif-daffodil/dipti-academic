<?php

namespace App\Enums;

enum MonthlySubmissionStatus: string
{
    case Open = 'open';
    case Submitted = 'submitted';

    public function label(): string
    {
        return match ($this) {
            self::Open => 'Open',
            self::Submitted => 'Submitted',
        };
    }
}
