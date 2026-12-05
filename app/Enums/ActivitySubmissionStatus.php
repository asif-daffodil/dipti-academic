<?php

namespace App\Enums;

enum ActivitySubmissionStatus: string
{
    case Submitted = 'submitted';
    case Late = 'late';
    case Missing = 'missing';
    case Graded = 'graded';

    public function label(): string
    {
        return match ($this) {
            self::Submitted => 'Submitted',
            self::Late => 'Late',
            self::Missing => 'Missing',
            self::Graded => 'Graded',
        };
    }
}
