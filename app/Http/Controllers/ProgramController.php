<?php

namespace App\Http\Controllers;

use App\Domain\Offerings\ClassPlanBuilder;
use App\Enums\ProgramCredentialType;
use App\Http\Requests\StoreProgramRequest;
use App\Http\Requests\UpdateProgramRequest;
use App\Models\Program;
use App\Models\ProgramSubject;
use App\Models\Semester;
use App\Models\Subject;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class ProgramController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', Program::class);

        $search = trim((string) $request->string('search'));
        $credentialType = trim((string) $request->string('credential_type'));

        $programs = Program::query()
            ->with(['tracks' => fn ($q) => $q->orderBy('code')])
            ->withCount('programSubjects')
            ->when($search !== '', function ($q) use ($search): void {
                $q->where(fn ($sub) => $sub
                    ->where('code', 'like', "%{$search}%")
                    ->orWhere('name', 'like', "%{$search}%"));
            })
            ->when($credentialType !== '', fn ($q) => $q->where('credential_type', $credentialType))
            ->orderBy('code')
            ->get();

        return Inertia::render('programs/index', [
            'programs' => $programs,
            'filters' => [
                'search' => $search,
                'credential_type' => $credentialType,
            ],
            'credentialTypes' => array_map(
                static fn (ProgramCredentialType $t): array => ['value' => $t->value, 'label' => $t->label()],
                ProgramCredentialType::cases(),
            ),
        ]);
    }

    /**
     * One course with its subjects by semester.
     */
    public function show(Program $program, ClassPlanBuilder $planBuilder): Response
    {
        Gate::authorize('view', $program);

        return Inertia::render('programs/show', [
            'program' => $program->only(['id', 'code', 'name']),
            'subjects' => $planBuilder->subjects($program)->map(static fn (ProgramSubject $item): array => [
                'id' => $item->id,
                'subject_id' => $item->subject_id,
                'semester_id' => $item->semester_id,
                'code' => $item->subject->code,
                'name' => $item->subject->name,
            ]),
            'semesters' => Semester::query()->orderBy('sequence_order')->get(['id', 'name']),
            'subjectOptions' => Subject::query()->where('is_active', true)->orderBy('name')->get(['id', 'code', 'name']),
        ]);
    }

    public function store(StoreProgramRequest $request): RedirectResponse
    {
        Program::query()->create($request->validated());

        return back()->with('success', 'Course created successfully.');
    }

    public function update(UpdateProgramRequest $request, Program $program): RedirectResponse
    {
        $program->update($request->validated());

        return back()->with('success', 'Course updated successfully.');
    }

    public function destroy(Program $program): RedirectResponse
    {
        Gate::authorize('delete', $program);
        $program->delete();

        return back()->with('success', 'Course deleted successfully.');
    }
}
