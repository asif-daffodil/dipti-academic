<?php

namespace App\Http\Controllers;

use App\Enums\ProgramCredentialType;
use App\Http\Requests\StoreProgramRequest;
use App\Http\Requests\UpdateProgramRequest;
use App\Models\Program;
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

    public function store(StoreProgramRequest $request): RedirectResponse
    {
        Program::query()->create($request->validated());

        return back()->with('success', 'Program created successfully.');
    }

    public function update(UpdateProgramRequest $request, Program $program): RedirectResponse
    {
        $program->update($request->validated());

        return back()->with('success', 'Program updated successfully.');
    }

    public function destroy(Program $program): RedirectResponse
    {
        Gate::authorize('delete', $program);
        $program->delete();

        return back()->with('success', 'Program deleted successfully.');
    }
}
