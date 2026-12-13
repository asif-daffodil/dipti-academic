<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreProgramSubjectRequest;
use App\Models\Program;
use App\Models\ProgramSubject;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;

class ProgramSubjectController extends Controller
{
    public function store(StoreProgramSubjectRequest $request, Program $program): RedirectResponse
    {
        $program->programSubjects()->create($request->validated());

        return back()->with('success', 'Subject added to the course.');
    }

    /**
     * Take the subject off the course list. Classes already made for it stay as they are.
     */
    public function destroy(Program $program, ProgramSubject $programSubject): RedirectResponse
    {
        Gate::authorize('update', $program);
        abort_unless($programSubject->program_id === $program->id, 404);
        $programSubject->delete();

        return back()->with('success', 'Subject removed from the course.');
    }
}
