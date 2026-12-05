<?php

namespace App\Domain\Enrollments;

use App\Enums\EnrollmentStatus;
use App\Models\Batch;
use App\Models\Enrollment;
use App\Support\AuditContext;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

final class TransferEnrollmentAction
{
    /**
     * Atomically transfer a student's enrollment from their current batch to a destination batch,
     * marking the source enrollment as BT and linking both enrollments bidirectionally.
     */
    public function execute(
        Enrollment $sourceEnrollment,
        Batch $targetBatch,
        string $reason,
        ?int $targetProgramId = null,
        ?int $targetTrackId = null,
    ): Enrollment {
        if ($sourceEnrollment->batch_id === $targetBatch->id && ($targetProgramId === null || $targetProgramId === $sourceEnrollment->program_id)) {
            throw new InvalidArgumentException('Target batch and program must differ from the source enrollment.');
        }

        if ($sourceEnrollment->status === EnrollmentStatus::Bt) {
            throw new InvalidArgumentException('This enrollment has already been transferred.');
        }

        $trimmedReason = trim($reason);
        if ($trimmedReason === '') {
            throw new InvalidArgumentException('A transfer reason is required.');
        }

        return AuditContext::run($trimmedReason, function () use (
            $sourceEnrollment,
            $targetBatch,
            $trimmedReason,
            $targetProgramId,
            $targetTrackId,
        ): Enrollment {
            return DB::transaction(function () use (
                $sourceEnrollment,
                $targetBatch,
                $trimmedReason,
                $targetProgramId,
                $targetTrackId,
            ): Enrollment {
                $programId = $targetProgramId ?? $sourceEnrollment->program_id;
                $trackId = $targetTrackId ?? $sourceEnrollment->track_id;

                $targetEnrollment = Enrollment::query()->updateOrCreate(
                    [
                        'student_id' => $sourceEnrollment->student_id,
                        'batch_id' => $targetBatch->id,
                        'program_id' => $programId,
                    ],
                    [
                        'track_id' => $trackId,
                        'status' => EnrollmentStatus::Active,
                        'study_mode' => $sourceEnrollment->study_mode,
                        'accounts_status' => $sourceEnrollment->accounts_status,
                        'transferred_from_enrollment_id' => $sourceEnrollment->id,
                        'transferred_from_batch_id' => $sourceEnrollment->batch_id,
                        'enrolled_at' => now()->toDateString(),
                        'status_changed_at' => now(),
                        'status_reason' => $trimmedReason,
                    ],
                );

                $sourceEnrollment->update([
                    'status' => EnrollmentStatus::Bt,
                    'transferred_to_enrollment_id' => $targetEnrollment->id,
                    'transferred_to_batch_id' => $targetBatch->id,
                    'status_changed_at' => now(),
                    'status_reason' => $trimmedReason,
                ]);

                return $targetEnrollment->fresh(['student', 'batch', 'program', 'transferredFromBatch', 'transferredToBatch']) ?? $targetEnrollment;
            });
        });
    }
}
