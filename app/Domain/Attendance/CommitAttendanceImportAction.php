<?php

namespace App\Domain\Attendance;

use App\Domain\FollowUp\EvaluateAttendanceFollowUpsAction;
use App\Domain\Offerings\OfferingRosterResolver;
use App\Enums\AttendanceStatus;
use App\Enums\ClassSessionStatus;
use App\Models\AttendanceMonthlySubmission;
use App\Models\AttendanceRecord;
use App\Models\ClassSession;
use App\Models\Enrollment;
use App\Models\Offering;
use App\Models\User;
use App\Support\AuditContext;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class CommitAttendanceImportAction
{
    public function __construct(
        private readonly AttendanceWorkbookParser $parser,
        private readonly OfferingRosterResolver $rosterResolver,
        private readonly EvaluateAttendanceFollowUpsAction $followUpEvaluator,
    ) {}

    /**
     * Persist parsed sessions and attendance records for matched offering enrollments, enforcing monthly locks.
     *
     * @return array{
     *     sheet_name: string,
     *     sessions_created: int,
     *     sessions_updated: int,
     *     records_saved: int,
     *     skipped_unmatched: int,
     *     skipped_locked_sessions: int,
     *     skipped_sheets: list<array{sheet: string, reason: string}>
     * }
     */
    public function execute(
        string $filePath,
        Offering $offering,
        User $actor,
        string $creditMode = AttendanceWorkbookParser::CREDIT_MODE_CELL_VALUE,
        ?string $targetSheetName = null,
    ): array {
        $parsed = $this->parser->parse($filePath, $creditMode, $targetSheetName);
        $sheetData = $parsed['sheet_data'];

        if ($sheetData === null || $sheetData['sessions'] === []) {
            throw ValidationException::withMessages([
                'file' => 'No importable attendance sessions were found in the selected worksheet.',
            ]);
        }

        if ($sheetData['invalid_cells'] !== []) {
            $firstErr = $sheetData['invalid_cells'][0];
            throw ValidationException::withMessages([
                'file' => "Workbook contains unrecognized attendance value [{$firstErr['value']}] at row {$firstErr['row_number']} ({$firstErr['student_code']}).",
            ]);
        }

        $roster = $this->rosterResolver->resolve($offering);
        /** @var array<string, Enrollment> $rosterByCode */
        $rosterByCode = [];
        foreach ($roster as $enrollment) {
            $rosterByCode[strtoupper(trim($enrollment->student->student_code))] = $enrollment;
        }

        $lockedMonths = AttendanceMonthlySubmission::query()
            ->where('offering_id', $offering->id)
            ->where('is_locked', true)
            ->pluck('year_month')
            ->all();

        $fallbackDate = Carbon::parse($sheetData['metadata']['start_date'] ?? now()->toDateString());
        $now = now();

        $sessionsCreated = 0;
        $sessionsUpdated = 0;
        $recordsSaved = 0;
        $skippedUnmatched = 0;
        $skippedLockedSessions = 0;

        foreach ($sheetData['students'] as $stu) {
            $code = strtoupper(trim($stu['student_code']));
            if (! isset($rosterByCode[$code])) {
                $skippedUnmatched++;
            }
        }

        $auditReason = "Imported attendance from worksheet [{$sheetData['sheet_name']}] (credit mode: {$creditMode})";

        AuditContext::run($auditReason, function () use (
            $offering,
            $actor,
            $sheetData,
            $rosterByCode,
            $lockedMonths,
            $fallbackDate,
            $now,
            &$sessionsCreated,
            &$sessionsUpdated,
            &$recordsSaved,
            &$skippedLockedSessions,
        ): void {
            DB::transaction(function () use (
                $offering,
                $actor,
                $sheetData,
                $rosterByCode,
                $lockedMonths,
                $fallbackDate,
                $now,
                &$sessionsCreated,
                &$sessionsUpdated,
                &$recordsSaved,
                &$skippedLockedSessions,
            ): void {
                foreach ($sheetData['sessions'] as $index => $sess) {
                    $effectiveDate = $sess['session_date'] ?? $fallbackDate->copy()->addDays($index)->toDateString();
                    $yearMonth = substr($effectiveDate, 0, 7);

                    if (in_array($yearMonth, $lockedMonths, true)) {
                        $skippedLockedSessions++;

                        continue;
                    }

                    $session = ClassSession::query()
                        ->where('offering_id', $offering->id)
                        ->where('session_number', $sess['session_number'])
                        ->first();

                    if ($session instanceof ClassSession) {
                        $session->update([
                            'session_date' => $effectiveDate,
                            'duration_minutes' => $sess['duration_minutes'],
                            'status' => ClassSessionStatus::Held,
                            'session_credit' => $sess['session_credit'],
                            'updated_by' => $actor->id,
                        ]);
                        $sessionsUpdated++;
                    } else {
                        $session = ClassSession::query()->create([
                            'offering_id' => $offering->id,
                            'session_date' => $effectiveDate,
                            'session_number' => $sess['session_number'],
                            'duration_minutes' => $sess['duration_minutes'],
                            'topic' => "Imported ({$sheetData['sheet_name']} #{$sess['session_number']})",
                            'status' => ClassSessionStatus::Held,
                            'session_credit' => $sess['session_credit'],
                            'marked_at' => $now,
                            'created_by' => $actor->id,
                            'updated_by' => $actor->id,
                        ]);
                        $sessionsCreated++;
                    }

                    foreach ($sheetData['students'] as $stu) {
                        $code = strtoupper(trim($stu['student_code']));
                        $enrollment = $rosterByCode[$code] ?? null;
                        if (! $enrollment instanceof Enrollment) {
                            continue;
                        }

                        $rec = $stu['records'][$sess['session_number']] ?? [
                            'status' => AttendanceStatus::Absent->value,
                            'credit' => 0.0,
                        ];

                        AttendanceRecord::query()->updateOrCreate(
                            [
                                'class_session_id' => $session->id,
                                'enrollment_id' => $enrollment->id,
                            ],
                            [
                                'status' => AttendanceStatus::from($rec['status']),
                                'credit' => $rec['credit'],
                                'remarks' => $stu['raw_class_status'],
                                'marked_by' => $actor->id,
                                'marked_at' => $now,
                            ],
                        );
                        $recordsSaved++;
                    }
                }
            });
        });

        $this->followUpEvaluator->evaluateOffering($offering, $actor);

        return [
            'sheet_name' => $sheetData['sheet_name'],
            'sessions_created' => $sessionsCreated,
            'sessions_updated' => $sessionsUpdated,
            'records_saved' => $recordsSaved,
            'skipped_unmatched' => $skippedUnmatched,
            'skipped_locked_sessions' => $skippedLockedSessions,
            'skipped_sheets' => $parsed['skipped_sheets'],
        ];
    }
}
