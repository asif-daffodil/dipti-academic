<?php

namespace App\Domain\Marks;

use App\Enums\MarksWorkflowStatus;
use App\Enums\UserRole;
use App\Models\Offering;
use App\Models\OfferingWorkflowLog;
use App\Models\User;
use App\Support\AuditContext;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class TransitionOfferingMarksAction
{
    /**
     * Transition an offering's marks workflow with strict role, state, comment/reason, and audit enforcement.
     */
    public function execute(
        Offering $offering,
        User $actor,
        string $action,
        ?string $comment = null,
    ): Offering {
        $trimmedComment = $comment !== null ? trim($comment) : null;
        $fromStatus = $offering->marks_workflow_status;

        $toStatus = match ($action) {
            'submit' => $this->resolveSubmit($offering, $actor, $fromStatus),
            'verify' => $this->resolveVerify($actor, $fromStatus),
            'approve' => $this->resolveApprove($actor, $fromStatus),
            'lock' => $this->resolveLock($actor, $fromStatus),
            'return' => $this->resolveReturn($actor, $fromStatus, $trimmedComment),
            'unlock' => $this->resolveUnlock($actor, $fromStatus, $trimmedComment),
            default => throw ValidationException::withMessages([
                'action' => "Unknown workflow action [{$action}].",
            ]),
        };

        $auditReason = $trimmedComment !== null && $trimmedComment !== ''
            ? "[{$action}] {$trimmedComment}"
            : "Marks workflow transition: {$action}";

        return AuditContext::run($auditReason, function () use ($offering, $actor, $action, $fromStatus, $toStatus, $trimmedComment): Offering {
            return DB::transaction(function () use ($offering, $actor, $action, $fromStatus, $toStatus, $trimmedComment): Offering {
                $updates = [
                    'marks_workflow_status' => $toStatus,
                    'workflow_comment' => $trimmedComment !== '' ? $trimmedComment : null,
                ];

                if ($action === 'submit') {
                    $updates['marks_submitted_at'] = now();
                } elseif ($action === 'verify') {
                    $updates['marks_verified_at'] = now();
                } elseif ($action === 'approve') {
                    $updates['marks_approved_at'] = now();
                } elseif ($action === 'lock') {
                    $updates['marks_locked_at'] = now();
                } else {
                    $updates['marks_locked_at'] = null;
                    $updates['marks_approved_at'] = null;
                    $updates['marks_verified_at'] = null;
                }

                $offering->update($updates);

                OfferingWorkflowLog::query()->create([
                    'offering_id' => $offering->id,
                    'acted_by' => $actor->id,
                    'from_status' => $fromStatus->value,
                    'to_status' => $toStatus->value,
                    'action' => $action,
                    'comment' => $trimmedComment !== '' ? $trimmedComment : null,
                    'created_at' => now(),
                ]);

                return $offering->fresh() ?? $offering;
            });
        });
    }

    private function resolveSubmit(Offering $offering, User $actor, MarksWorkflowStatus $fromStatus): MarksWorkflowStatus
    {
        if (! $actor->hasRole(UserRole::Teacher, UserRole::CourseCoordinator, UserRole::AcademicSection, UserRole::SuperAdmin)) {
            throw new AuthorizationException('You are not authorized to submit offering marks.');
        }

        if ($actor->role === UserRole::Teacher && $offering->teacher_id !== $actor->id) {
            throw new AuthorizationException('Teachers can only submit their own assigned offerings.');
        }

        if ($fromStatus !== MarksWorkflowStatus::Draft) {
            throw ValidationException::withMessages([
                'workflow' => 'Only offerings in Draft status can be submitted.',
            ]);
        }

        return MarksWorkflowStatus::Submitted;
    }

    private function resolveVerify(User $actor, MarksWorkflowStatus $fromStatus): MarksWorkflowStatus
    {
        if (! $actor->hasRole(UserRole::CourseCoordinator, UserRole::SuperAdmin)) {
            throw new AuthorizationException('Only the Course Coordinator can verify submitted marks.');
        }

        if ($fromStatus !== MarksWorkflowStatus::Submitted) {
            throw ValidationException::withMessages([
                'workflow' => 'Only Submitted marks can be verified.',
            ]);
        }

        return MarksWorkflowStatus::Verified;
    }

    private function resolveApprove(User $actor, MarksWorkflowStatus $fromStatus): MarksWorkflowStatus
    {
        if (! $actor->hasRole(UserRole::AcademicSection, UserRole::SuperAdmin)) {
            throw new AuthorizationException('Only the Academic Section can approve verified marks.');
        }

        if ($fromStatus !== MarksWorkflowStatus::Verified) {
            throw ValidationException::withMessages([
                'workflow' => 'Only Verified marks can be approved.',
            ]);
        }

        return MarksWorkflowStatus::Approved;
    }

    private function resolveLock(User $actor, MarksWorkflowStatus $fromStatus): MarksWorkflowStatus
    {
        if (! $actor->hasRole(UserRole::AcademicSection, UserRole::SuperAdmin)) {
            throw new AuthorizationException('Only the Academic Section can lock approved marks.');
        }

        if ($fromStatus !== MarksWorkflowStatus::Approved) {
            throw ValidationException::withMessages([
                'workflow' => 'Only Approved marks can be locked.',
            ]);
        }

        return MarksWorkflowStatus::Locked;
    }

    private function resolveReturn(User $actor, MarksWorkflowStatus $fromStatus, ?string $comment): MarksWorkflowStatus
    {
        $canReturnSubmitted = $fromStatus === MarksWorkflowStatus::Submitted
            && $actor->hasRole(UserRole::CourseCoordinator, UserRole::AcademicSection, UserRole::SuperAdmin);
        $canReturnHigher = in_array($fromStatus, [MarksWorkflowStatus::Verified, MarksWorkflowStatus::Approved], true)
            && $actor->hasRole(UserRole::AcademicSection, UserRole::SuperAdmin);

        if (! $canReturnSubmitted && ! $canReturnHigher) {
            if (! $actor->hasRole(UserRole::CourseCoordinator, UserRole::AcademicSection, UserRole::SuperAdmin)) {
                throw new AuthorizationException('You are not authorized to return marks for correction.');
            }
            throw ValidationException::withMessages([
                'workflow' => "Marks in [{$fromStatus->label()}] state cannot be returned by your role.",
            ]);
        }

        if ($comment === null || $comment === '') {
            throw ValidationException::withMessages([
                'comment' => 'A return comment explaining the required correction is mandatory.',
            ]);
        }

        return MarksWorkflowStatus::Draft;
    }

    private function resolveUnlock(User $actor, MarksWorkflowStatus $fromStatus, ?string $reason): MarksWorkflowStatus
    {
        // Strictly Academic Section only per domain specification
        if ($actor->role !== UserRole::AcademicSection) {
            throw new AuthorizationException('Only the Academic Section can unlock locked marks.');
        }

        if ($fromStatus !== MarksWorkflowStatus::Locked) {
            throw ValidationException::withMessages([
                'workflow' => 'Only Locked marks can be unlocked.',
            ]);
        }

        if ($reason === null || $reason === '') {
            throw ValidationException::withMessages([
                'comment' => 'A reason is required to unlock marks.',
            ]);
        }

        return MarksWorkflowStatus::Draft;
    }
}
