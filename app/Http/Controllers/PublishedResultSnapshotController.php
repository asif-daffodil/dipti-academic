<?php

namespace App\Http\Controllers;

use App\Domain\Results\PublishResultSnapshotAction;
use App\Domain\Results\ResultSheetPdfExporter;
use App\Domain\Results\ResultSheetXlsxExporter;
use App\Http\Requests\PublishResultSnapshotRequest;
use App\Models\PublishedResultSnapshot;
use App\Models\ResultRun;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

class PublishedResultSnapshotController extends Controller
{
    public function publish(
        PublishResultSnapshotRequest $request,
        ResultRun $resultRun,
        PublishResultSnapshotAction $action,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();
        $data = $request->validated();

        $snapshot = $action->execute(
            $resultRun,
            $actor,
            $data['republish_reason'] ?? null,
        );

        return back()->with('success', "Published immutable result snapshot v{$snapshot->version}.");
    }

    public function exportXlsx(PublishedResultSnapshot $snapshot, ResultSheetXlsxExporter $exporter): HttpResponse
    {
        Gate::authorize('view', $snapshot);

        $binary = $exporter->exportSnapshot($snapshot);

        return response($binary, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => "attachment; filename=\"published-result-v{$snapshot->version}-snapshot-{$snapshot->id}.xlsx\"",
        ]);
    }

    public function exportPdf(PublishedResultSnapshot $snapshot, ResultSheetPdfExporter $exporter): HttpResponse
    {
        Gate::authorize('view', $snapshot);

        $binary = $exporter->exportSnapshot($snapshot);

        return response($binary, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => "attachment; filename=\"published-result-v{$snapshot->version}-snapshot-{$snapshot->id}.pdf\"",
        ]);
    }
}
