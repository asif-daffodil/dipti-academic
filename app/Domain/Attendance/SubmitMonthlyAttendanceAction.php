<?php

namespace App\Domain\Attendance;

use App\Enums\ClassSessionStatus;
use App\Enums\MonthlySubmissionStatus;
use App\Models\AttendanceMonthlySubmission;
use App\Models\ClassSession;
use App\Models\InstituteSetting;
use App\Models\Offering;
use App\Models\User;
use App\Support\AuditContext;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class SubmitMonthlyAttendanceAction
{
    public function __construct(
        private readonly OfferingAttendanceCountersService $countersService,
    ) {}

    /**
     * Submit and lock an offering's attendance month (YYYY-MM) to Accounts, flagging submissions after the 10th.
     */
    public function submit(
        Offering $offering,
        string $yearMonth,
        User $actor,
        ?string $notes = null,
        ?CarbonInterface $submittedAt = null,
    ): AttendanceMonthlySubmission {
        if (preg_match('/^\d{4}-\d{2}$/', $yearMonth) !== 1) {
            throw ValidationException::withMessages([
                'year_month' => 'Year-month must use YYYY-MM format.',
            ]);
        }

        $existing = AttendanceMonthlySubmission::query()
            ->where('offering_id', $offering->id)
            ->where('year_month', $yearMonth)
            ->first();

        if ($existing instanceof AttendanceMonthlySubmission && $existing->is_locked) {
            throw ValidationException::withMessages([
                'year_month' => "Attendance for {$yearMonth} is already submitted and locked.",
            ]);
        }

        $settings = InstituteSetting::current()->resolvedAttendanceSettings();
        $dueDay = $settings['accounts_submission_due_day'];
        $deadlineMode = $settings['accounts_deadline_mode'];
        $dueDate = AttendanceMonthlySubmission::computeDueDate($yearMonth, $dueDay, $deadlineMode);

        $effectiveTime = ($submittedAt ?? now())->copy();
        $deadlineEnd = $dueDate->copy()->endOfDay();
        $isLate = $effectiveTime->gt($deadlineEnd);
        $daysLate = $isLate ? (int) $dueDate->copy()->startOfDay()->diffInDays($effectiveTime->copy()->startOfDay()) : 0;

        $monthStart = "{$yearMonth}-01";
        $monthEnd = date('Y-m-t', (int) strtotime($monthStart));

        $sessions = ClassSession::query()
            ->where('offering_id', $offering->id)
            ->whereBetween('session_date', [$monthStart, $monthEnd])
            ->get();

        $heldSessions = $sessions->filter(static fn (ClassSession $s): bool => $s->status->countsAsHeld());
        $heldCount = $heldSessions->count();
        $heldCredit = round((float) $heldSessions->sum('session_credit'), 2);
        $cancelledCount = $sessions->where('status', ClassSessionStatus::Cancelled)->count();
        $counters = $this->countersService->forOffering($offering);

        $summaryPayload = [
            'year_month' => $yearMonth,
            'sessions_total' => $sessions->count(),
            'held_sessions_count' => $heldCount,
            'cancelled_sessions_count' => $cancelledCount,
            'held_credit_total' => $heldCredit,
            'counters' => $counters,
        ];

        $auditReason = $isLate
            ? "Submitted {$yearMonth} monthly attendance to Accounts (LATE by {$daysLate} day(s))"
            : "Submitted {$yearMonth} monthly attendance to Accounts (on time)";

        return AuditContext::run($auditReason, function () use (
            $offering,
            $yearMonth,
            $dueDate,
            $isLate,
            $daysLate,
            $actor,
            $effectiveTime,
            $notes,
            $summaryPayload,
        ): AttendanceMonthlySubmission {
            return DB::transaction(function () use (
                $offering,
                $yearMonth,
                $dueDate,
                $isLate,
                $daysLate,
                $actor,
                $effectiveTime,
                $notes,
                $summaryPayload,
            ): AttendanceMonthlySubmission {
                return AttendanceMonthlySubmission::query()->updateOrCreate(
                    [
                        'offering_id' => $offering->id,
                        'year_month' => $yearMonth,
                    ],
                    [
                        'due_date' => $dueDate->toDateString(),
                        'status' => MonthlySubmissionStatus::Submitted,
                        'is_locked' => true,
                        'is_late' => $isLate,
                        'days_late' => $daysLate,
                        'submitted_by' => $actor->id,
                        'submitted_at' => $effectiveTime,
                        'notes' => $notes !== null && trim($notes) !== '' ? trim($notes) : null,
                        'summary_payload' => $summaryPayload,
                    ],
                );
            });
        });
    }

    public function unlock(
        AttendanceMonthlySubmission $submission,
        User $actor,
        string $reason,
    ): AttendanceMonthlySubmission {
        $trimmedReason = trim($reason);
        if ($trimmedReason === '') {
            throw ValidationException::withMessages([
                'unlock_reason' => 'An explicit reason is required to unlock a submitted month.',
            ]);
        }

        if (! $submission->is_locked) {
            throw ValidationException::withMessages([
                'status' => 'This monthly attendance submission is already unlocked.',
            ]);
        }

        AuditContext::run("[unlock monthly attendance {$submission->year_month}] {$trimmedReason}", function () use ($submission, $actor, $trimmedReason): void {
            $submission->update([
                'status' => MonthlySubmissionStatus::Open,
                'is_locked' => false,
                'unlocked_by' => $actor->id,
                'unlocked_at' => now(),
                'unlock_reason' => $trimmedReason,
            ]);
        });

        return $submission->fresh() ?? $submission;
    }
}
