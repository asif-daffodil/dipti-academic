<?php

namespace App\Http\Controllers;

use App\Domain\Activities\ActivityComponentMapperService;
use App\Domain\Activities\ManageClassActivityAction;
use App\Domain\Activities\SaveActivitySubmissionsAction;
use App\Domain\Offerings\OfferingRosterResolver;
use App\Enums\ActivitySubmissionStatus;
use App\Enums\ActivityType;
use App\Enums\MarksWorkflowStatus;
use App\Enums\UserRole;
use App\Http\Requests\BulkNotSubmittedRequest;
use App\Http\Requests\MapActivityComponentsRequest;
use App\Http\Requests\SaveActivitySubmissionsRequest;
use App\Http\Requests\StoreClassActivityRequest;
use App\Http\Requests\UpdateClassActivityRequest;
use App\Models\ActivitySubmission;
use App\Models\ClassActivity;
use App\Models\InstituteSetting;
use App\Models\Offering;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class ClassActivityController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', ClassActivity::class);

        $user = $request->user();
        $query = Offering::query()
            ->main()
            ->with(['batch:id,label,batch_number', 'subject:id,code,name', 'semester:id,name', 'teacher:id,name', 'assessmentScheme:id,code,name'])
            ->withCount(['classActivities'])
            ->latest('id');

        if ($user instanceof User && $user->role === UserRole::Teacher) {
            $query->forTeacher($user);
        }

        $offeringsList = $query->get();
        $offeringIds = $offeringsList->pluck('id')->all();

        $submissionStats = $offeringIds !== []
            ? DB::table('class_activities as ca')
                ->leftJoin('activity_submissions as sub', 'sub.class_activity_id', '=', 'ca.id')
                ->whereIn('ca.offering_id', $offeringIds)
                ->whereNull('ca.deleted_at')
                ->groupBy('ca.offering_id')
                ->select([
                    'ca.offering_id',
                    DB::raw('COUNT(sub.id) as submissions_count'),
                    DB::raw("SUM(CASE WHEN sub.status IN ('submitted', 'late') THEN 1 ELSE 0 END) as ungraded_count"),
                    DB::raw("SUM(CASE WHEN sub.status = 'missing' OR sub.is_ans = 1 THEN 1 ELSE 0 END) as missing_ans_count"),
                ])
                ->get()
                ->keyBy('offering_id')
            : collect();

        $offerings = $offeringsList->map(function (Offering $o) use ($submissionStats): array {
            $stats = $submissionStats->get($o->id);

            return [
                'id' => $o->id,
                'batch_label' => $o->batch->label,
                'subject_code' => $o->subject->code,
                'subject_name' => $o->subject->name,
                'semester_name' => $o->semester->name,
                'shift_label' => $o->shift->label(),
                'teacher_name' => $o->teacher_id !== null ? $o->teacher->name : 'Unassigned',
                'scheme_name' => $o->assessment_scheme_id !== null ? $o->assessmentScheme->name : 'Unassigned',
                'marks_workflow_status' => $o->marks_workflow_status->value,
                'marks_workflow_label' => $o->marks_workflow_status->label(),
                'activities_count' => (int) ($o->class_activities_count ?? 0),
                'submissions_count' => $stats !== null ? (int) $stats->submissions_count : 0,
                'ungraded_count' => $stats !== null ? (int) $stats->ungraded_count : 0,
                'missing_ans_count' => $stats !== null ? (int) $stats->missing_ans_count : 0,
            ];
        })->all();

        return Inertia::render('activities/index', [
            'offerings' => $offerings,
        ]);
    }

    public function show(
        Request $request,
        Offering $offering,
        OfferingRosterResolver $rosterResolver,
        ActivityComponentMapperService $mapperService,
    ): Response {
        Gate::authorize('view', $offering);

        $offering->load(['batch', 'subject', 'semester', 'teacher', 'assessmentScheme']);
        $user = $request->user();
        $activitySettings = InstituteSetting::current()->resolvedActivitySettings();

        $activities = ClassActivity::query()
            ->where('offering_id', $offering->id)
            ->orderBy('due_at')
            ->orderBy('id')
            ->get();

        $activityIds = $activities->pluck('id')->all();
        $submissions = $activityIds !== []
            ? ActivitySubmission::query()
                ->whereIn('class_activity_id', $activityIds)
                ->get()
            : collect();

        $subsByActivityAndEnrollment = [];
        foreach ($submissions as $sub) {
            $subsByActivityAndEnrollment[$sub->class_activity_id][$sub->enrollment_id] = [
                'id' => $sub->id,
                'status' => $sub->status->value,
                'status_label' => $sub->status->label(),
                'is_late' => $sub->is_late,
                'is_ans' => $sub->is_ans,
                'submitted_at' => $sub->submitted_at?->format('Y-m-d\TH:i'),
                'marks_obtained' => $sub->marks_obtained,
                'feedback' => $sub->feedback,
                'graded_at' => $sub->graded_at?->toDateTimeString(),
            ];
        }

        $roster = $rosterResolver->resolve($offering)->map(static fn ($enrollment): array => [
            'enrollment_id' => $enrollment->id,
            'student_id' => $enrollment->student_id,
            'student_code' => $enrollment->student->student_code,
            'student_name' => $enrollment->student->name,
            'enrollment_status' => $enrollment->status->value,
            'enrollment_status_label' => $enrollment->status->label(),
        ])->all();

        $activityRows = $activities->map(static function (ClassActivity $activity) use ($subsByActivityAndEnrollment): array {
            $map = $subsByActivityAndEnrollment[$activity->id] ?? [];

            return [
                'id' => $activity->id,
                'offering_id' => $activity->offering_id,
                'type' => $activity->type->value,
                'type_label' => $activity->type->label(),
                'title' => $activity->title,
                'description' => $activity->description,
                'due_at' => $activity->due_at?->format('Y-m-d\TH:i'),
                'due_display' => $activity->due_at?->format('d M Y H:i'),
                'is_overdue' => $activity->due_at !== null && $activity->due_at->isPast(),
                'max_marks' => $activity->max_marks,
                'is_published' => $activity->is_published,
                'submissions' => $map !== [] ? $map : new \stdClass,
            ];
        })->all();

        $canManage = $user?->can('create', [ClassActivity::class, $offering]) ?? false;
        $canMap = $offering->marks_workflow_status === MarksWorkflowStatus::Draft
            && ($user?->can('mapComponents', [ClassActivity::class, $offering]) ?? false);

        $effectiveScheme = $offering->resolveEffectiveScheme();

        return Inertia::render('activities/show', [
            'offering' => [
                'id' => $offering->id,
                'batch_label' => $offering->batch->label,
                'subject_code' => $offering->subject->code,
                'subject_name' => $offering->subject->name,
                'semester_name' => $offering->semester->name,
                'teacher_name' => $offering->teacher_id !== null ? $offering->teacher->name : 'Unassigned',
                'scheme_name' => $effectiveScheme !== null ? $effectiveScheme->name : 'Unassigned',
                'marks_workflow_status' => $offering->marks_workflow_status->value,
                'marks_workflow_label' => $offering->marks_workflow_status->label(),
            ],
            'activities' => $activityRows,
            'roster' => $roster,
            'mappableComponents' => $mapperService->availableComponents($offering),
            'activityTypes' => array_map(static fn (ActivityType $t): array => [
                'value' => $t->value,
                'label' => $t->label(),
            ], ActivityType::cases()),
            'submissionStatuses' => array_map(static fn (ActivitySubmissionStatus $s): array => [
                'value' => $s->value,
                'label' => $s->label(),
            ], ActivitySubmissionStatus::cases()),
            'defaults' => [
                'max_marks' => $activitySettings['default_max_marks'],
                'include_homework_in_assignment_mapping' => $activitySettings['include_homework_in_assignment_mapping'],
            ],
            'abilities' => [
                'canManage' => $canManage,
                'canMapComponents' => $canMap,
            ],
        ]);
    }

    public function store(
        StoreClassActivityRequest $request,
        Offering $offering,
        ManageClassActivityAction $action,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();
        $activity = $action->create($offering, $actor, $request->validated());

        return back()->with('success', "Activity [{$activity->title}] created.");
    }

    public function update(
        UpdateClassActivityRequest $request,
        ClassActivity $activity,
        ManageClassActivityAction $action,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();
        $updated = $action->update($activity, $actor, $request->validated());

        return back()->with('success', "Activity [{$updated->title}] updated.");
    }

    public function destroy(
        ClassActivity $activity,
        ManageClassActivityAction $action,
    ): RedirectResponse {
        Gate::authorize('delete', $activity);
        $title = $activity->title;
        $action->delete($activity);

        return back()->with('success', "Activity [{$title}] removed.");
    }

    public function saveSubmissions(
        SaveActivitySubmissionsRequest $request,
        ClassActivity $activity,
        SaveActivitySubmissionsAction $action,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();
        $validated = $request->validated();

        /** @var list<array{enrollment_id: int, status?: ?string, submitted_at?: ?string, marks_obtained?: int|float|string|null, is_ans?: bool, is_late?: bool, feedback?: ?string}> $entries */
        $entries = $validated['entries'];
        $count = $action->executeForActivity($activity, $actor, $entries);

        return back()->with('success', "Saved grades/statuses for {$count} student(s) in [{$activity->title}].");
    }

    public function bulkNotSubmitted(
        BulkNotSubmittedRequest $request,
        ClassActivity $activity,
        SaveActivitySubmissionsAction $action,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();
        $validated = $request->validated();

        /** @var list<int>|null $enrollmentIds */
        $enrollmentIds = isset($validated['enrollment_ids']) && is_array($validated['enrollment_ids'])
            ? array_values(array_map('intval', $validated['enrollment_ids']))
            : null;
        $overwriteExisting = (bool) ($validated['overwrite_existing'] ?? false);

        $count = $action->bulkMarkNotSubmitted($activity, $actor, $enrollmentIds, $overwriteExisting);

        return back()->with('success', "Marked {$count} unsubmitted student(s) as Missing (ANS) for [{$activity->title}].");
    }

    public function previewMapping(
        MapActivityComponentsRequest $request,
        Offering $offering,
        ActivityComponentMapperService $mapper,
    ): JsonResponse {
        $validated = $request->validated();
        /** @var list<string>|null $types */
        $types = isset($validated['activity_types']) && is_array($validated['activity_types'])
            ? array_values($validated['activity_types'])
            : null;
        $includeHomework = array_key_exists('include_homework', $validated)
            ? (bool) $validated['include_homework']
            : null;

        $preview = $mapper->preview(
            $offering,
            (string) $validated['component_key'],
            $types,
            $includeHomework,
        );

        return response()->json($preview);
    }

    public function applyMapping(
        MapActivityComponentsRequest $request,
        Offering $offering,
        ActivityComponentMapperService $mapper,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();
        $validated = $request->validated();
        /** @var list<string>|null $types */
        $types = isset($validated['activity_types']) && is_array($validated['activity_types'])
            ? array_values($validated['activity_types'])
            : null;
        $includeHomework = array_key_exists('include_homework', $validated)
            ? (bool) $validated['include_homework']
            : null;

        $result = $mapper->apply(
            $offering,
            $actor,
            (string) $validated['component_key'],
            $types,
            $includeHomework,
            isset($validated['notes']) ? (string) $validated['notes'] : null,
        );

        return back()->with(
            'success',
            "Confirmed mapping to [{$result['component_label']}]: updated {$result['applied_count']} student marks row(s).",
        );
    }
}
