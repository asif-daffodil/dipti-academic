<?php

namespace App\Http\Controllers;

use App\Domain\Activities\ClassActivityReportExporter;
use App\Domain\Activities\ClassActivityReportService;
use App\Enums\UserRole;
use App\Models\Batch;
use App\Models\ClassActivity;
use App\Models\Offering;
use App\Models\Program;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class ClassActivityReportController extends Controller
{
    public function index(Request $request, ClassActivityReportService $reportService): Response
    {
        Gate::authorize('viewAny', ClassActivity::class);

        $user = $request->user();
        $report = $reportService->build($request->query(), $user);

        $offeringsQuery = Offering::query()->main()->with(['batch', 'subject', 'semester'])->latest('id');
        if ($user instanceof User && $user->role === UserRole::Teacher) {
            $offeringsQuery->forTeacher($user);
        }

        return Inertia::render('reports/activities', [
            'report' => $report,
            'filterOptions' => [
                'programs' => Program::query()->orderBy('code')->get(['id', 'code', 'name']),
                'batches' => Batch::query()->orderByDesc('batch_number')->get(['id', 'batch_number', 'label']),
                'offerings' => array_values($offeringsQuery->get()->map(static fn (Offering $o): array => [
                    'id' => $o->id,
                    'label' => "{$o->batch->label} — {$o->subject->name} ({$o->semester->name})",
                ])->all()),
            ],
        ]);
    }

    public function exportXlsx(
        Request $request,
        ClassActivityReportService $reportService,
        ClassActivityReportExporter $exporter,
    ): HttpResponse {
        Gate::authorize('viewAny', ClassActivity::class);

        $report = $reportService->build($request->query(), $request->user());
        $binary = $exporter->toXlsx($report);

        return response($binary, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="class-activity-report.xlsx"',
        ]);
    }

    public function exportPdf(
        Request $request,
        ClassActivityReportService $reportService,
        ClassActivityReportExporter $exporter,
    ): HttpResponse {
        Gate::authorize('viewAny', ClassActivity::class);

        $report = $reportService->build($request->query(), $request->user());
        $pdf = $exporter->toPdf($report);

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="class-activity-report.pdf"',
        ]);
    }
}
