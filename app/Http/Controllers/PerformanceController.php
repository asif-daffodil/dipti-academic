<?php

namespace App\Http\Controllers;

use App\Domain\Performance\PerformanceDashboardService;
use App\Enums\UserRole;
use App\Models\Batch;
use App\Models\Offering;
use App\Models\Program;
use App\Models\User;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PerformanceController extends Controller
{
    public function __invoke(Request $request, PerformanceDashboardService $dashboardService): Response
    {
        /** @var User $user */
        $user = $request->user();
        $payload = $dashboardService->build($user, $request->query());

        $offeringsQuery = Offering::query()->main()->with(['batch:id,label', 'subject:id,name', 'semester:id,name'])->latest('id');
        if ($user->role === UserRole::Teacher) {
            $offeringsQuery->forTeacher($user);
        }

        return Inertia::render('reports/performance', [
            'stats' => $payload['stats'],
            'recentOfferings' => $payload['recentOfferings'],
            'analytics' => $payload['analytics'],
            'filterOptions' => [
                'programs' => Program::query()->orderBy('code')->get(['id', 'code', 'name']),
                'batches' => Batch::query()->orderByDesc('batch_number')->get(['id', 'batch_number', 'label']),
                'offerings' => array_values($offeringsQuery->get()->map(static fn (Offering $o): array => [
                    'id' => $o->id,
                    'label' => "{$o->batch->label} — {$o->subject->name} ({$o->semester->name})",
                ])->all()),
            ],
        ]);
    }
}
