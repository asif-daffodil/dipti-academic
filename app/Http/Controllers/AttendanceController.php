<?php

namespace App\Http\Controllers;

use App\Domain\Attendance\AttendanceRegisterBuilder;
use App\Domain\Attendance\OfferingAttendanceCountersService;
use App\Domain\Attendance\SaveSessionAttendanceAction;
use App\Domain\Offerings\ClassHeaderBuilder;
use App\Domain\Offerings\OfferingRosterResolver;
use App\Enums\AttendanceStatus;
use App\Enums\EnrollmentStatus;
use App\Http\Controllers\Concerns\RespondsWithSheets;
use App\Http\Requests\SaveSessionAttendanceRequest;
use App\Http\Requests\StoreClassSessionRequest;
use App\Http\Requests\UpdateAttendanceConfigRequest;
use App\Models\ClassSession;
use App\Models\InstituteSetting;
use App\Models\Offering;
use App\Models\User;
use App\Support\AuditContext;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class AttendanceController extends Controller
{
    use RespondsWithSheets;

    public function show(
        Request $request,
        Offering $offering,
        OfferingRosterResolver $rosterResolver,
        OfferingAttendanceCountersService $countersService,
        AttendanceRegisterBuilder $registerBuilder,
        ClassHeaderBuilder $headerBuilder,
    ): Response|RedirectResponse {
        Gate::authorize('view', $offering);
        if ($offering->main_offering_id !== null) {
            return redirect()->route('attendance.show', $offering->main_offering_id);
        }

        $offering->load(['batch', 'subject', 'semester', 'teacher', 'assessmentScheme']);
        $user = $request->user();
        $settings = InstituteSetting::current()->resolvedAttendanceSettings();
        $offeringConfig = $offering->resolvedAttendanceConfig();

        $sessions = ClassSession::query()
            ->where('offering_id', $offering->id)
            ->with(['attendanceRecords'])
            ->orderByDesc('session_number')
            ->get();

        $today = now(config('app.institute_timezone'))->toDateString();
        $todaySession = $sessions->first(static fn (ClassSession $s): bool => $s->session_date->toDateString() === $today);

        $requestedSessionId = $request->integer('session');
        $selectedSession = $requestedSessionId > 0
            ? $sessions->firstWhere('id', $requestedSessionId)
            : $todaySession;

        $roster = $rosterResolver->resolve($offering);

        $selectedSessionData = null;
        if ($selectedSession instanceof ClassSession) {
            $recordsByEnrollment = $selectedSession->attendanceRecords->keyBy('enrollment_id');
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
                'session_number' => $selectedSession->session_number,
                'duration_minutes' => $selectedSession->duration_minutes,
                'topic' => $selectedSession->topic,
                'status' => $selectedSession->status->value,
                'session_credit' => $selectedSession->session_credit,
                'marked_at' => $selectedSession->marked_at?->toDateTimeString(),
                'outside_edit_window' => $outsideWindow,
                'edit_locked' => $selectedSession->isEditLockedFor($user, $settings),
                'checklist' => $checklist,
            ];
        }

        $canManage = $user?->can('create', [ClassSession::class, $offering]) ?? false;

        return Inertia::render('attendance/show', [
            'classHeader' => $headerBuilder->build($offering),
            'register' => $registerBuilder->build($offering),
            'counters' => $countersService->forOffering($offering),
            'selectedSession' => $selectedSessionData,
            'today' => $today,
            'defaultCredit' => $offeringConfig['default_session_credit'],
            'editWindowHours' => $settings['edit_window_hours'],
            'abilities' => [
                'canManage' => $canManage,
            ],
        ]);
    }

    public function export(Offering $offering, AttendanceRegisterBuilder $registerBuilder): HttpResponse
    {
        Gate::authorize('view', $offering);
        $document = $registerBuilder->document($offering, false);

        return $this->xlsxDownload($document->name, $document);
    }

    public function print(Offering $offering, AttendanceRegisterBuilder $registerBuilder): View
    {
        Gate::authorize('view', $offering);

        return $this->printPage($registerBuilder->document($offering, true));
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
            ->with('success', "Attendance is ready for {$session->session_date->format('d M Y')}. Mark the absent students and save.");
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

        return back()->with('success', "Attendance saved for {$updated->session_date->format('d M Y')}.");
    }

    public function updateConfig(
        UpdateAttendanceConfigRequest $request,
        Offering $offering,
    ): RedirectResponse {
        $data = $request->validated();

        AuditContext::run('Updated class attendance mark formula & configuration', function () use ($offering, $data): void {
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

        return back()->with('success', 'Class attendance calculation rules updated.');
    }
}
