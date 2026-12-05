<?php

namespace App\Domain\FollowUp;

use App\Enums\FollowUpCaseStatus;
use App\Enums\FollowUpOutcomeCode;
use App\Models\FollowUpCase;
use App\Models\FollowUpLog;
use App\Models\Student;
use App\Models\User;
use App\Support\AuditContext;
use Illuminate\Support\Facades\DB;

final class ImportFollowUpSheetsAction
{
    public function __construct(
        private readonly FollowUpWorkbookParser $parser,
    ) {}

    /**
     * Dry-run preview for legacy 'Follow Up ...' workbook sheets.
     *
     * @return array<string, mixed>
     */
    public function preview(string $filePath): array
    {
        $parsed = $this->parser->parse($filePath);
        $codes = array_values(array_unique(array_column($parsed['entries'], 'student_code')));

        $studentsByCode = $codes !== []
            ? Student::query()->whereIn('student_code', $codes)->get()->keyBy('student_code')
            : collect();

        $matchedStudents = [];
        $unmatchedStudents = [];
        $logsTotal = 0;

        foreach ($parsed['entries'] as $entry) {
            $code = $entry['student_code'];
            $student = $studentsByCode->get($code);
            $logsTotal += count($entry['logs']);

            if ($student instanceof Student) {
                $matchedStudents[] = [
                    'sheet' => $entry['sheet'],
                    'row_number' => $entry['row_number'],
                    'student_id' => $student->id,
                    'student_code' => $code,
                    'student_name' => $student->name,
                    'logs' => $entry['logs'],
                ];
            } else {
                $unmatchedStudents[] = [
                    'sheet' => $entry['sheet'],
                    'row_number' => $entry['row_number'],
                    'student_code' => $code,
                    'student_name' => $entry['student_name'],
                    'logs_count' => count($entry['logs']),
                ];
            }
        }

        return [
            'sheets_scanned' => $parsed['sheets_scanned'],
            'follow_up_sheets' => $parsed['follow_up_sheets'],
            'skipped_sheets' => $parsed['skipped_sheets'],
            'matched_count' => count($matchedStudents),
            'unmatched_count' => count($unmatchedStudents),
            'logs_detected' => $logsTotal,
            'matched_entries' => $matchedStudents,
            'unmatched_entries' => $unmatchedStudents,
        ];
    }

    /**
     * Commit historical call logs from 'Follow Up ...' sheets idempotently into follow_up_cases and follow_up_logs.
     *
     * @return array{cases_created: int, logs_created: int, logs_skipped_duplicate: int, unmatched_students: int}
     */
    public function commit(string $filePath, User $actor, ?int $offeringId = null): array
    {
        $parsed = $this->parser->parse($filePath);
        $codes = array_values(array_unique(array_column($parsed['entries'], 'student_code')));

        $studentsByCode = $codes !== []
            ? Student::query()->with(['enrollments'])->whereIn('student_code', $codes)->get()->keyBy('student_code')
            : collect();

        $casesCreated = 0;
        $logsCreated = 0;
        $logsSkippedDuplicate = 0;
        $unmatched = 0;

        AuditContext::run('Imported legacy Follow Up sheet remarks into historical case logs', function () use (
            $parsed,
            $studentsByCode,
            $actor,
            $offeringId,
            &$casesCreated,
            &$logsCreated,
            &$logsSkippedDuplicate,
            &$unmatched,
        ): void {
            DB::transaction(function () use (
                $parsed,
                $studentsByCode,
                $actor,
                $offeringId,
                &$casesCreated,
                &$logsCreated,
                &$logsSkippedDuplicate,
                &$unmatched,
            ): void {
                foreach ($parsed['entries'] as $entry) {
                    $student = $studentsByCode->get($entry['student_code']);
                    if (! $student instanceof Student) {
                        $unmatched++;

                        continue;
                    }

                    $case = FollowUpCase::query()
                        ->where('student_id', $student->id)
                        ->where('status', '!=', FollowUpCaseStatus::Resolved->value)
                        ->latest('id')
                        ->first();

                    $latestLog = $entry['logs'][count($entry['logs']) - 1];
                    $latestOutcome = FollowUpOutcomeCode::from($latestLog['outcome_code']);

                    if (! $case instanceof FollowUpCase) {
                        $initialStatus = $latestOutcome === FollowUpOutcomeCode::Do
                            ? FollowUpCaseStatus::DropOutRisk
                            : FollowUpCaseStatus::InProgress;

                        $case = FollowUpCase::query()->create([
                            'student_id' => $student->id,
                            'enrollment_id' => $student->enrollments->sortByDesc('id')->first()?->id,
                            'offering_id' => $offeringId,
                            'assigned_to' => $actor->id,
                            'status' => $initialStatus,
                            'trigger_type' => 'legacy_import',
                            'summary_note' => "Imported historical follow-up logs from [{$entry['sheet']}].",
                            'opened_at' => $entry['logs'][0]['logged_at'] ?? now(),
                            'opened_by' => $actor->id,
                        ]);
                        $casesCreated++;
                    }

                    foreach ($entry['logs'] as $logItem) {
                        $exists = FollowUpLog::query()
                            ->where('follow_up_case_id', $case->id)
                            ->where('source_sheet', $entry['sheet'])
                            ->where('remarks', $logItem['remarks'])
                            ->when(
                                $logItem['logged_at'] !== null,
                                static fn ($q) => $q->whereDate('logged_at', $logItem['logged_at']),
                                static fn ($q) => $q->whereNull('logged_at'),
                            )
                            ->exists();

                        if ($exists) {
                            $logsSkippedDuplicate++;

                            continue;
                        }

                        FollowUpLog::query()->create([
                            'follow_up_case_id' => $case->id,
                            'logged_at' => $logItem['logged_at'],
                            'outcome_code' => FollowUpOutcomeCode::from($logItem['outcome_code']),
                            'remarks' => $logItem['remarks'],
                            'contacted_phone' => $entry['contact_phone'] ?? $student->phone,
                            'logged_by' => $actor->id,
                            'source' => 'legacy_import',
                            'source_sheet' => $entry['sheet'],
                        ]);
                        $logsCreated++;
                    }
                }
            });
        });

        return [
            'cases_created' => $casesCreated,
            'logs_created' => $logsCreated,
            'logs_skipped_duplicate' => $logsSkippedDuplicate,
            'unmatched_students' => $unmatched,
        ];
    }
}
