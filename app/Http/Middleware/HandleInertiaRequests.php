<?php

namespace App\Http\Middleware;

use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\Batch;
use App\Models\Certificate;
use App\Models\ClassActivity;
use App\Models\ClassSession;
use App\Models\Enrollment;
use App\Models\FollowUpCase;
use App\Models\InstituteSetting;
use App\Models\Offering;
use App\Models\Program;
use App\Models\ResultRun;
use App\Models\Student;
use App\Models\Transcript;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user();
        $role = $user?->role;

        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'auth' => [
                'user' => $user !== null ? [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'role' => $role?->value,
                    'role_label' => $role?->label(),
                    'phone' => $user->phone,
                    'is_active' => $user->is_active,
                    'email_verified_at' => $user->email_verified_at,
                    'created_at' => $user->created_at,
                    'updated_at' => $user->updated_at,
                ] : null,
                'can' => $user !== null ? [
                    'manageCatalog' => $user->can('create', Program::class),
                    'editCatalog' => $user->can('update', new Program),
                    'viewStudents' => $role !== UserRole::Teacher ? $user->can('viewAny', Student::class) : false,
                    'createStudents' => $user->can('create', Student::class),
                    'importRoster' => $user->can('import', Student::class),
                    'manageOfferings' => $user->can('create', Offering::class),
                    'transferEnrollments' => $user->can('transfer', new Enrollment),
                    'viewResults' => $user->can('viewAny', ResultRun::class),
                    'generateResults' => $user->can('generate', ResultRun::class),
                    'publishResults' => $user->can('publish', new ResultRun),
                    'viewTranscripts' => $user->can('viewAny', Transcript::class),
                    'issueTranscripts' => $user->can('issue', Transcript::class),
                    'viewCertificates' => $user->can('viewAny', Certificate::class),
                    'issueCertificates' => $user->can('issue', Certificate::class),
                    'viewAuditLogs' => $user->can('viewAny', AuditLog::class),
                    'manageSettings' => $user->can('update', new InstituteSetting),
                    'viewTeachers' => $user->can('view-teachers'),
                    'viewCatalog' => $user->can('viewAny', Batch::class),
                    'viewReports' => $user->can('viewAny', ClassSession::class),
                    'viewActivities' => $user->can('viewAny', ClassActivity::class),
                    'viewFollowUps' => $user->can('viewAny', FollowUpCase::class),
                    'manageFollowUps' => $user->can('create', FollowUpCase::class),
                    'importAttendance' => $role !== null && ! $role->isReadOnly(),
                    'unlockMarks' => $role === UserRole::AcademicSection,
                    'isTeacher' => $role === UserRole::Teacher,
                    'isReadOnly' => $role?->isReadOnly() ?? false,
                ] : null,
                'notifications' => $user !== null ? $user->unreadNotifications()->latest()->limit(10)->get()->map(static fn ($n): array => [
                    'id' => $n->id,
                    'data' => $n->data,
                    'created_at' => $n->created_at?->diffForHumans(),
                ])->values()->all() : [],
                'unreadNotificationsCount' => $user !== null ? $user->unreadNotifications()->count() : 0,
            ],
            'flash' => [
                'success' => fn (): mixed => $request->session()->get('success'),
                'error' => fn (): mixed => $request->session()->get('error'),
            ],
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
        ];
    }
}
