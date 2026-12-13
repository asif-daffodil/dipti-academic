<?php

namespace App\Http\Controllers;

use App\Domain\Activities\ClassWorkSheetBuilder;
use App\Domain\Offerings\ClassHeaderBuilder;
use App\Domain\Offerings\ClassListBuilder;
use App\Domain\Offerings\EnsureMidSheetAction;
use App\Domain\Offerings\OfferingRosterResolver;
use App\Domain\Offerings\SaveClassAction;
use App\Enums\ClassSessionStatus;
use App\Enums\ClassWorkKind;
use App\Enums\OfferingShift;
use App\Enums\OfferingStatus;
use App\Enums\UserRole;
use App\Http\Requests\StoreOfferingRequest;
use App\Http\Requests\UpdateOfferingRequest;
use App\Models\Batch;
use App\Models\Enrollment;
use App\Models\Offering;
use App\Models\Program;
use App\Models\Semester;
use App\Models\Subject;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class OfferingController extends Controller
{
    public function index(Request $request, ClassListBuilder $classList): Response
    {
        Gate::authorize('viewAny', Offering::class);

        /** @var User $user */
        $user = $request->user();
        $batchId = $request->integer('batch_id');
        $semesterId = $request->integer('semester_id');

        return Inertia::render('classes/index', [
            'classes' => $classList->build(Offering::query()
                ->main()
                ->visibleTo($user)
                ->when($batchId > 0, fn ($query) => $query->where('batch_id', $batchId))
                ->when($semesterId > 0, fn ($query) => $query->where('semester_id', $semesterId))
                ->orderByDesc('batch_id')
                ->orderBy('semester_id')
                ->orderBy('id')),
            'filters' => [
                'batch_id' => $batchId > 0 ? $batchId : null,
                'semester_id' => $semesterId > 0 ? $semesterId : null,
            ],
            'options' => $this->options(),
            'canManage' => Gate::allows('create', Offering::class),
            'canDelete' => $user->hasRole(UserRole::SuperAdmin, UserRole::AcademicSection),
        ]);
    }

    public function store(StoreOfferingRequest $request, SaveClassAction $action): RedirectResponse
    {
        $class = $action->execute(
            $request->safe()->except('program_ids'),
            $request->validated('program_ids', []),
        );

        return redirect()->route('offerings.show', $class)->with('success', 'Class created.');
    }

    public function show(
        Offering $offering,
        ClassHeaderBuilder $headerBuilder,
        OfferingRosterResolver $rosterResolver,
        ClassWorkSheetBuilder $workSheets,
    ): Response|RedirectResponse {
        Gate::authorize('view', $offering);
        if ($offering->main_offering_id !== null) {
            return redirect()->route('offerings.show', $offering->main_offering_id);
        }

        $offering->loadCount(['classSessions' => fn ($sessions) => $sessions->where('status', '!=', ClassSessionStatus::Cancelled->value)]);

        return Inertia::render('classes/show', [
            'classHeader' => $headerBuilder->build($offering),
            'daysHeld' => $offering->class_sessions_count,
            'finalParts' => array_column($offering->resolveEffectiveScheme()->definition['components'] ?? [], 'label'),
            'workCounts' => array_map(static fn (ClassWorkKind $kind): array => [
                'kind' => $kind->value,
                'label' => $kind->label(),
                'count' => $workSheets->items($offering, $kind)->count(),
            ], ClassWorkKind::cases()),
            'students' => $rosterResolver->resolve($offering)->map(static fn (Enrollment $enrollment): array => [
                'id' => $enrollment->student_id,
                'student_code' => $enrollment->student->student_code,
                'name' => $enrollment->student->name,
                'phone' => $enrollment->student->phone,
                'program' => $enrollment->program->code,
                'status' => $enrollment->status->marksCode() ?? $enrollment->study_mode->label(),
            ])->values(),
        ]);
    }

    /**
     * Open the Mid sheet of a class, preparing it on first use.
     */
    public function mid(Offering $offering, EnsureMidSheetAction $action): RedirectResponse
    {
        Gate::authorize('view', $offering);
        $midSheet = $action->execute($offering->mainOffering ?? $offering);
        abort_if($midSheet === null, 404);

        return redirect()->route('marks.edit', $midSheet);
    }

    public function update(UpdateOfferingRequest $request, Offering $offering, SaveClassAction $action): RedirectResponse
    {
        $action->execute(
            array_filter($request->safe()->except('program_ids'), static fn (mixed $value, string $key): bool => $value !== null || $key !== 'status', ARRAY_FILTER_USE_BOTH),
            $request->validated('program_ids'),
            $offering->mainOffering ?? $offering,
        );

        return back()->with('success', 'Class updated.');
    }

    public function destroy(Offering $offering): RedirectResponse
    {
        Gate::authorize('delete', $offering);
        $offering->midSheet?->delete();
        $offering->delete();

        return redirect()->route('offerings.index')->with('success', 'Class deleted.');
    }

    /**
     * @return array<string, mixed>
     */
    private function options(): array
    {
        return [
            'batches' => Batch::query()->orderByDesc('batch_number')->get(['id', 'label']),
            'subjects' => Subject::query()->where('is_active', true)->orderBy('name')->get(['id', 'code', 'name']),
            'semesters' => Semester::query()->orderBy('sequence_order')->get(['id', 'name']),
            'teachers' => User::query()
                ->where('role', UserRole::Teacher->value)
                ->where('is_active', true)
                ->orderBy('name')
                ->get(['id', 'name']),
            'programs' => Program::query()->orderBy('code')->get(['id', 'code', 'name']),
            'shifts' => array_map(
                static fn (OfferingShift $shift): array => ['value' => $shift->value, 'label' => $shift->label()],
                OfferingShift::cases(),
            ),
            'statuses' => array_map(
                static fn (OfferingStatus $status): array => ['value' => $status->value, 'label' => $status->label()],
                OfferingStatus::cases(),
            ),
        ];
    }
}
