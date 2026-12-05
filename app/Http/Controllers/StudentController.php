<?php

namespace App\Http\Controllers;

use App\Enums\StudentStatus;
use App\Enums\UserRole;
use App\Http\Requests\StoreStudentRequest;
use App\Http\Requests\UpdateStudentRequest;
use App\Models\Student;
use App\Models\StudentSemesterResult;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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
        $status = trim((string) $request->string('status'));

        $teacherId = ($user !== null && $user->role === UserRole::Teacher) ? $user->id : null;

        $students = Student::query()
            ->with(['enrollments.batch', 'enrollments.program'])
            ->when($teacherId !== null, function ($q) use ($teacherId): void {
                $q->whereHas('enrollments', function ($eq) use ($teacherId): void {
                    $eq->whereHas('offerings', fn ($oq) => $oq->where('offerings.teacher_id', $teacherId))
                        ->orWhereHas('batch.offerings', fn ($bq) => $bq->where('offerings.teacher_id', $teacherId));
                });
            })
            ->when($search !== '', function ($q) use ($search): void {
                $q->where(fn ($sub) => $sub
                    ->where('student_code', 'like', "%{$search}%")
                    ->orWhere('name', 'like', "%{$search}%")
                    ->orWhere('phone', 'like', "%{$search}%"));
            })
            ->when($status !== '', fn ($q) => $q->where('status', $status))
            ->orderBy('student_code')
            ->paginate(20)
            ->withQueryString();

        return Inertia::render('students/index', [
            'students' => $students,
            'filters' => [
                'search' => $search,
                'status' => $status,
            ],
            'statuses' => array_map(
                static fn (StudentStatus $s): array => ['value' => $s->value, 'label' => $s->label()],
                StudentStatus::cases(),
            ),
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

    public function store(StoreStudentRequest $request): RedirectResponse
    {
        Student::query()->create($request->validated());

        return back()->with('success', 'Student created successfully.');
    }

    public function update(UpdateStudentRequest $request, Student $student): RedirectResponse
    {
        $student->update($request->validated());

        return back()->with('success', 'Student updated successfully.');
    }

    public function destroy(Student $student): RedirectResponse
    {
        Gate::authorize('delete', $student);
        $student->delete();

        return back()->with('success', 'Student deleted successfully.');
    }
}
