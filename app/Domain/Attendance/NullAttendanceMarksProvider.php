<?php

namespace App\Domain\Attendance;

use App\Domain\Attendance\Contracts\AttendanceMarksProvider;
use App\Models\Offering;

final class NullAttendanceMarksProvider implements AttendanceMarksProvider
{
    /**
     * No automated attendance module connected yet; returns an empty map so teachers enter/override attendance cleanly.
     *
     * @return array<int, float>
     */
    public function scoresForOffering(Offering $offering): array
    {
        return [];
    }
}
