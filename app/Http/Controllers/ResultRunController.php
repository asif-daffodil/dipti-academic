<?php

namespace App\Http\Controllers;

use App\Domain\Results\GenerateSemesterResultsAction;
use App\Domain\Results\ResultSheetPdfExporter;
use App\Domain\Results\ResultSheetXlsxExporter;
use App\Enums\OfferingAssessmentType;
use App\Enums\ResultRunStatus;
use App\Http\Requests\GenerateResultRunRequest;
use App\Jobs\GenerateSemesterResultsJob;
use App\Models\AssessmentScheme;
use App\Models\Batch;
use App\Models\Program;
use App\Models\PublishedResultSnapshot;
use App\Models\ResultRun;
use App\Models\Semester;
use App\Models\Student;
use App\Models\StudentSemesterResult;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

class ResultRunController extends Controller
{
    public function index(Request $request, GenerateSemesterResultsAction $action): Response
    {
        Gate::authorize('viewAny', ResultRun::class);

        $batchId = $request->integer('batch_id');
        $semesterId = $request->integer('semester_id');
        $programId = $request->integer('program_id') ?: null;
        $typeRaw = (string) $request->string('assessment_type', OfferingAssessmentType::Final->value);
        $assessmentType = OfferingAssessmentType::tryFrom($typeRaw) ?? OfferingAssessmentType::Final;
        $runId = $request->integer('run_id');

        $readiness = ($batchId > 0 && $semesterId > 0)
            ? $action->inspectReadiness($batchId, $semesterId, $assessmentType, $programId)
            : null;

        $runs = ResultRun::query()
            ->with(['batch', 'semester', 'program', 'generatedBy', 'publishedSnapshots'])
            ->when($batchId > 0, fn ($q) => $q->where('batch_id', $batchId))
            ->when($semesterId > 0, fn ($q) => $q->where('semester_id', $semesterId))
            ->latest('id')
            ->limit(25)
            ->get();

        $activeRun = $runId > 0
            ? ResultRun::query()->with(['batch', 'semester', 'program', 'assessmentScheme', 'studentSemesterResults.student', 'publishedSnapshots'])->find($runId)
            : $runs->first();

        if ($activeRun instanceof ResultRun && ! $activeRun->relationLoaded('studentSemesterResults')) {
            $activeRun->load(['assessmentScheme', 'studentSemesterResults.student', 'publishedSnapshots']);
        }

        $snapshots = PublishedResultSnapshot::query()
            ->with(['batch', 'semester', 'program', 'publishedBy'])
            ->latest('id')
            ->limit(25)
            ->get();

        return Inertia::render('results/index', [
            'filters' => [
                'batch_id' => $batchId > 0 ? $batchId : null,
                'semester_id' => $semesterId > 0 ? $semesterId : null,
                'program_id' => $programId,
                'assessment_type' => $assessmentType->value,
                'run_id' => $activeRun?->id,
            ],
            'readiness' => $readiness,
            'runs' => $runs,
            'activeRun' => $activeRun,
            'snapshots' => $snapshots,
            'batches' => Batch::query()->orderByDesc('batch_number')->get(['id', 'batch_number', 'label']),
            'semesters' => Semester::query()->orderBy('sequence_order')->get(['id', 'code', 'name']),
            'programs' => Program::query()->orderBy('code')->get(['id', 'code', 'name']),
            'schemes' => AssessmentScheme::query()->active()->orderBy('code')->get(['id', 'code', 'name', 'version']),
            'assessmentTypes' => array_map(
                static fn (OfferingAssessmentType $t): array => ['value' => $t->value, 'label' => $t->label()],
                OfferingAssessmentType::cases(),
            ),
        ]);
    }

    public function generate(GenerateResultRunRequest $request): RedirectResponse
    {
        $data = $request->validated();

        $run = ResultRun::query()->updateOrCreate(
            [
                'batch_id' => (int) $data['batch_id'],
                'semester_id' => (int) $data['semester_id'],
                'program_id' => $data['program_id'] ?? null,
                'assessment_type' => $data['assessment_type'],
                'status' => ResultRunStatus::Pending->value,
            ],
            [
                'assessment_scheme_id' => $data['assessment_scheme_id'] ?? null,
                'generated_by' => $request->user()?->id,
            ],
        );

        GenerateSemesterResultsJob::dispatch($run->id);

        return redirect()
            ->route('results.index', [
                'batch_id' => $run->batch_id,
                'semester_id' => $run->semester_id,
                'program_id' => $run->program_id,
                'assessment_type' => $run->assessment_type->value,
                'run_id' => $run->id,
            ])
            ->with('success', 'Semester result computation queued.');
    }

    public function showStudentResult(ResultRun $resultRun, Student $student): Response
    {
        Gate::authorize('view', $resultRun);

        $resultRun->loadMissing(['batch', 'semester', 'program']);
        $studentResult = StudentSemesterResult::query()
            ->where('result_run_id', $resultRun->id)
            ->where('student_id', $student->id)
            ->firstOrFail();

        return Inertia::render('results/student', [
            'resultRun' => $resultRun,
            'student' => $student,
            'studentResult' => $studentResult,
        ]);
    }

    public function exportXlsx(ResultRun $resultRun, ResultSheetXlsxExporter $exporter): HttpResponse
    {
        Gate::authorize('view', $resultRun);

        $binary = $exporter->exportRun($resultRun);

        return response($binary, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => "attachment; filename=\"result-run-{$resultRun->id}.xlsx\"",
        ]);
    }

    public function exportPdf(ResultRun $resultRun, ResultSheetPdfExporter $exporter): HttpResponse
    {
        Gate::authorize('view', $resultRun);

        $binary = $exporter->exportRun($resultRun);

        return response($binary, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => "attachment; filename=\"result-run-{$resultRun->id}.pdf\"",
        ]);
    }
}
