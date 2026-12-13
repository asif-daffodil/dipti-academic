<?php

namespace App\Http\Controllers;

use App\Enums\UserRole;
use App\Http\Requests\StoreTeacherRequest;
use App\Http\Requests\UpdateTeacherRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class TeacherController extends Controller
{
    public function index(): Response
    {
        Gate::authorize('view-teachers');

        return Inertia::render('teachers/index', [
            'teachers' => User::query()
                ->where('role', UserRole::Teacher->value)
                ->withCount(['offerings as classes_count' => fn ($query) => $query->whereNull('main_offering_id')])
                ->orderBy('name')
                ->get(['id', 'name', 'email', 'phone', 'is_active']),
            'canManage' => Gate::allows('manage-teachers'),
        ]);
    }

    public function store(StoreTeacherRequest $request): RedirectResponse
    {
        $teacher = new User([
            ...$request->validated(),
            'role' => UserRole::Teacher,
            'is_active' => true,
        ]);
        $teacher->forceFill(['email_verified_at' => now()])->save();

        return back()->with('success', "{$teacher->name} can now sign in.");
    }

    public function update(UpdateTeacherRequest $request, User $teacher): RedirectResponse
    {
        $data = $request->validated();
        if (($data['password'] ?? null) === null) {
            unset($data['password']);
        }

        $teacher->update($data);

        if (! $teacher->is_active && config('session.driver') === 'database') {
            DB::table(config('session.table'))->where('user_id', $teacher->id)->delete();
        }

        return back()->with('success', "{$teacher->name} updated.");
    }
}
