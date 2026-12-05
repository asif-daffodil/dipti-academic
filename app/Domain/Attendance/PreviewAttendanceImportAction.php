<?php

namespace App\Domain\Attendance;

use App\Domain\Offerings\OfferingRosterResolver;
use App\Enums\AttendanceStatus;
use App\Models\AttendanceMonthlySubmission;
use App\Models\ClassSession;
use App\Models\Enrollment;
use App\Models\Offering;
use Illuminate\Support\Carbon;

final class PreviewAttendanceImportAction
{
    public function __construct(
        private readonly AttendanceWorkbookParser $parser,
        private readonly OfferingRosterResolver $rosterResolver,
        private readonly OfferingAttendanceCountersService $countersService,
        private readonly AttendanceMarksCalculator $calculator,
    ) {}

    /**
     * Run a dry-run parse and reconcile the workbook against an offering's roster and existing sessions.
     *
     * @return array<string, mixed>
     */
    public function execute(
        string $filePath,
        Offering $offering,
        string $creditMode = AttendanceWorkbookParser::CREDIT_MODE_CELL_VALUE,
        ?string $targetSheetName = null,
    ): array {
        $parsed = $this->parser->parse($filePath, $creditMode, $targetSheetName);
        $sheetData = $parsed['sheet_data'];

        if ($sheetData === null) {
            return [
                'sheets_scanned' => $parsed['sheets_scanned'],
                'available_sheets' => $parsed['available_sheets'],
                'skipped_sheets' => $parsed['skipped_sheets'],
                'selected_sheet' => null,
                'credit_mode' => $creditMode,
                'metadata' => null,
                'reconciliation' => [
                    'students_in_file' => 0,
                    'matched_students' => 0,
                    'unmatched_students' => [],
                    'missing_from_file' => [],
                    'sessions_detected' => 0,
                    'held_credit_total' => 0.0,
                    'records_detected' => 0,
                    'locked_months_count' => 0,
                    'mismatches_count' => 0,
                    'counter_mismatches' => [],
                    'invalid_cells' => [],
                    'duplicate_students' => [],
                    'warnings' => [['sheet' => 'Workbook', 'row_number' => 1, 'message' => 'No importable attendance sheets found after skipping Follow Up sheets.']],
                ],
                'sessions_preview' => [],
                'students_preview' => [],
                'derived_counters' => $this->countersService->forOffering($offering),
            ];
        }

        $roster = $this->rosterResolver->resolve($offering);
        /** @var array<string, Enrollment> $rosterByCode */
        $rosterByCode = [];
        foreach ($roster as $enrollment) {
            $rosterByCode[strtoupper(trim($enrollment->student->student_code))] = $enrollment;
        }

        $existingSessionsByNumber = ClassSession::query()
            ->where('offering_id', $offering->id)
            ->pluck('id', 'session_number')
            ->all();

        $lockedMonths = AttendanceMonthlySubmission::query()
            ->where('offering_id', $offering->id)
            ->where('is_locked', true)
            ->pluck('year_month')
            ->all();

        $fallbackDate = Carbon::parse($sheetData['metadata']['start_date'] ?? now()->toDateString());
        $heldCreditTotal = 0.0;
        $sessionsPreview = [];
        $lockedMonthsCount = 0;

        foreach ($sheetData['sessions'] as $index => $sess) {
            $effectiveDate = $sess['session_date'] ?? $fallbackDate->copy()->addDays($index)->toDateString();
            $yearMonth = substr($effectiveDate, 0, 7);
            $isMonthLocked = in_array($yearMonth, $lockedMonths, true);
            if ($isMonthLocked) {
                $lockedMonthsCount++;
            }

            $presentCount = 0;
            $absentCount = 0;
            foreach ($sheetData['students'] as $stu) {
                $rec = $stu['records'][$sess['session_number']] ?? null;
                if ($rec === null || $rec['status'] === AttendanceStatus::Absent->value) {
                    $absentCount++;
                } else {
                    $presentCount++;
                }
            }

            $heldCreditTotal += (float) $sess['session_credit'];
            $sessionsPreview[] = [
                'session_number' => $sess['session_number'],
                'session_date' => $effectiveDate,
                'date_inferred' => $sess['session_date'] === null,
                'session_credit' => $sess['session_credit'],
                'duration_minutes' => $sess['duration_minutes'],
                'present_count' => $presentCount,
                'absent_count' => $absentCount,
                'already_exists' => isset($existingSessionsByNumber[$sess['session_number']]),
                'month_locked' => $isMonthLocked,
            ];
        }

        $componentMax = $this->calculator->resolveAttendanceComponentMax($offering) ?? 0.0;
        $offeringConfig = $offering->resolvedAttendanceConfig();

        $seenInFile = [];
        $matchedStudents = 0;
        $unmatchedStudents = [];
        $studentsPreview = [];
        $recordsDetected = 0;

        foreach ($sheetData['students'] as $stu) {
            $code = strtoupper(trim($stu['student_code']));
            $seenInFile[$code] = true;
            $matchedEnrollment = $rosterByCode[$code] ?? null;

            $attendedCredit = 0.0;
            foreach ($stu['records'] as $rec) {
                $attendedCredit += (float) $rec['credit'];
                $recordsDetected++;
            }

            if ($matchedEnrollment instanceof Enrollment) {
                $matchedStudents++;
            } else {
                $unmatchedStudents[] = [
                    'sheet' => $sheetData['sheet_name'],
                    'row_number' => $stu['row_number'],
                    'student_code' => $code,
                    'name' => $stu['name'],
                ];
            }

            $projected = $componentMax > 0
                ? $this->calculator->calculateScore($attendedCredit, $heldCreditTotal, $componentMax, $offeringConfig)['score']
                : 0.0;

            $studentsPreview[] = [
                'row_number' => $stu['row_number'],
                'student_code' => $code,
                'name' => $stu['name'],
                'matched' => $matchedEnrollment instanceof Enrollment,
                'enrollment_id' => $matchedEnrollment?->id,
                'enrollment_status' => $matchedEnrollment?->status->label(),
                'attended_credit' => round($attendedCredit, 2),
                'held_credit' => round($heldCreditTotal, 2),
                'projected_mark' => $projected,
            ];
        }

        $missingFromFile = [];
        foreach ($rosterByCode as $code => $enrollment) {
            if (! isset($seenInFile[$code])) {
                $missingFromFile[] = [
                    'enrollment_id' => $enrollment->id,
                    'student_code' => $code,
                    'student_name' => $enrollment->student->name,
                ];
            }
        }

        $derivedCounters = $this->countersService->forOffering($offering);
        $reported = $sheetData['reported_counters'];
        $counterMismatches = [];

        $checks = [
            'Total Stu.' => ['sheet' => $reported['total'], 'derived' => $derivedCounters['total']],
            'BT To' => ['sheet' => $reported['bt_to'], 'derived' => $derivedCounters['bt_to']],
            'BT From' => ['sheet' => $reported['bt_from'], 'derived' => $derivedCounters['bt_from']],
            'Dout' => ['sheet' => $reported['dout'], 'derived' => $derivedCounters['dout']],
        ];

        foreach ($checks as $metric => $pair) {
            if ($pair['sheet'] !== null && $pair['sheet'] !== $pair['derived']) {
                $counterMismatches[] = [
                    'sheet' => $sheetData['sheet_name'],
                    'metric' => $metric,
                    'sheet_value' => $pair['sheet'],
                    'derived_value' => $pair['derived'],
                ];
            }
        }

        $mismatchesCount = count($unmatchedStudents)
            + count($missingFromFile)
            + count($counterMismatches)
            + count($sheetData['invalid_cells'])
            + count($sheetData['duplicate_students']);

        return [
            'sheets_scanned' => $parsed['sheets_scanned'],
            'available_sheets' => $parsed['available_sheets'],
            'skipped_sheets' => $parsed['skipped_sheets'],
            'selected_sheet' => $sheetData['sheet_name'],
            'credit_mode' => $creditMode,
            'metadata' => $sheetData['metadata'],
            'derived_counters' => $derivedCounters,
            'reported_counters' => $reported,
            'component_max' => $componentMax,
            'reconciliation' => [
                'students_in_file' => count($sheetData['students']),
                'matched_students' => $matchedStudents,
                'unmatched_students' => $unmatchedStudents,
                'missing_from_file' => $missingFromFile,
                'sessions_detected' => count($sessionsPreview),
                'held_credit_total' => round($heldCreditTotal, 2),
                'records_detected' => $recordsDetected,
                'locked_months_count' => $lockedMonthsCount,
                'mismatches_count' => $mismatchesCount,
                'counter_mismatches' => $counterMismatches,
                'invalid_cells' => $sheetData['invalid_cells'],
                'duplicate_students' => $sheetData['duplicate_students'],
                'warnings' => $sheetData['warnings'],
            ],
            'sessions_preview' => $sessionsPreview,
            'students_preview' => $studentsPreview,
        ];
    }
}
