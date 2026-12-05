<?php

namespace App\Domain\Attendance;

use App\Domain\Offerings\OfferingRosterResolver;
use App\Enums\EnrollmentStatus;
use App\Models\Offering;

final class OfferingAttendanceCountersService
{
    public function __construct(
        private readonly OfferingRosterResolver $rosterResolver,
    ) {}

    /**
     * Derive student-status counters (Total, Active, Completed, BT To/From, Dout) from offering roster.
     *
     * @return array{
     *     total: int,
     *     active: int,
     *     completed: int,
     *     bt: int,
     *     bt_to: int,
     *     bt_from: int,
     *     dout: int
     * }
     */
    public function forOffering(Offering $offering): array
    {
        $roster = $this->rosterResolver->resolve($offering);

        $total = $roster->count();
        $active = 0;
        $completed = 0;
        $btTo = 0;
        $btFrom = 0;
        $dout = 0;

        foreach ($roster as $enrollment) {
            if ($enrollment->transferred_from_enrollment_id !== null) {
                $btFrom++;
            }

            match ($enrollment->status) {
                EnrollmentStatus::Active => $active++,
                EnrollmentStatus::Completed => $completed++,
                EnrollmentStatus::Bt => $btTo++,
                EnrollmentStatus::Do => $dout++,
            };
        }

        return [
            'total' => $total,
            'active' => $active,
            'completed' => $completed,
            'bt' => $btTo,
            'bt_to' => $btTo,
            'bt_from' => $btFrom,
            'dout' => $dout,
        ];
    }
}
