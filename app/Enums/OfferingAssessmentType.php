<?php

namespace App\Enums;

enum OfferingAssessmentType: string
{
    case MidTerm = 'mid_term';
    case Final = 'final';

    public function label(): string
    {
        return match ($this) {
            self::MidTerm => 'Mid',
            self::Final => 'Final',
        };
    }
}
