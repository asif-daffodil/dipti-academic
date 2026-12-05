<?php

namespace App\Http\Controllers;

use App\Domain\Attendance\AttendanceMarksCalculator;
use App\Domain\Attendance\OfferingAttendanceCountersService;
use App\Domain\Attendance\SaveSessionAttendanceAction;
use App\Domain\Attendance\SubmitMonthlyAttendanceAction;
use App\Domain\Offerings\OfferingRosterResolver;
use App\Enums\AttendanceStatus;
use App\Enums\EnrollmentStatus;
use App\Enums\MonthlySubmissionStatus;
use App\Enums\UserRole;
use App\Http\Requests\SaveSessionAttendanceRequest;
use App\Http\Requests\StoreClassSessionRequest;
use App\Http\Requests\SubmitMonthlyAttendanceRequest;
use App\Http\Requests\UnlockMonthlyAttendanceRequest;
use App\Http\Requests\UpdateAttendanceConfigRequest;
use App\Models\AttendanceMonthlySubmission;
use App\Models\ClassSession;
use App\Models\InstituteSetting;
use App\Models\Offering;
use App\Models\User;
use App\Support\AuditContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class AttendanceController extends Controller
{
    public function index(
        Request $request,
        OfferingAttendanceCountersService $countersService,
    ): Response {
        Gate::authorize('viewAny', ClassSession::class);

        $user = $request->user();
        $today = now()->toDateString();
        $settings = InstituteSetting::current()->resolvedAttendanceSettings();

        $query = Offering::query()
            ->with(['batch', 'subject', 'semester', 'teacher', 'classSessions', 'attendanceMonthlySubmissions'])
            ->latest('id');

        if ($user instanceof User && $user->role === UserRole::Teacher) {
            $query->forTeacher($user);
        }

        $offerings = $query->get()->map(function (Offering $offering) use ($countersService, $today, $settings): array {
            $sessions = $offering->classSessions;
            $todaySession = $sessions->first(static fn (ClassSession $s): bool => $s->session_date->toDateString() === $today);
            $heldSessions = $sessions->filter(static fn (ClassSession $s): bool => $s->status->countsAsHeld());
            $counters = $countersService->forOffering($offering);

            $latestSubmission = $offering->attendanceMonthlySubmissions
                ->sortByDesc('year_month')
                ->first();

            $openMonthsLate = 0;
            $distinctMonths = $sessions->toBase()->map(static fn (ClassSession $s): string => $s->yearMonthKey())->unique();
            $submittedMap = $offering->attendanceMonthlySubmissions->keyBy('year_month');
            foreach ($distinctMonths as $ym) {
                $sub = $submittedMap->get($ym);
                $dueDate = AttendanceMonthlySubmission::computeDueDate($ym, $settings['accounts_submission_due_day'], $settings['accounts_deadline_mode']);
                if (($sub === null || ! $sub->is_locked) && now()->gt($dueDate->copy()->endOfDay())) {
                    $openMonthsLate++;
                }
            }

            return [
                'id' => $offering->id,
                'batch_label' => $offering->batch->label,
                'subject_code' => $offering->subject->code,
                'subject_name' => $offering->subject->name,
                'semester_name' => $offering->semester->name,
                'shift_label' => $offering->shift->label(),
                'teacher_name' => $offering->teacher_id !== null ? $offering->teacher->name : 'Unassigned',
                'sessions_count' => $sessions->count(),
                'held_sessions_count' => $heldSessions->count(),
                'held_credit_total' => round((float) $heldSessions->sum('session_credit'), 2),
                'today_session_id' => $todaySession?->id,
                'counters' => $counters,
                'latest_submission' => $latestSubmission instanceof AttendanceMonthlySubmission ? [
                    'year_month' => $latestSubmission->year_month,
                    'status' => $latestSubmission->status->value,
                    'is_locked' => $latestSubmission->is_locked,
                    'is_late' => $latestSubmission->is_late,
                    'days_late' => $latestSubmission->days_late,
                ] : null,
                'overdue_months_count' => $openMonthsLate,
            ];
        })->all();

        $recentSubmissions = AttendanceMonthlySubmission::query()
            ->with(['offering.batch', 'offering.subject', 'offering.teacher', 'submittedBy:id,name'])
            ->when(
                $user instanceof User && $user->role === UserRole::Teacher,
                static fn ($q) => $q->whereHas('offering', static fn ($oq) => $oq->where('teacher_id', $user->id)),
            )
            ->latest('id')
            ->limit(25)
            ->get()
            ->map(static fn (AttendanceMonthlySubmission $sub): array => [
                'id' => $sub->id,
                'offering_id' => $sub->offering_id,
                'offering_label' => $sub->offering->batch->label.' — '.$sub->offering->subject->name,
                'teacher_name' => $sub->offering->teacher_id !== null ? $sub->offering->teacher->name : 'Unassigned',
                'year_month' => $sub->year_month,
                'due_date' => $sub->due_date->toDateString(),
                'status' => $sub->status->value,
                'is_locked' => $sub->is_locked,
                'is_late' => $sub->is_late,
                'days_late' => $sub->days_late,
                'submitted_by' => $sub->submittedBy?->name,
                'submitted_at' => $sub->submitted_at?->toDateTimeString(),
            ])
            ->all();

        return Inertia::render('attendance/index', [
            'offerings' => $offerings,
            'recentSubmissions' => $recentSubmissions,
            'attendanceSettings' => $settings,
        ]);
    }

    public function show(
        Request $request,
        Offering $offering,
        OfferingRosterResolver $rosterResolver,
        OfferingAttendanceCountersService $countersService,
        AttendanceMarksCalculator $calculator,
    ): Response {
        Gate::authorize('view', $offering);

        $offering->load(['batch', 'subject', 'semester', 'teacher', 'assessmentScheme']);
        $user = $request->user();
        $settings = InstituteSetting::current()->resolvedAttendanceSettings();
        $offeringConfig = $offering->resolvedAttendanceConfig();

        $sessions = ClassSession::query()
            ->where('offering_id', $offering->id)
            ->with(['attendanceRecords'])
            ->orderByDesc('session_number')
            ->get();

        $submissions = AttendanceMonthlySubmission::query()
            ->where('offering_id', $offering->id)
            ->with(['submittedBy:id,name', 'unlockedBy:id,name'])
            ->get()
            ->keyBy('year_month');

        $today = now()->toDateString();
        $todaySession = $sessions->first(static fn (ClassSession $s): bool => $s->session_date->toDateString() === $today);

        $requestedSessionId = $request->integer('session');
        $selectedSession = $requestedSessionId > 0
            ? $sessions->firstWhere('id', $requestedSessionId)
            : ($todaySession ?? $sessions->first());

        $sessionSummaries = $sessions->map(function (ClassSession $s) use ($submissions, $settings): array {
            $ym = $s->yearMonthKey();
            $sub = $submissions->get($ym);
            $monthLocked = $sub instanceof AttendanceMonthlySubmission && $sub->is_locked;
            $records = $s->attendanceRecords;

            return [
                'id' => $s->id,
                'session_date' => $s->session_date->toDateString(),
                'year_month' => $ym,
                'session_number' => $s->session_number,
                'duration_minutes' => $s->duration_minutes,
                'topic' => $s->topic,
                'status' => $s->status->value,
                'status_label' => $s->status->label(),
                'counts_as_held' => $s->status->countsAsHeld(),
                'session_credit' => $s->session_credit,
                'marked_at' => $s->marked_at?->toDateTimeString(),
                'outside_edit_window' => $s->isOutsideEditWindow($settings['edit_window_hours']),
                'month_locked' => $monthLocked,
                'present_count' => $records->where('status', AttendanceStatus::Present)->count(),
                'absent_count' => $records->where('status', AttendanceStatus::Absent)->count(),
                'late_count' => $records->where('status', AttendanceStatus::Late)->count(),
                'excused_count' => $records->where('status', AttendanceStatus::Excused)->count(),
            ];
        })->all();

        $roster = $rosterResolver->resolve($offering);
        $marksBreakdown = $calculator->calculateForOffering($offering);
        $componentMax = $calculator->resolveAttendanceComponentMax($offering);

        $selectedSessionData = null;
        if ($selectedSession instanceof ClassSession) {
            $recordsByEnrollment = $selectedSession->attendanceRecords->keyBy('enrollment_id');
            $sessionSubmission = $submissions->get($selectedSession->yearMonthKey());
            $monthLocked = $sessionSubmission !== null && $sessionSubmission->is_locked;
            $outsideWindow = $selectedSession->isOutsideEditWindow($settings['edit_window_hours']);

            $checklist = $roster->map(function ($enrollment) use ($recordsByEnrollment, $selectedSession, $offeringConfig): array {
                $record = $recordsByEnrollment->get($enrollment->id);
                $isInactive = in_array($enrollment->status, [EnrollmentStatus::Do, EnrollmentStatus::Bt], true);
                $defaultStatus = ($isInactive || ! $selectedSession->status->countsAsHeld())
                    ? AttendanceStatus::Absent
                    : AttendanceStatus::Present;
                $status = $record !== null ? $record->status : $defaultStatus;
                $credit = $record !== null
                    ? $record->credit
                    : ($selectedSession->status->countsAsHeld()
                        ? match ($status) {
                            AttendanceStatus::Absent => 0.0,
                            default => $selectedSession->session_credit,
                        }
                        : 0.0);

                return [
                    'enrollment_id' => $enrollment->id,
                    'student_id' => $enrollment->student_id,
                    'student_code' => $enrollment->student->student_code,
                    'student_name' => $enrollment->student->name,
                    'enrollment_status' => $enrollment->status->value,
                    'enrollment_status_label' => $enrollment->status->label(),
                    'status' => $status->value,
                    'credit' => $credit,
                    'remarks' => $record !== null ? ($record->remarks ?? '') : '',
                    'late_credit_default' => round($selectedSession->session_credit * $offeringConfig['late_credit_factor'], 2),
                    'excused_credit_default' => round($selectedSession->session_credit * $offeringConfig['excused_credit_factor'], 2),
                ];
            })->all();

            $selectedSessionData = [
                'id' => $selectedSession->id,
                'session_date' => $selectedSession->session_date->toDateString(),
                'year_month' => $selectedSession->yearMonthKey(),
                'session_number' => $selectedSession->session_number,
                'duration_minutes' => $selectedSession->duration_minutes,
                'topic' => $selectedSession->topic,
                'status' => $selectedSession->status->value,
                'session_credit' => $selectedSession->session_credit,
                'marked_at' => $selectedSession->marked_at?->toDateTimeString(),
                'outside_edit_window' => $outsideWindow,
                'month_locked' => $monthLocked,
                'checklist' => $checklist,
            ];
        }

        $studentSummaries = $roster->map(static function ($enrollment) use ($marksBreakdown): array {
            $calc = $marksBreakdown[$enrollment->id] ?? null;

            return [
                'enrollment_id' => $enrollment->id,
                'student_code' => $enrollment->student->student_code,
                'student_name' => $enrollment->student->name,
                'enrollment_status' => $enrollment->status->label(),
                'attended_credit' => $calc['attended_credit'] ?? 0.0,
                'held_credit' => $calc['held_credit'] ?? 0.0,
                'percentage' => $calc['percentage'] ?? 0.0,
                'projected_score' => $calc['score'] ?? 0.0,
            ];
        })->all();

        $allMonths = $sessions->toBase()->map(static fn (ClassSession $s): string => $s->yearMonthKey())
            ->merge($submissions->keys())
            ->push(now()->format('Y-m'))
            ->unique()
            ->sortDesc()
            ->values();

        $monthlyRows = $allMonths->map(function (string $ym) use ($submissions, $sessions, $settings): array {
            $sub = $submissions->get($ym);
            $dueDate = $sub instanceof AttendanceMonthlySubmission
                ? $sub->due_date
                : AttendanceMonthlySubmission::computeDueDate($ym, $settings['accounts_submission_due_day'], $settings['accounts_deadline_mode']);
            $monthSessions = $sessions->filter(static fn (ClassSession $s): bool => $s->yearMonthKey() === $ym);
            $heldMonthSessions = $monthSessions->filter(static fn (ClassSession $s): bool => $s->status->countsAsHeld());
            $isLocked = $sub instanceof AttendanceMonthlySubmission && $sub->is_locked;
            $isOverdue = ! $isLocked && now()->gt($dueDate->copy()->endOfDay());

            return [
                'id' => $sub?->id,
                'year_month' => $ym,
                'due_date' => $dueDate->toDateString(),
                'status' => $sub !== null ? $sub->status->value : MonthlySubmissionStatus::Open->value,
                'is_locked' => $isLocked,
                'is_late' => $sub !== null && $sub->is_late,
                'days_late' => $sub !== null ? $sub->days_late : 0,
                'is_overdue' => $isOverdue,
                'sessions_count' => $monthSessions->count(),
                'held_credit_total' => round((float) $heldMonthSessions->sum('session_credit'), 2),
                'submitted_by' => $sub?->submittedBy?->name,
                'submitted_at' => $sub?->submitted_at?->toDateTimeString(),
                'unlock_reason' => $sub?->unlock_reason,
            ];
        })->all();

        $canManage = $user?->can('create', [ClassSession::class, $offering]) ?? false;
        $canSubmitMonthly = $user?->can('submit', [AttendanceMonthlySubmission::class, $offering]) ?? false;
        $canUnlockMonthly = $user instanceof User && $user->hasRole(UserRole::SuperAdmin, UserRole::AcademicSection);

        return Inertia::render('attendance/show', [
            'offering' => [
                'id' => $offering->id,
                'batch_label' => $offering->batch->label,
                'subject_code' => $offering->subject->code,
                'subject_name' => $offering->subject->name,
                'semester_name' => $offering->semester->name,
                'shift_label' => $offering->shift->label(),
                'schedule' => $offering->schedule,
                'teacher_name' => $offering->teacher_id !== null ? $offering->teacher->name : 'Unassigned',
                'component_max' => $componentMax,
                'has_marks_component' => $componentMax !== null && $componentMax > 0,
            ],
            'counters' => $countersService->forOffering($offering),
            'sessions' => $sessionSummaries,
            'selectedSession' => $selectedSessionData,
            'todaySessionId' => $todaySession?->id,
            'studentSummaries' => $studentSummaries,
            'monthlySubmissions' => $monthlyRows,
            'attendanceConfig' => $offeringConfig,
            'editWindowSettings' => [
                'edit_window_hours' => $settings['edit_window_hours'],
                'lock_teacher_after_edit_window' => $settings['lock_teacher_after_edit_window'],
                'accounts_submission_due_day' => $settings['accounts_submission_due_day'],
            ],
            'abilities' => [
                'canManage' => $canManage,
                'canSubmitMonthly' => $canSubmitMonthly,
                'canUnlockMonthly' => $canUnlockMonthly,
                'isTeacher' => $user instanceof User && $user->role === UserRole::Teacher,
            ],
        ]);
    }

    public function storeSession(
        StoreClassSessionRequest $request,
        Offering $offering,
        SaveSessionAttendanceAction $action,
    ): RedirectResponse|JsonResponse {
        /** @var User $actor */
        $actor = $request->user();
        /** @var array{session_date: string, session_number?: ?int, duration_minutes?: ?int, topic?: ?string, status?: string, session_credit?: float|int} $payload */
        $payload = $request->validated();
        $session = $action->createSession($offering, $actor, $payload);

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json([
                'session_id' => $session->id,
                'session_number' => $session->session_number,
                'session_date' => $session->session_date->toDateString(),
            ], 201);
        }

        return redirect()
            ->route('attendance.show', ['offering' => $offering->id, 'session' => $session->id])
            ->with('success', "Class session #{$session->session_number} ready for attendance.");
    }

    public function saveAttendance(
        SaveSessionAttendanceRequest $request,
        ClassSession $session,
        SaveSessionAttendanceAction $action,
    ): RedirectResponse|JsonResponse {
        /** @var User $actor */
        $actor = $request->user();
        $data = $request->validated();

        $updated = $action->saveRecords(
            $session,
            $actor,
            $data['entries'],
            $data['edit_reason'] ?? null,
            $data['session'] ?? [],
        );

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json([
                'saved_at' => now()->toIso8601String(),
                'session_id' => $updated->id,
                'records_count' => $updated->attendanceRecords->count(),
            ]);
        }

        return back()->with('success', "Attendance saved for session #{$updated->session_number}.");
    }

    public function updateConfig(
        UpdateAttendanceConfigRequest $request,
        Offering $offering,
    ): RedirectResponse {
        $data = $request->validated();

        AuditContext::run('Updated offering attendance mark formula & configuration', function () use ($offering, $data): void {
            $offering->update([
                'attendance_config' => [
                    'formula' => (string) $data['formula'],
                    'target_held_credit' => isset($data['target_held_credit'])
                        ? (float) $data['target_held_credit']
                        : null,
                    'round_precision' => (int) $data['round_precision'],
                    'round_mode' => (string) $data['round_mode'],
                    'default_session_credit' => (float) $data['default_session_credit'],
                    'default_duration_minutes' => (int) $data['default_duration_minutes'],
                    'late_credit_factor' => (float) $data['late_credit_factor'],
                    'excused_credit_factor' => (float) $data['excused_credit_factor'],
                ],
            ]);
        });

        return back()->with('success', 'Offering attendance calculation rules updated.');
    }

    public function submitMonthly(
        SubmitMonthlyAttendanceRequest $request,
        Offering $offering,
        SubmitMonthlyAttendanceAction $action,
    ): RedirectResponse|JsonResponse {
        /** @var User $actor */
        $actor = $request->user();
        $data = $request->validated();

        $submission = $action->submit(
            $offering,
            (string) $data['year_month'],
            $actor,
            $data['notes'] ?? null,
        );

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json([
                'id' => $submission->id,
                'year_month' => $submission->year_month,
                'is_locked' => $submission->is_locked,
                'is_late' => $submission->is_late,
                'days_late' => $submission->days_late,
            ]);
        }

        $latenessNote = $submission->is_late
            ? " (Submitted LATE by {$submission->days_late} day(s) after the {$submission->due_date->format('jS')})"
            : ' (On time)';

        return back()->with('success', "Attendance for {$submission->year_month} submitted and locked for Accounts{$latenessNote}.");
    }

    public function unlockMonthly(
        UnlockMonthlyAttendanceRequest $request,
        AttendanceMonthlySubmission $submission,
        SubmitMonthlyAttendanceAction $action,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();
        $action->unlock($submission, $actor, (string) $request->validated('unlock_reason'));

        return back()->with('success', "Monthly submission {$submission->year_month} unlocked.");
    }
}
