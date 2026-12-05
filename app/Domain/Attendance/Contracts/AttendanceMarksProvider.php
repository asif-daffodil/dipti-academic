<?php

namespace App\Domain\Attendance\Contracts;

use App\Models\Offering;

interface AttendanceMarksProvider
{
    /**
     * Return computed attendance scores keyed by enrollment_id for the given offering.
     *
     * @return array<int, float>
     */
    public function scoresForOffering(Offering $offering): array;
}
