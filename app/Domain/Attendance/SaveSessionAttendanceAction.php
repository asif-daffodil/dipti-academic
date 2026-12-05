<?php

namespace App\Domain\Attendance;

use App\Domain\FollowUp\EvaluateAttendanceFollowUpsAction;
use App\Domain\Offerings\OfferingRosterResolver;
use App\Enums\AttendanceStatus;
use App\Enums\ClassSessionStatus;
use App\Enums\EnrollmentStatus;
use App\Enums\UserRole;
use App\Models\AttendanceMonthlySubmission;
use App\Models\AttendanceRecord;
use App\Models\ClassSession;
use App\Models\InstituteSetting;
use App\Models\Offering;
use App\Models\User;
use App\Support\AuditContext;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class SaveSessionAttendanceAction
{
    public function __construct(
        private readonly OfferingRosterResolver $rosterResolver,
        private readonly AttendanceMarksCalculator $calculator,
        private readonly EvaluateAttendanceFollowUpsAction $followUpEvaluator,
    ) {}

    /**
     * Create a new class session and initialize default attendance records (Present for active/completed enrollments).
     *
     * @param  array{
     *     session_date: string,
     *     session_number?: ?int,
     *     duration_minutes?: ?int,
     *     topic?: ?string,
     *     status?: string,
     *     session_credit?: float|int
     * }  $payload
     */
    public function createSession(Offering $offering, User $actor, array $payload): ClassSession
    {
        $sessionDate = Carbon::parse($payload['session_date'])->startOfDay();
        $yearMonth = $sessionDate->format('Y-m');

        if (AttendanceMonthlySubmission::isMonthLocked($offering->id, $yearMonth)) {
            throw ValidationException::withMessages([
                'session_date' => "Attendance for {$yearMonth} has been submitted and locked for Accounts.",
            ]);
        }

        $config = $offering->resolvedAttendanceConfig();
        $sessionStatus = ClassSessionStatus::tryFrom((string) ($payload['status'] ?? ClassSessionStatus::Held->value))
            ?? ClassSessionStatus::Held;
        $sessionCredit = isset($payload['session_credit'])
            ? max(0.0, (float) $payload['session_credit'])
            : (float) $config['default_session_credit'];

        $nextNumber = isset($payload['session_number']) && (int) $payload['session_number'] > 0
            ? (int) $payload['session_number']
            : ((int) ClassSession::query()->where('offering_id', $offering->id)->max('session_number') + 1);

        $existsNumber = ClassSession::query()
            ->where('offering_id', $offering->id)
            ->where('session_number', $nextNumber)
            ->exists();

        if ($existsNumber) {
            throw ValidationException::withMessages([
                'session_number' => "Session number {$nextNumber} already exists for this offering.",
            ]);
        }

        $roster = $this->rosterResolver->resolve($offering);
        $now = now();

        $session = AuditContext::run("Created class session #{$nextNumber} ({$sessionDate->toDateString()})", function () use (
            $offering,
            $actor,
            $sessionDate,
            $nextNumber,
            $payload,
            $sessionStatus,
            $sessionCredit,
            $config,
            $roster,
            $now,
        ): ClassSession {
            return DB::transaction(function () use (
                $offering,
                $actor,
                $sessionDate,
                $nextNumber,
                $payload,
                $sessionStatus,
                $sessionCredit,
                $config,
                $roster,
                $now,
            ): ClassSession {
                $session = ClassSession::query()->create([
                    'offering_id' => $offering->id,
                    'session_date' => $sessionDate->toDateString(),
                    'session_number' => $nextNumber,
                    'duration_minutes' => (int) ($payload['duration_minutes'] ?? $config['default_duration_minutes']),
                    'topic' => isset($payload['topic']) && trim((string) $payload['topic']) !== ''
                        ? trim((string) $payload['topic'])
                        : null,
                    'status' => $sessionStatus,
                    'session_credit' => $sessionCredit,
                    'marked_at' => $now,
                    'created_by' => $actor->id,
                    'updated_by' => $actor->id,
                ]);

                foreach ($roster as $enrollment) {
                    $isInactiveStatus = in_array($enrollment->status, [EnrollmentStatus::Do, EnrollmentStatus::Bt], true);
                    $defaultStatus = ($isInactiveStatus || ! $sessionStatus->countsAsHeld())
                        ? AttendanceStatus::Absent
                        : AttendanceStatus::Present;
                    $defaultCredit = $sessionStatus->countsAsHeld()
                        ? $this->calculator->defaultCreditForStatus($defaultStatus, $sessionCredit, $config)
                        : 0.0;

                    AttendanceRecord::query()->create([
                        'class_session_id' => $session->id,
                        'enrollment_id' => $enrollment->id,
                        'status' => $defaultStatus,
                        'credit' => $defaultCredit,
                        'remarks' => $isInactiveStatus ? "Auto status: {$enrollment->status->label()}" : null,
                        'marked_by' => $actor->id,
                        'marked_at' => $now,
                    ]);
                }

                return $session;
            });
        });

        $this->followUpEvaluator->evaluateOffering($offering, $actor);

        return $session;
    }

    /**
     * Save attendance records and optional session metadata updates, enforcing monthly lock & 48h edit-window auditing.
     *
     * @param  list<array{
     *     enrollment_id: int,
     *     status: string,
     *     credit?: float|int|null,
     *     remarks?: ?string
     * }>  $entries
     * @param  array{
     *     session_date?: string,
     *     duration_minutes?: int,
     *     topic?: ?string,
     *     status?: string,
     *     session_credit?: float|int
     * }  $sessionUpdates
     */
    public function saveRecords(
        ClassSession $session,
        User $actor,
        array $entries,
        ?string $editReason = null,
        array $sessionUpdates = [],
    ): ClassSession {
        $offering = $session->offering;
        $currentMonth = $session->yearMonthKey();

        if (AttendanceMonthlySubmission::isMonthLocked($offering->id, $currentMonth)) {
            throw ValidationException::withMessages([
                'month_lock' => "Attendance for {$currentMonth} is locked after submission to Accounts.",
            ]);
        }

        if (isset($sessionUpdates['session_date'])) {
            $newMonth = Carbon::parse($sessionUpdates['session_date'])->format('Y-m');
            if ($newMonth !== $currentMonth && AttendanceMonthlySubmission::isMonthLocked($offering->id, $newMonth)) {
                throw ValidationException::withMessages([
                    'session_date' => "Target month {$newMonth} is locked after submission to Accounts.",
                ]);
            }
        }

        $settings = InstituteSetting::current()->resolvedAttendanceSettings();
        $outsideWindow = $session->isOutsideEditWindow($settings['edit_window_hours']);

        if ($outsideWindow) {
            if ($settings['lock_teacher_after_edit_window'] && $actor->role === UserRole::Teacher) {
                throw new AuthorizationException('Edit window has expired for this session; coordinator or Academic Section approval is required.');
            }

            if ($editReason === null || trim($editReason) === '') {
                throw ValidationException::withMessages([
                    'edit_reason' => "An explicit audit reason is required when editing attendance past the {$settings['edit_window_hours']}-hour edit window.",
                ]);
            }
        }

        $roster = $this->rosterResolver->resolve($offering)->keyBy('id');
        $offeringConfig = $offering->resolvedAttendanceConfig();

        $nextSessionStatus = isset($sessionUpdates['status'])
            ? (ClassSessionStatus::tryFrom($sessionUpdates['status']) ?? $session->status)
            : $session->status;
        $nextSessionCredit = isset($sessionUpdates['session_credit'])
            ? max(0.0, (float) $sessionUpdates['session_credit'])
            : $session->session_credit;

        $validationErrors = [];
        $prepared = [];

        foreach ($entries as $idx => $entry) {
            $enrollmentId = (int) $entry['enrollment_id'];
            if (! $roster->has($enrollmentId)) {
                $validationErrors["entries.{$idx}.enrollment_id"] = "Enrollment [{$enrollmentId}] is not in this offering's roster.";

                continue;
            }

            $status = AttendanceStatus::tryFrom((string) $entry['status']);
            if ($status === null) {
                $validationErrors["entries.{$idx}.status"] = "Unsupported attendance status [{$entry['status']}].";

                continue;
            }

            if (! $nextSessionStatus->countsAsHeld()) {
                $credit = 0.0;
            } elseif (isset($entry['credit'])) {
                $credit = max(0.0, (float) $entry['credit']);
                if ($credit > $nextSessionCredit) {
                    $validationErrors["entries.{$idx}.credit"] = "Credit ({$credit}) cannot exceed session credit ({$nextSessionCredit}).";

                    continue;
                }
            } else {
                $credit = $this->calculator->defaultCreditForStatus($status, $nextSessionCredit, $offeringConfig);
            }

            $remarks = isset($entry['remarks']) && trim((string) $entry['remarks']) !== ''
                ? trim((string) $entry['remarks'])
                : null;

            $prepared[] = [
                'enrollment_id' => $enrollmentId,
                'status' => $status,
                'credit' => round($credit, 2),
                'remarks' => $remarks,
            ];
        }

        if ($validationErrors !== []) {
            throw ValidationException::withMessages($validationErrors);
        }

        $trimmedReason = $editReason !== null ? trim($editReason) : '';
        $auditReason = $outsideWindow
            ? "[Post-window edit] {$trimmedReason}"
            : ($trimmedReason !== '' ? $trimmedReason : "Updated attendance for session #{$session->session_number}");

        $now = now();

        $savedSession = AuditContext::run($auditReason, function () use (
            $session,
            $actor,
            $prepared,
            $sessionUpdates,
            $nextSessionStatus,
            $nextSessionCredit,
            $now,
        ): ClassSession {
            return DB::transaction(function () use (
                $session,
                $actor,
                $prepared,
                $sessionUpdates,
                $nextSessionStatus,
                $nextSessionCredit,
                $now,
            ): ClassSession {
                $session->update([
                    'session_date' => $sessionUpdates['session_date'] ?? $session->session_date->toDateString(),
                    'duration_minutes' => $sessionUpdates['duration_minutes'] ?? $session->duration_minutes,
                    'topic' => array_key_exists('topic', $sessionUpdates)
                        ? (trim((string) ($sessionUpdates['topic'] ?? '')) !== '' ? trim((string) $sessionUpdates['topic']) : null)
                        : $session->topic,
                    'status' => $nextSessionStatus,
                    'session_credit' => $nextSessionCredit,
                    'marked_at' => $session->marked_at ?? $now,
                    'updated_by' => $actor->id,
                ]);

                foreach ($prepared as $row) {
                    AttendanceRecord::query()->updateOrCreate(
                        [
                            'class_session_id' => $session->id,
                            'enrollment_id' => $row['enrollment_id'],
                        ],
                        [
                            'status' => $row['status'],
                            'credit' => $row['credit'],
                            'remarks' => $row['remarks'],
                            'marked_by' => $actor->id,
                            'marked_at' => $now,
                        ],
                    );
                }

                return $session->fresh(['attendanceRecords']) ?? $session;
            });
        });

        $this->followUpEvaluator->evaluateOffering($offering, $actor);

        return $savedSession;
    }
}
