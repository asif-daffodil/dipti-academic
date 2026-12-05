<?php

namespace App\Domain\FollowUp;

use App\Domain\Notifications\FollowUpNotificationDispatcher;
use App\Enums\FollowUpCaseStatus;
use App\Enums\FollowUpOutcomeCode;
use App\Models\FollowUpCase;
use App\Models\FollowUpLog;
use App\Models\Student;
use App\Models\User;
use App\Support\AuditContext;
use Illuminate\Support\Facades\DB;

final class ManageFollowUpAction
{
    public function __construct(
        private readonly FollowUpNotificationDispatcher $dispatcher,
    ) {}

    /**
     * @param  array{
     *     student_id: int,
     *     enrollment_id?: ?int,
     *     offering_id?: ?int,
     *     assigned_to?: ?int,
     *     status?: string,
     *     next_action_date?: ?string,
     *     summary_note?: ?string
     * }  $data
     */
    public function createCase(User $actor, array $data): FollowUpCase
    {
        $student = Student::query()->findOrFail((int) $data['student_id']);
        $status = FollowUpCaseStatus::tryFrom((string) ($data['status'] ?? FollowUpCaseStatus::Open->value))
            ?? FollowUpCaseStatus::Open;

        $case = AuditContext::run("Opened follow-up case for {$student->student_code}", function () use ($student, $actor, $data, $status): FollowUpCase {
            return FollowUpCase::query()->create([
                'student_id' => $student->id,
                'enrollment_id' => $data['enrollment_id'] ?? $student->enrollments()->latest('id')->value('id'),
                'offering_id' => $data['offering_id'] ?? null,
                'assigned_to' => $data['assigned_to'] ?? $actor->id,
                'status' => $status,
                'trigger_type' => 'manual',
                'next_action_date' => $data['next_action_date'] ?? now()->addDay()->toDateString(),
                'summary_note' => isset($data['summary_note']) && trim((string) $data['summary_note']) !== ''
                    ? trim((string) $data['summary_note'])
                    : null,
                'opened_at' => now(),
                'opened_by' => $actor->id,
            ]);
        });

        $this->dispatcher->notifyCaseOpened($case);

        return $case;
    }

    /**
     * @param  array{
     *     status?: ?string,
     *     assigned_to?: ?int,
     *     next_action_date?: ?string,
     *     summary_note?: ?string,
     *     resolution_reason?: ?string
     * }  $data
     */
    public function updateCase(FollowUpCase $case, User $actor, array $data): FollowUpCase
    {
        $nextStatus = isset($data['status'])
            ? (FollowUpCaseStatus::tryFrom((string) $data['status']) ?? $case->status)
            : $case->status;

        $reason = "Updated follow-up case #{$case->id} ({$nextStatus->label()})";

        return AuditContext::run($reason, function () use ($case, $actor, $data, $nextStatus): FollowUpCase {
            $isResolving = $nextStatus === FollowUpCaseStatus::Resolved && $case->status !== FollowUpCaseStatus::Resolved;
            $isReopening = $nextStatus !== FollowUpCaseStatus::Resolved && $case->status === FollowUpCaseStatus::Resolved;

            $case->update([
                'status' => $nextStatus,
                'assigned_to' => array_key_exists('assigned_to', $data) ? $data['assigned_to'] : $case->assigned_to,
                'next_action_date' => array_key_exists('next_action_date', $data) ? $data['next_action_date'] : $case->next_action_date,
                'summary_note' => array_key_exists('summary_note', $data) ? $data['summary_note'] : $case->summary_note,
                'resolved_at' => $isResolving ? now() : ($isReopening ? null : $case->resolved_at),
                'resolved_by' => $isResolving ? $actor->id : ($isReopening ? null : $case->resolved_by),
                'resolution_reason' => $isResolving ? ($data['resolution_reason'] ?? 'Manually resolved') : ($isReopening ? null : $case->resolution_reason),
                'auto_closed' => $isReopening ? false : ($isResolving ? false : $case->auto_closed),
            ]);

            return $case->fresh() ?? $case;
        });
    }

    /**
     * Add a dated Bangla/English call-log entry with outcome code (ACS, SAS, CRS, PHR, WAN, DO).
     *
     * @param  array{
     *     logged_at: string,
     *     outcome_code: string,
     *     remarks: string,
     *     next_action_date?: ?string,
     *     contacted_phone?: ?string,
     *     case_status?: ?string
     * }  $data
     */
    public function addLog(FollowUpCase $case, User $actor, array $data): FollowUpLog
    {
        $outcome = FollowUpOutcomeCode::from((string) $data['outcome_code']);

        return AuditContext::run("Logged follow-up entry ({$outcome->value}) on case #{$case->id}", function () use ($case, $actor, $data, $outcome): FollowUpLog {
            return DB::transaction(function () use ($case, $actor, $data, $outcome): FollowUpLog {
                $log = FollowUpLog::query()->create([
                    'follow_up_case_id' => $case->id,
                    'logged_at' => $data['logged_at'],
                    'outcome_code' => $outcome,
                    'remarks' => trim((string) $data['remarks']),
                    'next_action_date' => $data['next_action_date'] ?? null,
                    'contacted_phone' => $data['contacted_phone'] ?? $case->student->phone,
                    'logged_by' => $actor->id,
                    'source' => 'manual',
                ]);

                $nextStatus = isset($data['case_status']) && $data['case_status'] !== ''
                    ? (FollowUpCaseStatus::tryFrom((string) $data['case_status']) ?? $case->status)
                    : match (true) {
                        $outcome === FollowUpOutcomeCode::Do => FollowUpCaseStatus::DropOutRisk,
                        $case->status === FollowUpCaseStatus::Open => FollowUpCaseStatus::InProgress,
                        default => $case->status,
                    };

                $caseUpdate = [
                    'status' => $nextStatus,
                    'next_action_date' => $data['next_action_date'] ?? $case->next_action_date,
                ];

                if ($nextStatus === FollowUpCaseStatus::Resolved && $case->resolved_at === null) {
                    $caseUpdate['resolved_at'] = now();
                    $caseUpdate['resolved_by'] = $actor->id;
                    $caseUpdate['resolution_reason'] = "Resolved after {$outcome->value} log";
                }

                $case->update($caseUpdate);

                return $log;
            });
        });
    }
}
