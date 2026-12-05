<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreTrackRequest;
use App\Http\Requests\UpdateTrackRequest;
use App\Models\Track;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;

class TrackController extends Controller
{
    public function store(StoreTrackRequest $request): RedirectResponse
    {
        Track::query()->create($request->validated());

        return back()->with('success', 'Track created successfully.');
    }

    public function update(UpdateTrackRequest $request, Track $track): RedirectResponse
    {
        $track->update($request->validated());

        return back()->with('success', 'Track updated successfully.');
    }

    public function destroy(Track $track): RedirectResponse
    {
        Gate::authorize('delete', $track);
        $track->delete();

        return back()->with('success', 'Track deleted successfully.');
    }
}
