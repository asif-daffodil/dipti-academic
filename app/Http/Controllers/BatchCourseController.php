<?php

namespace App\Http\Controllers;

use App\Domain\Offerings\BatchCourseList;
use App\Domain\Offerings\ClassPlanBuilder;
use App\Domain\Offerings\SaveClassPlanAction;
use App\Enums\UserRole;
use App\Http\Requests\SaveClassPlanRequest;
use App\Models\Batch;
use App\Models\Enrollment;
use App\Models\Offering;
use App\Models\Program;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The courses inside one batch, and the subjects of each course with their teachers.
 */
class BatchCourseController extends Controller
{
    public function index(Batch $batch, BatchCourseList $courses): Response
    {
        Gate::authorize('view', $batch);
        $summary = $courses->summary($batch);

        return Inertia::render('batches/show', [
            'batch' => $batch->only(['id', 'label']),
            'courses' => $summary,
            'otherCourses' => Program::query()
                ->where('is_active', true)
                ->whereNotIn('id', array_column($summary, 'id'))
                ->orderBy('code')
                ->get(['id', 'code', 'name']),
            'canManage' => Gate::allows('create', Offering::class),
        ]);
    }

    public function store(Request $request, Batch $batch): RedirectResponse
    {
        Gate::authorize('create', Offering::class);
        $data = $request->validate(['program_id' => ['required', 'integer', 'exists:programs,id']]);
        $batch->programs()->syncWithoutDetaching([$data['program_id']]);

        return back()->with('success', 'Course added to the batch.');
    }

    public function destroy(Batch $batch, Program $program, BatchCourseList $courses): RedirectResponse
    {
        Gate::authorize('create', Offering::class);
        $hasStudents = Enrollment::query()->where('batch_id', $batch->id)->where('program_id', $program->id)->whereHas('student')->exists();

        if ($hasStudents || $courses->hasOwnClasses($batch, $program)) {
            throw ValidationException::withMessages([
                'program_id' => 'This course already has students or classes in the batch, so it cannot be removed.',
            ]);
        }
        $batch->programs()->detach($program->id);

        return back()->with('success', 'Course removed from the batch.');
    }

    public function show(Batch $batch, Program $program, ClassPlanBuilder $builder): Response
    {
        Gate::authorize('view', $batch);

        return Inertia::render('batches/course', [
            'batch' => $batch->only(['id', 'label']),
            'program' => $program->only(['id', 'code', 'name']),
            'teachers' => User::query()
                ->where('role', UserRole::Teacher->value)
                ->orderBy('name')
                ->get(['id', 'name', 'is_active']),
            'plan' => $builder->build($batch, $program),
            'studentsCount' => Enrollment::query()
                ->whereHas('student')
                ->where('batch_id', $batch->id)
                ->where('program_id', $program->id)
                ->count(),
            'canManage' => Gate::allows('create', Offering::class),
        ]);
    }

    public function savePlan(SaveClassPlanRequest $request, Batch $batch, Program $program, SaveClassPlanAction $action): RedirectResponse
    {
        $result = $action->execute($batch, $program, $request->validated('items'));
        $batch->programs()->syncWithoutDetaching([$program->id]);

        return back()->with('success', "Teachers saved. {$result['created']} new classes made, {$result['updated']} changed.");
    }
}
