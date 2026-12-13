<?php

namespace App\Http\Controllers;

use App\Domain\FollowUp\EvaluateAttendanceFollowUpsAction;
use App\Domain\Reports\AttendanceReportExporter;
use App\Domain\Reports\AttendanceReportService;
use App\Enums\OfferingShift;
use App\Enums\UserRole;
use App\Models\Batch;
use App\Models\ClassSession;
use App\Models\FollowUpCase;
use App\Models\Offering;
use App\Models\Program;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class ReportController extends Controller
{
    public function index(Request $request, AttendanceReportService $reportService): Response
    {
        Gate::authorize('viewAny', ClassSession::class);

        $user = $request->user();
        $report = $reportService->build($request->query(), $user);

        $offeringsQuery = Offering::query()->main()->with(['batch', 'subject', 'teacher'])->latest('id');
        if ($user instanceof User && $user->role === UserRole::Teacher) {
            $offeringsQuery->forTeacher($user);
        }

        return Inertia::render('reports/index', [
            'report' => $report,
            'filterOptions' => [
                'programs' => Program::query()->orderBy('code')->get(['id', 'code', 'name']),
                'batches' => Batch::query()->orderByDesc('batch_number')->get(['id', 'batch_number', 'label']),
                'offerings' => array_values($offeringsQuery->get()->map(static fn (Offering $o): array => [
                    'id' => $o->id,
                    'label' => "{$o->batch->label} — {$o->subject->name} ({$o->semester->name})",
                ])->all()),
                'teachers' => User::query()
                    ->where('role', UserRole::Teacher->value)
                    ->orderBy('name')
                    ->get(['id', 'name']),
                'shifts' => array_map(static fn (OfferingShift $s): array => [
                    'value' => $s->value,
                    'label' => $s->label(),
                ], OfferingShift::cases()),
            ],
            'canManageFollowUps' => $user?->can('create', FollowUpCase::class) ?? false,
        ]);
    }

    public function exportXlsx(
        Request $request,
        AttendanceReportService $reportService,
        AttendanceReportExporter $exporter,
    ): HttpResponse {
        Gate::authorize('viewAny', ClassSession::class);

        $report = $reportService->build($request->query(), $request->user());
        $binary = $exporter->toXlsx($report);

        return response($binary, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="attendance-reports.xlsx"',
        ]);
    }

    public function exportPdf(
        Request $request,
        AttendanceReportService $reportService,
        AttendanceReportExporter $exporter,
    ): HttpResponse {
        Gate::authorize('viewAny', ClassSession::class);

        $report = $reportService->build($request->query(), $request->user());
        $pdf = $exporter->toPdf($report);

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="attendance-reports.pdf"',
        ]);
    }

    public function syncFollowUps(
        Request $request,
        Offering $offering,
        EvaluateAttendanceFollowUpsAction $evaluator,
    ): RedirectResponse {
        Gate::authorize('create', FollowUpCase::class);

        $result = $evaluator->evaluateOffering($offering, $request->user());

        return back()->with(
            'success',
            "Follow-up scan complete: {$result['opened']} case(s) opened, {$result['auto_closed']} auto-closed.",
        );
    }
}
