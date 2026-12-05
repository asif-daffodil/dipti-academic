<?php

namespace App\Enums;

enum MarksWorkflowStatus: string
{
    case Draft = 'draft';
    case Submitted = 'submitted';
    case Verified = 'verified';
    case Approved = 'approved';
    case Locked = 'locked';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Draft',
            self::Submitted => 'Submitted',
            self::Verified => 'Verified',
            self::Approved => 'Approved',
            self::Locked => 'Locked',
        };
    }

    public function isEditableByTeacher(): bool
    {
        return $this === self::Draft;
    }

    public function isApprovedForResults(): bool
    {
        return $this === self::Approved || $this === self::Locked;
    }
}
