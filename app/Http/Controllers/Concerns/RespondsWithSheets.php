<?php

namespace App\Http\Controllers\Concerns;

use App\Domain\Sheets\SheetDocument;
use App\Domain\Sheets\SheetXlsxExporter;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Response;
use Illuminate\Support\Str;

trait RespondsWithSheets
{
    protected function xlsxDownload(string $filename, SheetDocument ...$documents): Response
    {
        return response(app(SheetXlsxExporter::class)->export(...$documents), 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="'.Str::slug($filename).'.xlsx"',
        ]);
    }

    protected function printPage(SheetDocument ...$documents): View
    {
        return view('print.sheet', ['documents' => array_values($documents)]);
    }
}
