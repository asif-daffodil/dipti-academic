<?php

namespace App\Domain\Attendance;

use App\Domain\Attendance\Contracts\AttendanceMarksProvider;
use App\Models\Offering;

final class SessionAttendanceMarksProvider implements AttendanceMarksProvider
{
    public function __construct(
        private readonly AttendanceMarksCalculator $calculator,
    ) {}

    /**
     * Compute attendance marks for every enrollment in the offering from recorded class sessions.
     *
     * @return array<int, float>
     */
    public function scoresForOffering(Offering $offering): array
    {
        $breakdown = $this->calculator->calculateForOffering($offering);
        $scores = [];

        foreach ($breakdown as $enrollmentId => $entry) {
            $scores[$enrollmentId] = $entry['score'];
        }

        return $scores;
    }
}
