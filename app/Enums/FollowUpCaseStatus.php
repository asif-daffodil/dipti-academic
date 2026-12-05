<?php

namespace App\Enums;

enum FollowUpCaseStatus: string
{
    case Open = 'open';
    case InProgress = 'in_progress';
    case Resolved = 'resolved';
    case DropOutRisk = 'drop_out_risk';

    public function label(): string
    {
        return match ($this) {
            self::Open => 'Open',
            self::InProgress => 'In Progress',
            self::Resolved => 'Resolved',
            self::DropOutRisk => 'Drop-Out Risk',
        };
    }

    public function isActive(): bool
    {
        return $this !== self::Resolved;
    }
}
