<?php

namespace App\Http\Controllers;

use App\Enums\BatchStatus;
use App\Http\Requests\StoreBatchRequest;
use App\Http\Requests\UpdateBatchRequest;
use App\Models\Batch;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class BatchController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', Batch::class);

        $search = trim((string) $request->string('search'));
        $status = trim((string) $request->string('status'));

        $batches = Batch::query()
            ->withCount(['enrollments', 'offerings' => static fn ($classes) => $classes->main()])
            ->when($search !== '', function ($q) use ($search): void {
                $q->where(fn ($sub) => $sub
                    ->where('label', 'like', "%{$search}%")
                    ->orWhere('batch_number', 'like', "%{$search}%"));
            })
            ->when($status !== '', fn ($q) => $q->where('status', $status))
            ->orderByDesc('batch_number')
            ->paginate(20)
            ->withQueryString();

        return Inertia::render('batches/index', [
            'batches' => $batches,
            'filters' => [
                'search' => $search,
                'status' => $status,
            ],
            'statuses' => array_map(
                static fn (BatchStatus $s): array => ['value' => $s->value, 'label' => $s->label()],
                BatchStatus::cases(),
            ),
        ]);
    }

    public function store(StoreBatchRequest $request): RedirectResponse
    {
        Batch::query()->create($request->validated());

        return back()->with('success', 'Batch created successfully.');
    }

    public function update(UpdateBatchRequest $request, Batch $batch): RedirectResponse
    {
        $batch->update($request->validated());

        return back()->with('success', 'Batch updated successfully.');
    }

    public function destroy(Batch $batch): RedirectResponse
    {
        Gate::authorize('delete', $batch);
        $batch->delete();

        return back()->with('success', 'Batch deleted successfully.');
    }
}
