<?php

namespace App\Http\Controllers;

use App\Domain\Marks\ImportMarksSheetAction;
use App\Domain\Marks\SyncOfferingAttendanceAction;
use App\Domain\Results\BatchResultSheetBuilder;
use App\Domain\Results\GenerateSemesterResultsAction;
use App\Domain\Results\PublishResultSnapshotAction;
use App\Domain\Tabulation\MarksSheetDocumentBuilder;
use App\Enums\MarksWorkflowStatus;
use App\Enums\OfferingAssessmentType;
use App\Enums\ResultRunStatus;
use App\Http\Controllers\Concerns\RespondsWithSheets;
use App\Models\Batch;
use App\Models\Offering;
use App\Models\Program;
use App\Models\PublishedResultSnapshot;
use App\Models\ResultRun;
use App\Models\Semester;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

/**
 * Results for one batch: a semester, or the whole course across semesters.
 */
class ClassResultController extends Controller
{
    use RespondsWithSheets;

    public function index(Request $request, BatchResultSheetBuilder $builder): InertiaResponse
    {
        Gate::authorize('viewAny', ResultRun::class);

        $batches = Batch::query()->orderByDesc('batch_number')->get(['id', 'batch_number', 'label']);
        $batch = $batches->firstWhere('id', $request->integer('batch_id'))
            ?? Batch::query()->whereHas('offerings')->orderByDesc('batch_number')->first()
            ?? $batches->first();
        $semester = $this->semester($request);
        $programs = $batch !== null ? $this->programsOf($batch) : new Collection;
        $program = $request->has('program_id') ? $this->program($request) : $programs->first();

        return Inertia::render('results/index', [
            'batches' => $batches,
            'semesters' => Semester::query()->orderBy('sequence_order')->get(['id', 'name']),
            'programs' => $programs,
            'filters' => [
                'batch_id' => $batch?->id,
                'program_id' => $program?->id,
                'semester_id' => $semester?->id,
            ],
            'result' => $batch !== null ? $builder->build($batch, $semester, $program) : null,
            'published' => $batch !== null && $semester !== null ? $this->publishedSnapshot($batch, $semester, $program) : null,
            'abilities' => [
                'canImport' => Gate::allows('generate', ResultRun::class),
                'canPublish' => Gate::allows('publish', new ResultRun),
            ],
        ]);
    }

    public function export(Request $request, BatchResultSheetBuilder $builder): Response
    {
        Gate::authorize('viewAny', ResultRun::class);
        $document = $builder->document($this->batch($request), $this->semester($request), $this->program($request));

        return $this->xlsxDownload($document->name, $document);
    }

    public function print(Request $request, BatchResultSheetBuilder $builder): View
    {
        Gate::authorize('viewAny', ResultRun::class);

        return $this->printPage($builder->document($this->batch($request), $this->semester($request), $this->program($request)));
    }

    /**
     * One workbook with a Final mark sheet for every class that is still open.
     */
    public function demo(
        Request $request,
        BatchResultSheetBuilder $builder,
        MarksSheetDocumentBuilder $sheets,
        SyncOfferingAttendanceAction $syncAttendance,
    ): Response|RedirectResponse {
        Gate::authorize('generate', ResultRun::class);
        $batch = $this->batch($request);
        $open = $this->openClasses($builder, $batch, $this->semester($request), $this->program($request));

        if ($open->isEmpty()) {
            return back()->with('error', 'Every Final sheet of this result is already submitted, so there is nothing to fill in.');
        }

        /** @var User $user */
        $user = $request->user();
        $documents = [];
        foreach ($open as $class) {
            $syncAttendance->execute($class, $user);
            $documents[] = $sheets->demo($class);
        }

        return $this->xlsxDownload("demo {$batch->label} final marks", ...$documents);
    }

    public function import(Request $request, BatchResultSheetBuilder $builder, ImportMarksSheetAction $action): RedirectResponse
    {
        Gate::authorize('generate', ResultRun::class);
        $request->validate(
            ['file' => ['required', 'file', 'mimes:xlsx', 'max:15360']],
            ['file.mimes' => 'Please choose an Excel (.xlsx) file.'],
        );

        /** @var User $user */
        $user = $request->user();
        $result = $action->executeWorkbook(
            $this->openClasses($builder, $this->batch($request), $this->semester($request), $this->program($request)),
            $user,
            $request->file('file')->getRealPath(),
        );

        return back()->with('success', "Marks imported for {$result['classes']} class(es). Open each Final sheet to check and submit it.");
    }

    /**
     * Freeze the semester result. Transcripts and certificates are issued from this published copy.
     */
    public function publish(
        Request $request,
        BatchResultSheetBuilder $builder,
        GenerateSemesterResultsAction $generate,
        PublishResultSnapshotAction $publish,
    ): RedirectResponse {
        Gate::authorize('publish', new ResultRun);
        $data = $request->validate([
            'batch_id' => ['required', 'integer', 'exists:batches,id'],
            'semester_id' => ['required', 'integer', 'exists:semesters,id'],
            'program_id' => ['nullable', 'integer', 'exists:programs,id'],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);
        $batch = $this->batch($request);
        $semester = $this->semester($request);
        $program = $this->program($request);
        $classes = $builder->classes($batch, $semester, $program);

        if ($classes->isEmpty() || $classes->contains(
            static fn (Offering $class): bool => ! $class->marks_workflow_status->isApprovedForResults(),
        )) {
            throw ValidationException::withMessages([
                'publish' => 'Accept every Final sheet of this semester before publishing the result.',
            ]);
        }

        $missing = $builder->build($batch, $semester, $program)['missing'];
        if ($missing !== []) {
            throw ValidationException::withMessages([
                'publish' => 'These subjects of the course have no class yet: '.implode(', ', array_column($missing, 'subject')).'.',
            ]);
        }

        /** @var User $user */
        $user = $request->user();
        DB::transaction(function () use ($batch, $semester, $program, $user, $data, $generate, $publish): void {
            $run = ResultRun::query()->create([
                'batch_id' => $batch->id,
                'semester_id' => $semester?->id,
                'program_id' => $program?->id,
                'assessment_type' => OfferingAssessmentType::Final,
                'status' => ResultRunStatus::Pending,
                'generated_by' => $user->id,
            ]);
            $publish->execute($generate->execute($run), $user, $data['reason'] ?? null);
        });

        return back()->with('success', trim("{$batch->label} {$program?->code}")." {$semester?->name} result published.");
    }

    private function batch(Request $request): Batch
    {
        return Batch::query()->findOrFail($request->integer('batch_id'));
    }

    private function semester(Request $request): ?Semester
    {
        return $request->integer('semester_id') > 0
            ? Semester::query()->findOrFail($request->integer('semester_id'))
            : null;
    }

    private function program(Request $request): ?Program
    {
        return $request->integer('program_id') > 0
            ? Program::query()->findOrFail($request->integer('program_id'))
            : null;
    }

    /**
     * Courses with students in the batch, the ones that already have their own classes first.
     *
     * @return Collection<int, Program>
     */
    private function programsOf(Batch $batch): Collection
    {
        return Program::query()
            ->whereHas('enrollments', fn ($enrollments) => $enrollments->where('batch_id', $batch->id)->whereHas('student'))
            ->withCount(['offerings' => fn ($classes) => $classes->main()->where('batch_id', $batch->id)])
            ->orderByRaw('offerings_count > 0 desc')
            ->orderBy('code')
            ->get()
            ->map(static fn (Program $program): Program => $program->setVisible(['id', 'code', 'name']))
            ->toBase();
    }

    /**
     * @return Collection<int, Offering>
     */
    private function openClasses(BatchResultSheetBuilder $builder, Batch $batch, ?Semester $semester, ?Program $program): Collection
    {
        return $builder->classes($batch, $semester, $program)
            ->filter(static fn (Offering $class): bool => $class->marks_workflow_status === MarksWorkflowStatus::Draft)
            ->values()
            ->toBase();
    }

    /**
     * @return array{id: int, version: int, published_at: string}|null
     */
    private function publishedSnapshot(Batch $batch, Semester $semester, ?Program $program): ?array
    {
        $snapshot = PublishedResultSnapshot::query()
            ->where('batch_id', $batch->id)
            ->where('semester_id', $semester->id)
            ->where('program_id', $program?->id)
            ->where('assessment_type', OfferingAssessmentType::Final->value)
            ->where('is_current', true)
            ->first();

        return $snapshot !== null ? [
            'id' => $snapshot->id,
            'version' => $snapshot->version,
            'published_at' => $snapshot->published_at->timezone(config('app.institute_timezone'))->format('d M Y'),
        ] : null;
    }
}
