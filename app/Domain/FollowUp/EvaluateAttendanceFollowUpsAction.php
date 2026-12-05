<?php

namespace App\Domain\FollowUp;

use App\Domain\Notifications\FollowUpNotificationDispatcher;
use App\Domain\Offerings\OfferingRosterResolver;
use App\Enums\AttendanceStatus;
use App\Enums\ClassSessionStatus;
use App\Enums\EnrollmentStatus;
use App\Enums\FollowUpCaseStatus;
use App\Enums\FollowUpOutcomeCode;
use App\Enums\UserRole;
use App\Models\AttendanceRecord;
use App\Models\ClassSession;
use App\Models\FollowUpCase;
use App\Models\FollowUpLog;
use App\Models\InstituteSetting;
use App\Models\Offering;
use App\Models\User;
use App\Support\AuditContext;

final class EvaluateAttendanceFollowUpsAction
{
    public function __construct(
        private readonly OfferingRosterResolver $rosterResolver,
        private readonly FollowUpNotificationDispatcher $dispatcher,
    ) {}

    /**
     * Evaluate auto-close (when student returns) and auto-create (when absent >= threshold) for an offering.
     *
     * @return array{opened: int, auto_closed: int}
     */
    public function evaluateOffering(Offering $offering, ?User $actor = null): array
    {
        $settings = InstituteSetting::current()->resolvedFollowupSettings();
        $roster = $this->rosterResolver->resolve($offering);

        $sessions = ClassSession::query()
            ->where('offering_id', $offering->id)
            ->whereIn('status', [ClassSessionStatus::Held->value, ClassSessionStatus::Makeup->value])
            ->orderBy('session_date')
            ->orderBy('session_number')
            ->get(['id', 'session_date', 'session_number']);

        if ($sessions->isEmpty()) {
            return ['opened' => 0, 'auto_closed' => 0];
        }

        $sessionById = $sessions->keyBy('id');
        $recordsByEnrollment = AttendanceRecord::query()
            ->whereIn('class_session_id', $sessions->pluck('id')->all())
            ->get()
            ->groupBy('enrollment_id');

        $defaultAssigneeId = User::query()
            ->where('is_active', true)
            ->where('role', UserRole::FollowUpTeam->value)
            ->value('id');

        $openedCount = 0;
        $closedCount = 0;

        foreach ($roster as $enrollment) {
            if (in_array($enrollment->status, [EnrollmentStatus::Do, EnrollmentStatus::Bt], true)) {
                continue;
            }

            $studentRecords = $recordsByEnrollment->get($enrollment->id);
            if ($studentRecords === null || $studentRecords->isEmpty()) {
                continue;
            }

            // Build chronological timeline of marked attendance entries for this enrollment
            $timeline = [];
            foreach ($sessions as $sess) {
                $rec = $studentRecords->firstWhere('class_session_id', $sess->id);
                if ($rec !== null) {
                    $timeline[] = [
                        'date' => $sess->session_date->toDateString(),
                        'status' => $rec->status,
                    ];
                }
            }

            if ($timeline === []) {
                continue;
            }

            $activeCase = FollowUpCase::query()
                ->where('student_id', $enrollment->student_id)
                ->where('status', '!=', FollowUpCaseStatus::Resolved->value)
                ->latest('id')
                ->first();

            // 1. Auto-close active case when student returns (trailing Present streak >= return_present_sessions)
            if ($activeCase instanceof FollowUpCase && $settings['auto_close_on_return']) {
                $triggerFloor = $activeCase->last_absent_date?->toDateString()
                    ?? $activeCase->opened_at->toDateString();

                $trailingPresent = 0;
                $latestPresentDate = null;
                for ($i = count($timeline) - 1; $i >= 0; $i--) {
                    if ($timeline[$i]['status'] === AttendanceStatus::Present) {
                        $trailingPresent++;
                        $latestPresentDate ??= $timeline[$i]['date'];
                    } else {
                        break;
                    }
                }

                if (
                    $trailingPresent >= $settings['return_present_sessions']
                    && $latestPresentDate !== null
                    && $latestPresentDate >= $triggerFloor
                ) {
                    AuditContext::run('Auto-closed follow-up case on student return', function () use ($activeCase, $latestPresentDate): void {
                        $activeCase->update([
                            'status' => FollowUpCaseStatus::Resolved,
                            'resolved_at' => now(),
                            'resolution_reason' => "Auto-closed: student returned to class on {$latestPresentDate}.",
                            'auto_closed' => true,
                        ]);

                        FollowUpLog::query()->create([
                            'follow_up_case_id' => $activeCase->id,
                            'logged_at' => $latestPresentDate,
                            'outcome_code' => FollowUpOutcomeCode::Wan,
                            'remarks' => "Auto-closed because student attended class on {$latestPresentDate}.",
                            'source' => 'system',
                        ]);
                    });

                    $this->dispatcher->notifyCaseAutoClosed($activeCase);
                    $closedCount++;
                    $activeCase = null;
                }
            }

            // 2. Check absent threshold strictly after last resolved/returned cutoff
            if (! $settings['auto_create_from_attendance']) {
                continue;
            }

            $cutoffDate = null;
            $latestResolved = FollowUpCase::query()
                ->where('student_id', $enrollment->student_id)
                ->where('status', FollowUpCaseStatus::Resolved->value)
                ->latest('id')
                ->first();

            if ($latestResolved instanceof FollowUpCase) {
                $cutoffDate = $latestResolved->last_absent_date?->toDateString()
                    ?? $latestResolved->opened_at->toDateString();

                // If auto-closed on a Present session after last_absent_date, advance cutoff to that return date
                if ($latestResolved->auto_closed) {
                    $autoLogDate = FollowUpLog::query()
                        ->where('follow_up_case_id', $latestResolved->id)
                        ->where('source', 'system')
                        ->value('logged_at');
                    if (is_string($autoLogDate) && $autoLogDate > $cutoffDate) {
                        $cutoffDate = $autoLogDate;
                    }
                }
            }

            $absentDatesSinceCutoff = [];
            foreach ($timeline as $item) {
                if ($cutoffDate !== null && $item['date'] <= $cutoffDate) {
                    continue;
                }
                if ($item['status'] === AttendanceStatus::Absent) {
                    $absentDatesSinceCutoff[] = $item['date'];
                }
            }

            $absentCount = count($absentDatesSinceCutoff);
            $lastAbsentDate = $absentCount > 0 ? $absentDatesSinceCutoff[$absentCount - 1] : null;

            if ($activeCase instanceof FollowUpCase) {
                if ($absentCount > $activeCase->absent_count || ($lastAbsentDate !== null && ($activeCase->last_absent_date === null || $lastAbsentDate > $activeCase->last_absent_date->toDateString()))) {
                    $activeCase->update([
                        'absent_count' => max($activeCase->absent_count, $absentCount),
                        'last_absent_date' => $lastAbsentDate ?? $activeCase->last_absent_date,
                    ]);
                }

                continue;
            }

            if ($absentCount >= $settings['absent_followup_threshold']) {
                $createdCase = AuditContext::run("Auto-opened follow-up case (absent {$absentCount} classes >= {$settings['absent_followup_threshold']})", function () use (
                    $enrollment,
                    $offering,
                    $defaultAssigneeId,
                    $absentCount,
                    $lastAbsentDate,
                    $actor,
                    $settings,
                ): FollowUpCase {
                    $case = FollowUpCase::query()->create([
                        'student_id' => $enrollment->student_id,
                        'enrollment_id' => $enrollment->id,
                        'offering_id' => $offering->id,
                        'assigned_to' => $defaultAssigneeId !== null ? (int) $defaultAssigneeId : null,
                        'status' => FollowUpCaseStatus::Open,
                        'trigger_type' => 'auto_absent_threshold',
                        'absent_count' => $absentCount,
                        'last_absent_date' => $lastAbsentDate,
                        'next_action_date' => now()->addDay()->toDateString(),
                        'summary_note' => "Absent in {$absentCount} class(es) (threshold >= {$settings['absent_followup_threshold']}).",
                        'opened_at' => now(),
                        'opened_by' => $actor?->id,
                    ]);

                    FollowUpLog::query()->create([
                        'follow_up_case_id' => $case->id,
                        'logged_at' => $lastAbsentDate ?? now()->toDateString(),
                        'outcome_code' => FollowUpOutcomeCode::Sas,
                        'remarks' => "Case auto-opened after {$absentCount} absences recorded in attendance.",
                        'source' => 'system',
                    ]);

                    return $case;
                });

                $this->dispatcher->notifyCaseOpened($createdCase);
                $openedCount++;
            }
        }

        // Trigger reference to sessionById not needed outside loop; PHPStan check clean
        unset($sessionById);

        return [
            'opened' => $openedCount,
            'auto_closed' => $closedCount,
        ];
    }
}
