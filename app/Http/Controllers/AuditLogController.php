<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class AuditLogController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', AuditLog::class);

        $search = trim((string) $request->string('search'));
        $event = trim((string) $request->string('event'));

        $logs = AuditLog::query()
            ->with('user:id,name,email,role')
            ->when($search !== '', function ($q) use ($search): void {
                $q->where(fn ($sub) => $sub
                    ->where('auditable_type', 'like', "%{$search}%")
                    ->orWhere('reason', 'like', "%{$search}%")
                    ->orWhere('event', 'like', "%{$search}%"));
            })
            ->when($event !== '', fn ($q) => $q->where('event', $event))
            ->latest('id')
            ->paginate(30)
            ->withQueryString();

        return Inertia::render('audit-logs/index', [
            'logs' => $logs,
            'filters' => [
                'search' => $search,
                'event' => $event,
            ],
        ]);
    }
}
