<?php

namespace App\Http\Controllers;

use App\Domain\Marks\SaveOfferingMarksAction;
use App\Domain\Marks\SyncOfferingAttendanceAction;
use App\Domain\Marks\TransitionOfferingMarksAction;
use App\Domain\Offerings\OfferingRosterResolver;
use App\Enums\MarksWorkflowStatus;
use App\Enums\UserRole;
use App\Http\Requests\SaveOfferingMarksRequest;
use App\Http\Requests\TransitionOfferingMarksRequest;
use App\Models\AssessmentMark;
use App\Models\Offering;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class OfferingMarksController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', Offering::class);

        $user = $request->user();
        $query = Offering::query()
            ->with(['batch', 'subject', 'semester', 'teacher', 'assessmentScheme'])
            ->latest('id');

        if ($user instanceof User && $user->role === UserRole::Teacher) {
            $query->forTeacher($user);
        }

        $offerings = $query->get()->map(static fn (Offering $o): array => [
            'id' => $o->id,
            'batch_label' => $o->batch->label,
            'subject_code' => $o->subject->code,
            'subject_name' => $o->subject->name,
            'semester_name' => $o->semester->name,
            'assessment_type' => $o->assessment_type->value,
            'assessment_type_label' => $o->assessment_type->label(),
            'shift_label' => $o->shift->label(),
            'teacher_name' => $o->teacher_id !== null ? $o->teacher->name : 'Unassigned',
            'workflow_status' => $o->marks_workflow_status->value,
            'workflow_label' => $o->marks_workflow_status->label(),
            'workflow_comment' => $o->workflow_comment,
        ])->all();

        return Inertia::render('marks/index', [
            'offerings' => $offerings,
        ]);
    }

    public function edit(
        Request $request,
        Offering $offering,
        OfferingRosterResolver $rosterResolver,
    ): Response {
        Gate::authorize('view', $offering);

        $offering->load(['batch', 'subject', 'semester', 'teacher', 'assessmentScheme', 'workflowLogs.actor']);
        $scheme = $offering->resolveEffectiveScheme();
        $user = $request->user();

        $roster = $rosterResolver->resolve($offering);
        $marksByEnrollment = AssessmentMark::query()
            ->where('offering_id', $offering->id)
            ->get()
            ->keyBy('enrollment_id');

        $rows = [];
        foreach ($roster as $enrollment) {
            $mark = $marksByEnrollment->has($enrollment->id) ? $marksByEnrollment->get($enrollment->id) : null;
            $rows[] = [
                'enrollment_id' => $enrollment->id,
                'student_id' => $enrollment->student_id,
                'student_code' => $enrollment->student->student_code,
                'student_name' => $enrollment->student->name,
                'enrollment_status' => $enrollment->status->value,
                'component_scores' => $mark instanceof AssessmentMark ? $mark->component_scores : new \stdClass,
                'status_code' => $mark instanceof AssessmentMark ? $mark->status_code : null,
                'attendance_auto_score' => $mark instanceof AssessmentMark ? $mark->attendance_auto_score : null,
                'attendance_override_reason' => $mark instanceof AssessmentMark ? $mark->attendance_override_reason : null,
                'computed_result' => $mark instanceof AssessmentMark ? $mark->computed_result : null,
                'total_score' => $mark instanceof AssessmentMark ? $mark->total_score : null,
                'grade' => $mark instanceof AssessmentMark ? $mark->grade : null,
                'passed' => $mark instanceof AssessmentMark ? $mark->passed : null,
            ];
        }

        $components = [];
        $hasAttendanceComponent = false;
        if ($scheme !== null) {
            foreach (($scheme->definition['components'] ?? []) as $key => $comp) {
                $label = (string) ($comp['label'] ?? $key);
                $isAtt = str_contains(strtolower($label), 'attendance');
                if ($isAtt) {
                    $hasAttendanceComponent = true;
                }
                $components[] = [
                    'key' => (string) $key,
                    'label' => $label,
                    'max' => (float) ($comp['max'] ?? 0),
                    'group' => (string) ($comp['group'] ?? ''),
                    'is_attendance' => $isAtt,
                ];
            }
        }

        $specialStatuses = array_keys($scheme?->definition['special_statuses'] ?? []);
        $status = $offering->marks_workflow_status;

        $abilities = [
            'canEdit' => $status === MarksWorkflowStatus::Draft && ($user?->can('enterMarks', $offering) ?? false),
            'canSubmit' => $status === MarksWorkflowStatus::Draft && ($user?->can('submitMarks', $offering) ?? false),
            'canVerify' => $status === MarksWorkflowStatus::Submitted && ($user?->can('verifyMarks', $offering) ?? false),
            'canApprove' => $status === MarksWorkflowStatus::Verified && ($user?->can('approveMarks', $offering) ?? false),
            'canLock' => $status === MarksWorkflowStatus::Approved && ($user?->can('lockMarks', $offering) ?? false),
            'canReturn' => in_array($status, [MarksWorkflowStatus::Submitted, MarksWorkflowStatus::Verified, MarksWorkflowStatus::Approved], true)
                && ($user?->can('returnMarks', $offering) ?? false),
            'canUnlock' => $status === MarksWorkflowStatus::Locked && ($user?->can('unlock', $offering) ?? false),
            'canExportTabulation' => $user?->can('exportTabulation', $offering) ?? false,
        ];

        return Inertia::render('marks/edit', [
            'offering' => [
                'id' => $offering->id,
                'batch_label' => $offering->batch->label,
                'subject_name' => $offering->subject->name,
                'subject_code' => $offering->subject->code,
                'semester_name' => $offering->semester->name,
                'assessment_type_label' => $offering->assessment_type->label(),
                'teacher_name' => $offering->teacher_id !== null ? $offering->teacher->name : 'Unassigned',
                'workflow_status' => $status->value,
                'workflow_label' => $status->label(),
                'workflow_comment' => $offering->workflow_comment,
                'scheme_name' => $scheme !== null ? $scheme->name : 'Unassigned',
            ],
            'components' => $components,
            'specialStatuses' => $specialStatuses,
            'hasAttendanceComponent' => $hasAttendanceComponent,
            'rows' => $rows,
            'workflowLogs' => $offering->workflowLogs->map(static fn ($log): array => [
                'id' => $log->id,
                'action' => $log->action,
                'from_status' => $log->from_status,
                'to_status' => $log->to_status,
                'comment' => $log->comment,
                'actor_name' => $log->acted_by !== null ? $log->actor->name : 'System',
                'created_at' => $log->created_at?->toDateTimeString(),
            ])->all(),
            'abilities' => $abilities,
        ]);
    }

    public function save(
        SaveOfferingMarksRequest $request,
        Offering $offering,
        SaveOfferingMarksAction $action,
    ): JsonResponse|RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();
        $data = $request->validated();

        $saved = $action->execute(
            $offering,
            $actor,
            $data['entries'],
            $data['audit_reason'] ?? null,
        );

        $computed = array_map(static fn (AssessmentMark $mark): array => [
            'enrollment_id' => $mark->enrollment_id,
            'component_scores' => $mark->component_scores,
            'status_code' => $mark->status_code,
            'attendance_auto_score' => $mark->attendance_auto_score,
            'attendance_override_reason' => $mark->attendance_override_reason,
            'computed_result' => $mark->computed_result,
            'total_score' => $mark->total_score,
            'grade' => $mark->grade,
            'passed' => $mark->passed,
        ], $saved);

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json([
                'saved_at' => now()->toIso8601String(),
                'marks' => $computed,
            ]);
        }

        return back()->with('success', 'Marks saved successfully.');
    }

    public function syncAttendance(
        Request $request,
        Offering $offering,
        SyncOfferingAttendanceAction $action,
    ): RedirectResponse|JsonResponse {
        Gate::authorize('enterMarks', $offering);
        /** @var User $actor */
        $actor = $request->user();

        $summary = $action->execute($offering, $actor, $request->boolean('overwrite_manual'));

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json($summary);
        }

        return back()->with('success', "Attendance provider sync finished ({$summary['synced_count']} rows updated).");
    }

    public function transition(
        TransitionOfferingMarksRequest $request,
        Offering $offering,
        TransitionOfferingMarksAction $action,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();
        $data = $request->validated();

        $action->execute(
            $offering,
            $actor,
            (string) $data['action'],
            $data['comment'] ?? null,
        );

        return back()->with('success', 'Marks workflow transitioned successfully.');
    }
}
