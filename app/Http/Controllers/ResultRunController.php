<?php

namespace App\Http\Controllers;

use App\Domain\Results\ResultSheetPdfExporter;
use App\Domain\Results\ResultSheetXlsxExporter;
use App\Enums\ResultRunStatus;
use App\Http\Requests\GenerateResultRunRequest;
use App\Jobs\GenerateSemesterResultsJob;
use App\Models\ResultRun;
use App\Models\Student;
use App\Models\StudentSemesterResult;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

class ResultRunController extends Controller
{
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
