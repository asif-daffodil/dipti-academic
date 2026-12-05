<?php

namespace App\Http\Controllers;

use App\Enums\OfferingAssessmentType;
use App\Enums\OfferingShift;
use App\Enums\OfferingStatus;
use App\Enums\UserRole;
use App\Http\Requests\StoreOfferingRequest;
use App\Http\Requests\UpdateOfferingRequest;
use App\Models\AssessmentScheme;
use App\Models\Batch;
use App\Models\Offering;
use App\Models\Program;
use App\Models\Semester;
use App\Models\Subject;
use App\Models\Track;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class OfferingController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', Offering::class);

        $user = $request->user();
        $search = trim((string) $request->string('search'));
        $batchId = $request->integer('batch_id');
        $semesterId = $request->integer('semester_id');

        $query = Offering::query()
            ->with(['batch', 'subject', 'semester', 'teacher', 'track', 'assessmentScheme', 'programs']);

        if ($user instanceof User && $user->role === UserRole::Teacher) {
            $query->forTeacher($user);
        }

        $offerings = $query
            ->when($search !== '', function ($q) use ($search): void {
                $q->whereHas('subject', fn ($sq) => $sq
                    ->where('name', 'like', "%{$search}%")
                    ->orWhere('code', 'like', "%{$search}%"));
            })
            ->when($batchId > 0, fn ($q) => $q->where('batch_id', $batchId))
            ->when($semesterId > 0, fn ($q) => $q->where('semester_id', $semesterId))
            ->latest('id')
            ->paginate(20)
            ->withQueryString();

        return Inertia::render('offerings/index', [
            'offerings' => $offerings,
            'filters' => [
                'search' => $search,
                'batch_id' => $batchId > 0 ? $batchId : null,
                'semester_id' => $semesterId > 0 ? $semesterId : null,
            ],
            'batches' => Batch::query()->orderByDesc('batch_number')->get(['id', 'batch_number', 'label']),
            'subjects' => Subject::query()->orderBy('name')->get(['id', 'code', 'name']),
            'semesters' => Semester::query()->orderBy('sequence_order')->get(['id', 'code', 'name']),
            'teachers' => User::query()
                ->whereIn('role', [UserRole::Teacher->value, UserRole::CourseCoordinator->value, UserRole::SuperAdmin->value])
                ->orderBy('name')
                ->get(['id', 'name', 'email']),
            'tracks' => Track::query()->orderBy('code')->get(['id', 'program_id', 'code', 'name']),
            'programs' => Program::query()->orderBy('code')->get(['id', 'code', 'name']),
            'schemes' => AssessmentScheme::query()->active()->orderBy('code')->get(['id', 'code', 'name', 'version']),
            'assessmentTypes' => array_map(
                static fn (OfferingAssessmentType $t): array => ['value' => $t->value, 'label' => $t->label()],
                OfferingAssessmentType::cases(),
            ),
            'shifts' => array_map(
                static fn (OfferingShift $s): array => ['value' => $s->value, 'label' => $s->label()],
                OfferingShift::cases(),
            ),
            'statuses' => array_map(
                static fn (OfferingStatus $s): array => ['value' => $s->value, 'label' => $s->label()],
                OfferingStatus::cases(),
            ),
        ]);
    }

    public function store(StoreOfferingRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $programIds = $data['program_ids'] ?? [];
        unset($data['program_ids']);

        $offering = Offering::query()->create($data);
        if ($programIds !== []) {
            $offering->programs()->sync($programIds);
        }

        return back()->with('success', 'Offering created successfully.');
    }

    public function show(Offering $offering): Response
    {
        Gate::authorize('view', $offering);

        $offering->load(['batch', 'subject', 'semester', 'teacher', 'track', 'assessmentScheme', 'programs', 'workflowLogs.actor']);

        return Inertia::render('offerings/show', [
            'offering' => $offering,
        ]);
    }

    public function update(UpdateOfferingRequest $request, Offering $offering): RedirectResponse
    {
        $data = $request->validated();
        $programIds = $data['program_ids'] ?? null;
        unset($data['program_ids']);

        $offering->update($data);
        if (is_array($programIds)) {
            $offering->programs()->sync($programIds);
        }

        return back()->with('success', 'Offering updated successfully.');
    }

    public function destroy(Offering $offering): RedirectResponse
    {
        Gate::authorize('delete', $offering);
        $offering->delete();

        return back()->with('success', 'Offering deleted successfully.');
    }
}
