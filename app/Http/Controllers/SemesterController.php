<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreSemesterRequest;
use App\Http\Requests\UpdateSemesterRequest;
use App\Models\Semester;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class SemesterController extends Controller
{
    public function index(): Response
    {
        Gate::authorize('viewAny', Semester::class);

        $semesters = Semester::query()
            ->withCount('offerings')
            ->orderBy('sequence_order')
            ->get();

        return Inertia::render('semesters/index', [
            'semesters' => $semesters,
        ]);
    }

    public function store(StoreSemesterRequest $request): RedirectResponse
    {
        Semester::query()->create($request->validated());

        return back()->with('success', 'Semester created successfully.');
    }

    public function update(UpdateSemesterRequest $request, Semester $semester): RedirectResponse
    {
        $semester->update($request->validated());

        return back()->with('success', 'Semester updated successfully.');
    }

    public function destroy(Semester $semester): RedirectResponse
    {
        Gate::authorize('delete', $semester);
        $semester->delete();

        return back()->with('success', 'Semester deleted successfully.');
    }
}
