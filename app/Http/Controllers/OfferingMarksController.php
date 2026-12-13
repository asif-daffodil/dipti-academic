<?php

namespace App\Http\Controllers;

use App\Domain\Marks\ImportMarksSheetAction;
use App\Domain\Marks\SaveOfferingMarksAction;
use App\Domain\Marks\SyncLinkedMarksToFinalAction;
use App\Domain\Marks\SyncOfferingAttendanceAction;
use App\Domain\Marks\TransitionOfferingMarksAction;
use App\Domain\Offerings\ClassHeaderBuilder;
use App\Domain\Offerings\OfferingRosterResolver;
use App\Domain\Tabulation\MarksSheetDocumentBuilder;
use App\Enums\MarksWorkflowStatus;
use App\Enums\OfferingAssessmentType;
use App\Http\Controllers\Concerns\RespondsWithSheets;
use App\Http\Requests\ImportMarksSheetRequest;
use App\Http\Requests\SaveOfferingMarksRequest;
use App\Http\Requests\TransitionOfferingMarksRequest;
use App\Models\AssessmentMark;
use App\Models\Enrollment;
use App\Models\Offering;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class OfferingMarksController extends Controller
{
    use RespondsWithSheets;

    /**
     * The Mid or Final mark sheet of one class.
     */
    public function edit(
        Request $request,
        Offering $offering,
        ClassHeaderBuilder $headerBuilder,
        OfferingRosterResolver $rosterResolver,
        SyncOfferingAttendanceAction $syncAttendance,
        SyncLinkedMarksToFinalAction $syncLinkedMarks,
    ): Response {
        Gate::authorize('view', $offering);

        /** @var User $user */
        $user = $request->user();
        $status = $offering->marks_workflow_status;
        $isOpen = $status === MarksWorkflowStatus::Draft;
        $canEdit = $isOpen && $user->can('enterMarks', $offering);
        $scheme = $offering->resolveEffectiveScheme();

        if ($canEdit && $scheme !== null) {
            $syncAttendance->execute($offering, $user);
            $syncLinkedMarks->execute($offering, $user);
        }

        $marks = AssessmentMark::query()->where('offering_id', $offering->id)->get()->keyBy('enrollment_id');
        $linked = $syncLinkedMarks->linkedScoresFor($offering);
        $definition = $scheme->definition ?? [];

        $components = [];
        foreach ($definition['components'] ?? [] as $key => $component) {
            $label = (string) ($component['label'] ?? $key);
            $isAttendance = str_contains(strtolower($label), 'attendance');
            $components[] = [
                'key' => (string) $key,
                'label' => $label,
                'max' => (float) ($component['max'] ?? 0),
                'source' => match (true) {
                    $isAttendance && $marks->contains(static fn (AssessmentMark $mark): bool => $mark->attendance_auto_score !== null) => 'attendance',
                    isset($linked[$key]) => (string) $key,
                    default => null,
                },
            ];
        }

        $rows = $rosterResolver->resolve($offering)->map(static function (Enrollment $enrollment) use ($marks): array {
            $mark = $marks->get($enrollment->id);

            return [
                'enrollment_id' => $enrollment->id,
                'student_code' => $enrollment->student->student_code,
                'student_name' => $enrollment->student->name,
                'left_as' => $enrollment->status->marksCode(),
                'status_code' => $mark?->status_code,
                'scores' => (object) ($mark->component_scores ?? []),
                'total' => $mark?->total_score,
                'grade' => $mark?->grade,
                'passed' => $mark?->passed,
            ];
        })->values();

        $lastNote = $offering->workflowLogs()->with('actor')->latest('id')->first();

        return Inertia::render('classes/marks', [
            'classHeader' => $headerBuilder->build($offering),
            'sheet' => [
                'id' => $offering->id,
                'exam' => $offering->assessment_type === OfferingAssessmentType::MidTerm ? 'mid' : 'final',
                'status' => $status->value,
                'label' => $status->simpleLabel(),
                'note' => $isOpen ? $offering->workflow_comment : null,
                'last_change' => $lastNote !== null
                    ? ($lastNote->actor->name ?? 'System').', '.$lastNote->created_at?->timezone(config('app.institute_timezone'))->format('d M Y, h:i A')
                    : null,
            ],
            'components' => $components,
            'totalMax' => array_sum(array_column($components, 'max')),
            'totalIsSum' => count($definition['groups'] ?? []) === 1,
            'codes' => array_map(strval(...), array_keys($definition['special_statuses'] ?? [])),
            'rows' => $rows,
            'abilities' => [
                'canEdit' => $canEdit,
                'canSubmit' => $isOpen && $user->can('submitMarks', $offering),
                'canAccept' => in_array($status, [MarksWorkflowStatus::Submitted, MarksWorkflowStatus::Verified], true)
                    && $user->can('acceptMarks', $offering),
                'canReturn' => in_array($status, [MarksWorkflowStatus::Submitted, MarksWorkflowStatus::Verified, MarksWorkflowStatus::Approved], true)
                    && $user->can('returnMarks', $offering),
                'canUnlock' => $status === MarksWorkflowStatus::Locked && $user->can('unlock', $offering),
            ],
        ]);
    }

    public function demo(
        Request $request,
        Offering $offering,
        MarksSheetDocumentBuilder $sheets,
        SyncOfferingAttendanceAction $syncAttendance,
    ): HttpResponse {
        Gate::authorize('enterMarks', $offering);

        if ($offering->marks_workflow_status === MarksWorkflowStatus::Draft) {
            /** @var User $user */
            $user = $request->user();
            $syncAttendance->execute($offering, $user);
        }

        return $this->xlsxDownload($sheets->filename($offering, 'demo marks'), $sheets->demo($offering));
    }

    public function import(
        ImportMarksSheetRequest $request,
        Offering $offering,
        ImportMarksSheetAction $action,
    ): RedirectResponse {
        /** @var User $user */
        $user = $request->user();
        $count = $action->execute($offering, $user, $request->file('file')->getRealPath());

        return back()->with('success', "Marks imported for {$count} student(s). Check them, then submit.");
    }

    public function save(
        SaveOfferingMarksRequest $request,
        Offering $offering,
        SaveOfferingMarksAction $action,
    ): JsonResponse|RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();
        $data = $request->validated();

        $saved = $action->execute(
            $offering,
            $actor,
            $data['entries'],
            $data['audit_reason'] ?? null,
        );

        $computed = array_map(static fn (AssessmentMark $mark): array => [
            'enrollment_id' => $mark->enrollment_id,
            'component_scores' => $mark->component_scores,
            'status_code' => $mark->status_code,
            'attendance_auto_score' => $mark->attendance_auto_score,
            'attendance_override_reason' => $mark->attendance_override_reason,
            'computed_result' => $mark->computed_result,
            'total_score' => $mark->total_score,
            'grade' => $mark->grade,
            'passed' => $mark->passed,
        ], $saved);

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json([
                'saved_at' => now()->toIso8601String(),
                'marks' => $computed,
            ]);
        }

        return back()->with('success', 'Marks saved.');
    }

    public function syncAttendance(
        Request $request,
        Offering $offering,
        SyncOfferingAttendanceAction $action,
    ): RedirectResponse|JsonResponse {
        Gate::authorize('enterMarks', $offering);
        /** @var User $actor */
        $actor = $request->user();

        $summary = $action->execute($offering, $actor, $request->boolean('overwrite_manual'));

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json($summary);
        }

        return back()->with('success', "Attendance provider sync finished ({$summary['synced_count']} rows updated).");
    }

    public function transition(
        TransitionOfferingMarksRequest $request,
        Offering $offering,
        TransitionOfferingMarksAction $action,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();
        $data = $request->validated();

        $action->execute(
            $offering,
            $actor,
            (string) $data['action'],
            $data['comment'] ?? null,
        );

        return back()->with('success', match ($data['action']) {
            'submit' => 'Sheet submitted to the office.',
            'accept', 'approve' => 'Sheet accepted.',
            'return' => 'Sheet sent back to the teacher.',
            default => 'Sheet updated.',
        });
    }
}
