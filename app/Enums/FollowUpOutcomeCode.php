<?php

namespace App\Enums;

enum FollowUpOutcomeCode: string
{
    case Acs = 'ACS';
    case Sas = 'SAS';
    case Crs = 'CRS';
    case Phr = 'PHR';
    case Wan = 'WAN';
    case Do = 'DO';

    public function label(): string
    {
        return match ($this) {
            self::Acs => 'ACS — Accounts Department Status',
            self::Sas => 'SAS — Student Affairs Status',
            self::Crs => 'CRS — Counselor Room Status',
            self::Phr => 'PHR — Phone Not Received',
            self::Wan => 'WAN — Will Attend Next Class',
            self::Do => 'DO — Drop Out',
        };
    }
}
