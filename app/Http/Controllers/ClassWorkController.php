<?php

namespace App\Http\Controllers;

use App\Domain\Activities\ClassWorkSheetBuilder;
use App\Domain\Activities\ImportClassWorkAction;
use App\Domain\Activities\SaveClassWorkAction;
use App\Domain\Offerings\ClassHeaderBuilder;
use App\Enums\ClassWorkKind;
use App\Enums\MarksWorkflowStatus;
use App\Http\Controllers\Concerns\RespondsWithSheets;
use App\Http\Requests\SaveClassWorkItemRequest;
use App\Http\Requests\SaveClassWorkMarksRequest;
use App\Models\ClassActivity;
use App\Models\Offering;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * Class tests and assignments of one class, each on one simple mark sheet.
 */
class ClassWorkController extends Controller
{
    use RespondsWithSheets;

    public function __construct(
        private readonly ClassWorkSheetBuilder $sheetBuilder,
        private readonly SaveClassWorkAction $saveClassWork,
    ) {}

    public function show(Offering $offering, ClassWorkKind $kind, ClassHeaderBuilder $headerBuilder): InertiaResponse
    {
        $class = $this->viewable($offering);
        $isOpen = $class->marks_workflow_status === MarksWorkflowStatus::Draft;

        return Inertia::render('classes/work', [
            'classHeader' => $headerBuilder->build($class),
            'kind' => ['value' => $kind->value, 'label' => $kind->label(), 'singular' => $kind->singular()],
            'sheet' => $this->sheetBuilder->build($class, $kind),
            'isOpen' => $isOpen,
            'canEdit' => $isOpen && Gate::allows('create', [ClassActivity::class, $class]),
        ]);
    }

    public function save(SaveClassWorkMarksRequest $request, Offering $offering, ClassWorkKind $kind): RedirectResponse
    {
        $this->saveClassWork->saveMarks($offering, $kind, $this->currentUser($request), $request->validated('marks'));

        return back()->with('success', 'Marks saved.');
    }

    public function storeItem(SaveClassWorkItemRequest $request, Offering $offering, ClassWorkKind $kind): RedirectResponse
    {
        $this->saveClassWork->createItem($offering, $kind, $this->currentUser($request), $request->item());

        return back()->with('success', "{$kind->singular()} added. Type the marks in its column.");
    }

    public function updateItem(SaveClassWorkItemRequest $request, Offering $offering, ClassWorkKind $kind, ClassActivity $item): RedirectResponse
    {
        $this->saveClassWork->updateItem($this->itemOf($offering, $kind, $item), $this->currentUser($request), $request->item());

        return back()->with('success', "{$kind->singular()} changed.");
    }

    public function destroyItem(Request $request, Offering $offering, ClassWorkKind $kind, ClassActivity $item): RedirectResponse
    {
        Gate::authorize('delete', $item);
        $this->saveClassWork->deleteItem($this->itemOf($offering, $kind, $item), $kind, $this->currentUser($request));

        return back()->with('success', "{$kind->singular()} deleted.");
    }

    public function demo(Offering $offering, ClassWorkKind $kind): Response
    {
        Gate::authorize('create', [ClassActivity::class, $offering]);

        return $this->xlsxDownload("demo {$offering->subject->name} {$kind->label()}", $this->sheetBuilder->demo($offering, $kind));
    }

    public function import(Request $request, Offering $offering, ClassWorkKind $kind, ImportClassWorkAction $action): RedirectResponse
    {
        Gate::authorize('create', [ClassActivity::class, $offering]);
        $request->validate(
            ['file' => ['required', 'file', 'mimes:xlsx', 'max:15360']],
            ['file.mimes' => 'Please choose an Excel (.xlsx) file.'],
        );
        $count = $action->execute($offering, $kind, $this->currentUser($request), $request->file('file')->getRealPath());

        return back()->with('success', "{$kind->label()}: {$count} marks imported.");
    }

    public function export(Offering $offering, ClassWorkKind $kind): Response
    {
        $document = $this->sheetBuilder->document($this->viewable($offering), $kind);

        return $this->xlsxDownload($document->name, $document);
    }

    public function print(Offering $offering, ClassWorkKind $kind): View
    {
        return $this->printPage($this->sheetBuilder->document($this->viewable($offering), $kind));
    }

    private function viewable(Offering $offering): Offering
    {
        Gate::authorize('view', $offering);
        abort_if($offering->main_offering_id !== null, 404);

        return $offering;
    }

    private function itemOf(Offering $offering, ClassWorkKind $kind, ClassActivity $item): ClassActivity
    {
        abort_unless($item->offering_id === $offering->id && in_array($item->type, $kind->types(), true), 404);

        return $item;
    }

    private function currentUser(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
