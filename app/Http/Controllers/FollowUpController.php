<?php

namespace App\Http\Controllers;

use App\Domain\FollowUp\ImportFollowUpSheetsAction;
use App\Domain\FollowUp\ManageFollowUpAction;
use App\Enums\FollowUpCaseStatus;
use App\Enums\FollowUpOutcomeCode;
use App\Enums\UserRole;
use App\Http\Requests\FollowUpImportRequest;
use App\Http\Requests\StoreFollowUpCaseRequest;
use App\Http\Requests\StoreFollowUpLogRequest;
use App\Http\Requests\UpdateFollowUpCaseRequest;
use App\Models\FollowUpCase;
use App\Models\Offering;
use App\Models\Student;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class FollowUpController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', FollowUpCase::class);

        $user = $request->user();
        $search = trim((string) $request->string('search'));
        $status = trim((string) $request->string('status'));
        $assigneeId = $request->integer('assigned_to');

        $query = FollowUpCase::query()
            ->with(['student', 'enrollment.program', 'enrollment.batch', 'offering.subject', 'assignee:id,name', 'logs'])
            ->when(
                $user instanceof User && $user->role === UserRole::Teacher,
                static fn ($q) => $q->whereHas('offering', static fn ($oq) => $oq->where('teacher_id', $user->id)),
            )
            ->when($search !== '', static function ($q) use ($search): void {
                $q->whereHas('student', static fn ($sq) => $sq
                    ->where('student_code', 'like', "%{$search}%")
                    ->orWhere('name', 'like', "%{$search}%"));
            })
            ->when($status !== '', static fn ($q) => $q->where('status', $status))
            ->when($assigneeId > 0, static fn ($q) => $q->where('assigned_to', $assigneeId))
            ->latest('id');

        $cases = $query->paginate(20)->withQueryString();

        return Inertia::render('follow-ups/index', [
            'filters' => [
                'search' => $search,
                'status' => $status,
                'assigned_to' => $assigneeId > 0 ? $assigneeId : null,
            ],
            'cases' => $cases,
            'importPreview' => null,
            'students' => Student::query()->orderBy('student_code')->limit(150)->get(['id', 'student_code', 'name', 'phone']),
            'offerings' => Offering::query()->main()->with(['batch', 'subject'])->latest('id')->get()
                ->map(static fn (Offering $o): array => [
                    'id' => $o->id,
                    'label' => "{$o->batch->label} — {$o->subject->name}",
                ])->values()->all(),
            'assignees' => User::query()
                ->where('is_active', true)
                ->whereIn('role', [
                    UserRole::FollowUpTeam->value,
                    UserRole::CourseCoordinator->value,
                    UserRole::AcademicSection->value,
                    UserRole::SuperAdmin->value,
                ])
                ->orderBy('name')
                ->get(['id', 'name', 'role']),
            'statusOptions' => array_map(static fn (FollowUpCaseStatus $s): array => [
                'value' => $s->value,
                'label' => $s->label(),
            ], FollowUpCaseStatus::cases()),
            'outcomeOptions' => array_map(static fn (FollowUpOutcomeCode $c): array => [
                'value' => $c->value,
                'label' => $c->label(),
            ], FollowUpOutcomeCode::cases()),
            'canManage' => $user?->can('create', FollowUpCase::class) ?? false,
        ]);
    }

    public function show(Request $request, FollowUpCase $followUpCase): Response
    {
        Gate::authorize('view', $followUpCase);

        $followUpCase->load([
            'student',
            'enrollment.program',
            'enrollment.batch',
            'offering.subject',
            'offering.batch',
            'assignee:id,name',
            'openedBy:id,name',
            'resolvedBy:id,name',
            'logs.loggedBy:id,name',
        ]);

        return Inertia::render('follow-ups/show', [
            'followUpCase' => $followUpCase,
            'assignees' => User::query()
                ->where('is_active', true)
                ->whereIn('role', [
                    UserRole::FollowUpTeam->value,
                    UserRole::CourseCoordinator->value,
                    UserRole::AcademicSection->value,
                    UserRole::SuperAdmin->value,
                ])
                ->orderBy('name')
                ->get(['id', 'name']),
            'statusOptions' => array_map(static fn (FollowUpCaseStatus $s): array => [
                'value' => $s->value,
                'label' => $s->label(),
            ], FollowUpCaseStatus::cases()),
            'outcomeOptions' => array_map(static fn (FollowUpOutcomeCode $c): array => [
                'value' => $c->value,
                'label' => $c->label(),
            ], FollowUpOutcomeCode::cases()),
            'canManage' => $request->user()?->can('update', $followUpCase) ?? false,
        ]);
    }

    public function store(StoreFollowUpCaseRequest $request, ManageFollowUpAction $action): RedirectResponse|JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        /** @var array{student_id: int, enrollment_id?: ?int, offering_id?: ?int, assigned_to?: ?int, status?: string, next_action_date?: ?string, summary_note?: ?string} $payload */
        $payload = $request->validated();
        $case = $action->createCase($actor, $payload);

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['case_id' => $case->id], 201);
        }

        return redirect()->route('follow-ups.show', $case)->with('success', "Opened follow-up case #{$case->id}.");
    }

    public function update(
        UpdateFollowUpCaseRequest $request,
        FollowUpCase $followUpCase,
        ManageFollowUpAction $action,
    ): RedirectResponse|JsonResponse {
        /** @var User $actor */
        $actor = $request->user();
        $updated = $action->updateCase($followUpCase, $actor, $request->validated());

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['status' => $updated->status->value]);
        }

        return back()->with('success', "Follow-up case #{$updated->id} updated.");
    }

    public function storeLog(
        StoreFollowUpLogRequest $request,
        FollowUpCase $followUpCase,
        ManageFollowUpAction $action,
    ): RedirectResponse|JsonResponse {
        /** @var User $actor */
        $actor = $request->user();
        /** @var array{logged_at: string, outcome_code: string, remarks: string, next_action_date?: ?string, contacted_phone?: ?string, case_status?: ?string} $payload */
        $payload = $request->validated();
        $log = $action->addLog($followUpCase, $actor, $payload);

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['log_id' => $log->id], 201);
        }

        return back()->with('success', "Follow-up call log ({$log->outcome_code?->value}) added.");
    }

    public function previewImport(
        FollowUpImportRequest $request,
        ImportFollowUpSheetsAction $importer,
    ): Response|JsonResponse {
        /** @var UploadedFile $file */
        $file = $request->file('file');
        $preview = $importer->preview($file->getRealPath());

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json($preview);
        }

        return Inertia::render('follow-ups/index', [
            'filters' => ['search' => '', 'status' => '', 'assigned_to' => null],
            'cases' => FollowUpCase::query()->with(['student', 'assignee:id,name', 'logs'])->latest('id')->paginate(20),
            'importPreview' => $preview,
            'students' => Student::query()->orderBy('student_code')->limit(150)->get(['id', 'student_code', 'name', 'phone']),
            'offerings' => Offering::query()->main()->with(['batch', 'subject'])->latest('id')->get()
                ->map(static fn (Offering $o): array => [
                    'id' => $o->id,
                    'label' => "{$o->batch->label} — {$o->subject->name}",
                ])->values()->all(),
            'assignees' => User::query()->where('is_active', true)->orderBy('name')->get(['id', 'name', 'role']),
            'statusOptions' => array_map(static fn (FollowUpCaseStatus $s): array => [
                'value' => $s->value,
                'label' => $s->label(),
            ], FollowUpCaseStatus::cases()),
            'outcomeOptions' => array_map(static fn (FollowUpOutcomeCode $c): array => [
                'value' => $c->value,
                'label' => $c->label(),
            ], FollowUpOutcomeCode::cases()),
            'canManage' => true,
        ]);
    }

    public function commitImport(
        FollowUpImportRequest $request,
        ImportFollowUpSheetsAction $importer,
    ): RedirectResponse|JsonResponse {
        /** @var User $actor */
        $actor = $request->user();
        /** @var UploadedFile $file */
        $file = $request->file('file');
        $offeringId = $request->integer('offering_id') ?: null;

        $result = $importer->commit($file->getRealPath(), $actor, $offeringId);

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json($result);
        }

        return back()->with('success', sprintf(
            'Legacy Follow Up import finished: %d case(s) created, %d log(s) added (%d duplicates skipped).',
            $result['cases_created'],
            $result['logs_created'],
            $result['logs_skipped_duplicate'],
        ));
    }
}
