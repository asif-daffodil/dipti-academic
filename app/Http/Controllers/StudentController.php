<?php

namespace App\Http\Controllers;

use App\Domain\Offerings\AttachEnrollmentToClassesAction;
use App\Enums\EnrollmentStatus;
use App\Enums\StudentStatus;
use App\Enums\UserRole;
use App\Http\Requests\StoreStudentRequest;
use App\Http\Requests\UpdateStudentRequest;
use App\Models\Batch;
use App\Models\Enrollment;
use App\Models\Program;
use App\Models\Student;
use App\Models\StudentSemesterResult;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class StudentController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', Student::class);

        $user = $request->user();
        $search = trim((string) $request->string('search'));
        $batchId = $request->integer('batch_id');
        $teacherId = ($user !== null && $user->role === UserRole::Teacher) ? $user->id : null;

        $students = Student::query()
            ->with(['enrollments' => fn ($query) => $query->latest('id'), 'enrollments.batch', 'enrollments.program'])
            ->when($teacherId !== null, function ($q) use ($teacherId): void {
                $q->whereHas('enrollments', function ($eq) use ($teacherId): void {
                    $eq->whereHas('offerings', fn ($oq) => $oq->where('offerings.teacher_id', $teacherId))
                        ->orWhereHas('batch.offerings', fn ($bq) => $bq->where('offerings.teacher_id', $teacherId));
                });
            })
            ->when($batchId > 0, fn ($q) => $q->whereHas('enrollments', fn ($eq) => $eq->where('batch_id', $batchId)))
            ->when($search !== '', function ($q) use ($search): void {
                $q->where(fn ($sub) => $sub
                    ->where('student_code', 'like', "%{$search}%")
                    ->orWhere('name', 'like', "%{$search}%")
                    ->orWhere('phone', 'like', "%{$search}%"));
            })
            ->orderBy('student_code')
            ->paginate(50)
            ->withQueryString()
            ->through(static fn (Student $student): array => [
                ...$student->only(['id', 'student_code', 'name', 'phone', 'secondary_phone', 'email', 'notes']),
                'status' => $student->status->value,
                'status_label' => $student->status->label(),
                'batch' => $student->enrollments->first()?->batch->label,
                'program' => $student->enrollments->first()?->program->code,
            ]);

        return Inertia::render('students/index', [
            'students' => $students,
            'filters' => [
                'search' => $search,
                'batch_id' => $batchId > 0 ? $batchId : null,
            ],
            'batches' => Batch::query()->orderByDesc('batch_number')->get(['id', 'label']),
            'programs' => Program::query()->orderBy('code')->get(['id', 'code', 'name']),
            'statuses' => array_map(
                static fn (StudentStatus $s): array => ['value' => $s->value, 'label' => $s->label()],
                StudentStatus::cases(),
            ),
            'abilities' => [
                'canCreate' => Gate::allows('create', Student::class),
                'canImport' => Gate::allows('import', Student::class),
                'canUpdate' => Gate::allows('update', new Student),
                'canDelete' => Gate::allows('delete', new Student),
                'canExport' => Gate::allows('export-students'),
            ],
        ]);
    }

    public function show(Student $student): Response
    {
        Gate::authorize('view', $student);

        $student->load([
            'enrollments.batch',
            'enrollments.program',
            'enrollments.track',
            'enrollments.transferredFromBatch',
            'enrollments.transferredToBatch',
            'transcripts.publishedResultSnapshot.semester',
        ]);

        $semesterResults = StudentSemesterResult::query()
            ->with(['resultRun.batch', 'resultRun.semester', 'resultRun.program'])
            ->where('student_id', $student->id)
            ->latest('id')
            ->get();

        return Inertia::render('students/show', [
            'student' => $student,
            'semesterResults' => $semesterResults,
        ]);
    }

    /**
     * Add a student to a batch and program, so they appear in that batch's classes at once.
     */
    public function store(StoreStudentRequest $request, AttachEnrollmentToClassesAction $attachToClasses): RedirectResponse
    {
        DB::transaction(function () use ($request, $attachToClasses): void {
            $student = Student::query()->create($request->safe()->except(['batch_id', 'program_id']));
            $enrollment = Enrollment::query()->create([
                'student_id' => $student->id,
                'batch_id' => $request->integer('batch_id'),
                'program_id' => $request->integer('program_id'),
                'status' => EnrollmentStatus::tryFrom($student->status->value) ?? EnrollmentStatus::Active,
                'enrolled_at' => now()->toDateString(),
            ]);
            $attachToClasses->execute($enrollment);
        });

        return back()->with('success', 'Student added.');
    }

    /**
     * A drop-out or completed student gets the same status in their current batch, which is what
     * mark sheets and results read.
     */
    public function update(UpdateStudentRequest $request, Student $student): RedirectResponse
    {
        DB::transaction(function () use ($request, $student): void {
            $student->update($request->validated());

            $status = EnrollmentStatus::tryFrom($student->status->value);
            if ($status !== null && $student->wasChanged('status')) {
                $student->enrollments()->latest('id')->first()?->update([
                    'status' => $status,
                    'status_changed_at' => now(),
                ]);
            }
        });

        return back()->with('success', 'Student updated.');
    }

    public function destroy(Student $student): RedirectResponse
    {
        Gate::authorize('delete', $student);
        $student->delete();

        return back()->with('success', 'Student deleted successfully.');
    }
}
