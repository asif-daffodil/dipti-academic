<?php

namespace App\Http\Controllers;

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
use Inertia\Inertia;
use Inertia\Response;

/**
 * Batch, then course, then a teacher for each subject of that course.
 */
class ClassPlanController extends Controller
{
    public function index(Request $request, ClassPlanBuilder $builder): Response
    {
        Gate::authorize('create', Offering::class);

        $batch = Batch::query()->find($request->integer('batch_id'));
        $program = Program::query()->find($request->integer('program_id'));
        $isChosen = $batch !== null && $program !== null;

        return Inertia::render('classes/plan', [
            'batches' => Batch::query()->orderByDesc('batch_number')->get(['id', 'label']),
            'programs' => Program::query()->orderBy('code')->get(['id', 'code', 'name']),
            'teachers' => User::query()
                ->where('role', UserRole::Teacher->value)
                ->orderBy('name')
                ->get(['id', 'name', 'is_active']),
            'filters' => ['batch_id' => $batch?->id, 'program_id' => $program?->id],
            'plan' => $isChosen ? $builder->build($batch, $program) : null,
            'studentsCount' => $isChosen
                ? Enrollment::query()->whereHas('student')->where('batch_id', $batch->id)->where('program_id', $program->id)->count()
                : 0,
        ]);
    }

    public function store(SaveClassPlanRequest $request, SaveClassPlanAction $action): RedirectResponse
    {
        $result = $action->execute(
            Batch::query()->findOrFail($request->integer('batch_id')),
            Program::query()->findOrFail($request->integer('program_id')),
            $request->validated('items'),
        );

        return back()->with('success', "Teachers saved. {$result['created']} new classes made, {$result['updated']} changed.");
    }
}
