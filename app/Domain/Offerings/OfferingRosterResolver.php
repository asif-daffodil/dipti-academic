<?php

namespace App\Domain\Offerings;

use App\Models\Enrollment;
use App\Models\Offering;
use Illuminate\Database\Eloquent\Collection;

final class OfferingRosterResolver
{
    /**
     * Resolve enrollments belonging to the offering, ordered by student code.
     * Uses explicit enrollment_offering links when present, otherwise matches active/batch enrollments
     * matching the offering's track and attached programs. A Mid sheet always shares its class roster.
     *
     * @return Collection<int, Enrollment>
     */
    public function resolve(Offering $offering): Collection
    {
        $offering = $offering->mainOffering ?? $offering;
        $offering->loadMissing(['programs']);

        $explicitCount = $offering->enrollments()->count();
        if ($explicitCount > 0) {
            /** @var Collection<int, Enrollment> $rows */
            $rows = $offering->enrollments()
                ->with(['student', 'program', 'track', 'batch'])
                ->join('students', 'students.id', '=', 'enrollments.student_id')
                ->orderBy('students.student_code')
                ->select('enrollments.*')
                ->get();

            return $rows;
        }

        $query = Enrollment::query()
            ->with(['student', 'program', 'track', 'batch'])
            ->where('enrollments.batch_id', $offering->batch_id)
            ->join('students', 'students.id', '=', 'enrollments.student_id')
            ->orderBy('students.student_code')
            ->select('enrollments.*');

        if ($offering->track_id !== null) {
            $query->where('enrollments.track_id', $offering->track_id);
        }

        $programIds = $offering->programs->pluck('id')->all();
        if ($programIds !== []) {
            $query->whereIn('enrollments.program_id', $programIds);
        }

        /** @var Collection<int, Enrollment> $matched */
        $matched = $query->get();

        return $matched;
    }
}
