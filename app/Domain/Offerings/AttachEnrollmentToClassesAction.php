<?php

namespace App\Domain\Offerings;

use App\Models\Enrollment;
use App\Models\Offering;

final class AttachEnrollmentToClassesAction
{
    /**
     * Classes normally take everyone in their batch. A class that keeps its own fixed student list
     * would miss a newly admitted student, so add them to those lists when batch and program match.
     */
    public function execute(Enrollment $enrollment): void
    {
        $classIds = Offering::query()
            ->main()
            ->where('batch_id', $enrollment->batch_id)
            ->whereHas('enrollments')
            ->where(fn ($query) => $query
                ->whereDoesntHave('programs')
                ->orWhereHas('programs', fn ($programs) => $programs->where('programs.id', $enrollment->program_id)))
            ->where(fn ($query) => $query
                ->whereNull('track_id')
                ->orWhere('track_id', $enrollment->track_id))
            ->pluck('id');

        foreach ($classIds as $classId) {
            $enrollment->offerings()->syncWithoutDetaching([$classId => ['status' => 'enrolled']]);
        }
    }
}
