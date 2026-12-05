<?php

namespace App\Http\Controllers;

use App\Domain\Enrollments\TransferEnrollmentAction;
use App\Enums\AccountsStatus;
use App\Enums\EnrollmentStatus;
use App\Enums\StudyMode;
use App\Http\Requests\StoreEnrollmentRequest;
use App\Http\Requests\TransferEnrollmentRequest;
use App\Http\Requests\UpdateEnrollmentRequest;
use App\Models\Batch;
use App\Models\Enrollment;
use App\Models\Program;
use App\Models\Student;
use App\Models\Track;
use App\Support\AuditContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class EnrollmentController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', Enrollment::class);

        $search = trim((string) $request->string('search'));
        $batchId = $request->integer('batch_id');
        $programId = $request->integer('program_id');
        $status = trim((string) $request->string('status'));

        $enrollments = Enrollment::query()
            ->with(['student', 'batch', 'program', 'track', 'transferredFromBatch', 'transferredToBatch'])
            ->when($search !== '', function ($q) use ($search): void {
                $q->whereHas('student', fn ($sq) => $sq
                    ->where('student_code', 'like', "%{$search}%")
                    ->orWhere('name', 'like', "%{$search}%"));
            })
            ->when($batchId > 0, fn ($q) => $q->where('batch_id', $batchId))
            ->when($programId > 0, fn ($q) => $q->where('program_id', $programId))
            ->when($status !== '', fn ($q) => $q->where('status', $status))
            ->latest('id')
            ->paginate(20)
            ->withQueryString();

        return Inertia::render('enrollments/index', [
            'enrollments' => $enrollments,
            'filters' => [
                'search' => $search,
                'batch_id' => $batchId > 0 ? $batchId : null,
                'program_id' => $programId > 0 ? $programId : null,
                'status' => $status,
            ],
            'students' => Student::query()->orderBy('student_code')->get(['id', 'student_code', 'name']),
            'batches' => Batch::query()->orderByDesc('batch_number')->get(['id', 'batch_number', 'label']),
            'programs' => Program::query()->orderBy('code')->get(['id', 'code', 'name']),
            'tracks' => Track::query()->orderBy('code')->get(['id', 'program_id', 'code', 'name']),
            'statuses' => array_map(
                static fn (EnrollmentStatus $s): array => ['value' => $s->value, 'label' => $s->label()],
                EnrollmentStatus::cases(),
            ),
            'studyModes' => array_map(
                static fn (StudyMode $m): array => ['value' => $m->value, 'label' => $m->label()],
                StudyMode::cases(),
            ),
            'accountsStatuses' => array_map(
                static fn (AccountsStatus $a): array => ['value' => $a->value, 'label' => $a->label()],
                AccountsStatus::cases(),
            ),
        ]);
    }

    public function store(StoreEnrollmentRequest $request): RedirectResponse
    {
        AuditContext::run('Created enrollment', function () use ($request): void {
            Enrollment::query()->create($request->validated());
        });

        return back()->with('success', 'Enrollment created successfully.');
    }

    public function update(UpdateEnrollmentRequest $request, Enrollment $enrollment): RedirectResponse
    {
        $data = $request->validated();
        $reason = isset($data['status_reason']) && is_string($data['status_reason']) && $data['status_reason'] !== ''
            ? $data['status_reason']
            : 'Updated enrollment status';

        AuditContext::run($reason, function () use ($enrollment, $data): void {
            if (($data['status'] ?? null) !== $enrollment->status->value) {
                $data['status_changed_at'] = now();
            }
            $enrollment->update($data);
        });

        return back()->with('success', 'Enrollment updated successfully.');
    }

    public function transfer(
        TransferEnrollmentRequest $request,
        Enrollment $enrollment,
        TransferEnrollmentAction $action,
    ): RedirectResponse {
        $data = $request->validated();
        $targetBatch = Batch::query()->findOrFail((int) $data['target_batch_id']);

        $action->execute(
            $enrollment,
            $targetBatch,
            (string) $data['reason'],
            isset($data['target_program_id']) ? (int) $data['target_program_id'] : null,
            isset($data['target_track_id']) ? (int) $data['target_track_id'] : null,
        );

        return back()->with('success', 'Student batch transfer completed successfully.');
    }

    public function destroy(Enrollment $enrollment): RedirectResponse
    {
        Gate::authorize('delete', $enrollment);
        $enrollment->delete();

        return back()->with('success', 'Enrollment deleted successfully.');
    }
}
