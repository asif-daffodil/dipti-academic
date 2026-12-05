<?php

namespace App\Http\Controllers;

use App\Domain\Tabulation\TabulationBuilder;
use App\Domain\Tabulation\TabulationDocxExporter;
use App\Domain\Tabulation\TabulationPdfExporter;
use App\Domain\Tabulation\TabulationXlsxExporter;
use App\Models\Offering;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

class OfferingTabulationController extends Controller
{
    public function show(Offering $offering, TabulationBuilder $builder): Response
    {
        Gate::authorize('exportTabulation', $offering);

        return Inertia::render('tabulations/show', [
            'offeringId' => $offering->id,
            'workflowStatus' => $offering->marks_workflow_status->label(),
            'tabulation' => $builder->build($offering),
        ]);
    }

    public function exportDocx(Offering $offering, TabulationDocxExporter $exporter): HttpResponse
    {
        Gate::authorize('exportTabulation', $offering);

        $binary = $exporter->export($offering);
        $filename = $this->filename($offering, 'docx');

        return response($binary, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ]);
    }

    public function exportXlsx(Offering $offering, TabulationXlsxExporter $exporter): HttpResponse
    {
        Gate::authorize('exportTabulation', $offering);

        $binary = $exporter->export($offering);
        $filename = $this->filename($offering, 'xlsx');

        return response($binary, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ]);
    }

    public function exportPdf(Offering $offering, TabulationPdfExporter $exporter): HttpResponse
    {
        Gate::authorize('exportTabulation', $offering);

        $binary = $exporter->export($offering);
        $filename = $this->filename($offering, 'pdf');

        return response($binary, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ]);
    }

    private function filename(Offering $offering, string $ext): string
    {
        $offering->loadMissing(['batch', 'subject']);
        $subjectSlug = Str::slug($offering->subject->name);
        $batchNum = $offering->batch->batch_number;

        return "tabulation-batch-{$batchNum}-{$subjectSlug}-{$offering->assessment_type->value}.{$ext}";
    }
}
