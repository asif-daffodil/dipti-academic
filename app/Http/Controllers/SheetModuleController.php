<?php

namespace App\Http\Controllers;

use App\Domain\Sheets\SheetModule;
use App\Domain\Sheets\SheetModuleRegistry;
use App\Http\Controllers\Concerns\RespondsWithSheets;
use App\Http\Requests\ImportSheetRequest;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;

/**
 * Demo sheet, Excel export, print and import for every list in the app.
 */
class SheetModuleController extends Controller
{
    use RespondsWithSheets;

    public function __construct(
        private readonly SheetModuleRegistry $registry,
    ) {}

    public function demo(Request $request, string $module): Response
    {
        $sheetModule = $this->registry->find($module);
        abort_unless($sheetModule->canImport($this->currentUser($request)), 403);

        return $this->xlsxDownload("demo {$module}", $sheetModule->demo());
    }

    public function export(Request $request, string $module): Response
    {
        $document = $this->viewable($request, $module)->document($this->currentUser($request), $request->query());

        return $this->xlsxDownload("{$module} ".now()->toDateString(), $document);
    }

    public function print(Request $request, string $module): View
    {
        return $this->printPage(
            $this->viewable($request, $module)->document($this->currentUser($request), $request->query()),
        );
    }

    public function import(ImportSheetRequest $request, string $module): RedirectResponse
    {
        /** @var UploadedFile $file */
        $file = $request->file('file');

        $message = $request->sheetModule()->import(
            $file->getRealPath(),
            $file->getClientOriginalName(),
            $request->safe()->except('file'),
        );

        return back()->with('success', $message);
    }

    private function viewable(Request $request, string $module): SheetModule
    {
        $sheetModule = $this->registry->find($module);
        abort_unless($sheetModule->canView($this->currentUser($request)), 403);

        return $sheetModule;
    }

    private function currentUser(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
