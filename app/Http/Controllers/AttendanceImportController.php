<?php

namespace App\Http\Controllers;

use App\Domain\Attendance\AttendanceWorkbookParser;
use App\Domain\Attendance\CommitAttendanceImportAction;
use App\Domain\Attendance\DemoAttendanceWorkbookGenerator;
use App\Domain\Attendance\PreviewAttendanceImportAction;
use App\Enums\UserRole;
use App\Http\Requests\AttendanceImportRequest;
use App\Models\ClassSession;
use App\Models\Offering;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class AttendanceImportController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', ClassSession::class);

        $user = $request->user();
        abort_if(
            $user instanceof User && $user->role->isReadOnly(),
            403,
            'Read-only users cannot import attendance sheets.',
        );

        return Inertia::render('attendance/import', [
            'offerings' => $this->offeringOptions($user),
            'preview' => null,
        ]);
    }

    public function downloadDemo(
        Request $request,
        DemoAttendanceWorkbookGenerator $generator,
    ): HttpResponse {
        Gate::authorize('viewAny', ClassSession::class);

        $user = $request->user();
        abort_if(
            $user instanceof User && $user->role->isReadOnly(),
            403,
            'Read-only users cannot download import templates.',
        );

        $offering = null;
        if ($request->filled('offering_id')) {
            $offering = Offering::query()->findOrFail($request->integer('offering_id'));
            Gate::authorize('view', $offering);
        } elseif ($user instanceof User && $user->role === UserRole::Teacher) {
            $offering = Offering::query()->forTeacher($user)->latest('id')->first();
        } else {
            $offering = Offering::query()->latest('id')->first();
        }

        $credit = $request->input('credit_mode') === AttendanceWorkbookParser::CREDIT_MODE_FIXED_2 ? 2 : 1;
        $file = $generator->generate($offering, $credit);

        return response($file['content'], 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="'.$file['filename'].'"',
        ]);
    }

    public function preview(
        AttendanceImportRequest $request,
        PreviewAttendanceImportAction $action,
    ): Response|JsonResponse {
        /** @var UploadedFile $file */
        $file = $request->file('file');
        $offering = Offering::query()->with(['batch', 'subject', 'semester'])->findOrFail($request->integer('offering_id'));
        $creditMode = (string) $request->input('credit_mode', AttendanceWorkbookParser::CREDIT_MODE_CELL_VALUE);
        $sheetName = $request->filled('sheet_name') ? (string) $request->input('sheet_name') : null;

        $preview = $action->execute($file->getRealPath(), $offering, $creditMode, $sheetName);

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json($preview);
        }

        return Inertia::render('attendance/import', [
            'offerings' => $this->offeringOptions($request->user()),
            'preview' => $preview,
        ]);
    }

    public function commit(
        AttendanceImportRequest $request,
        CommitAttendanceImportAction $action,
    ): RedirectResponse|JsonResponse {
        /** @var User $actor */
        $actor = $request->user();
        /** @var UploadedFile $file */
        $file = $request->file('file');
        $offering = Offering::query()->findOrFail($request->integer('offering_id'));
        $creditMode = (string) $request->input('credit_mode', AttendanceWorkbookParser::CREDIT_MODE_CELL_VALUE);
        $sheetName = $request->filled('sheet_name') ? (string) $request->input('sheet_name') : null;

        $result = $action->execute($file->getRealPath(), $offering, $actor, $creditMode, $sheetName);

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json($result);
        }

        return redirect()
            ->route('attendance.show', $offering)
            ->with('success', sprintf(
                'Imported [%s]: %d sessions created, %d updated, %d student records saved (%d skipped Follow Up sheets).',
                $result['sheet_name'],
                $result['sessions_created'],
                $result['sessions_updated'],
                $result['records_saved'],
                count($result['skipped_sheets']),
            ));
    }

    /**
     * @return list<array{id: int, label: string}>
     */
    private function offeringOptions(?User $user): array
    {
        $query = Offering::query()->with(['batch', 'subject', 'semester'])->latest('id');
        if ($user instanceof User && $user->role === UserRole::Teacher) {
            $query->forTeacher($user);
        }

        return array_values($query->get()->map(static fn (Offering $o): array => [
            'id' => $o->id,
            'label' => "{$o->batch->label} — {$o->subject->name} ({$o->semester->name})",
        ])->all());
    }
}
