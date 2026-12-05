<?php

namespace App\Domain\Attendance;

use App\Enums\AttendanceStatus;
use App\Support\Spreadsheets\XlsxReader;
use App\Support\StudentCodeParser;
use Carbon\CarbonImmutable;
use RuntimeException;

/**
 * Parses multi-sheet DIPTI attendance workbooks (e.g. 91st Batch Attendance.xlsx):
 * - Automatically skips 'Follow Up' sheets and logs them as skipped.
 * - Detects metadata header block, Student Status counters, session date row, and header row (row 10, 12, etc.).
 * - Ignores trailing summary columns (Total Classes, Attendance Marks, Class Status).
 * - Resolves swapped Student Name vs Student ID columns and mid-sheet horizontal shifts via ID pattern matching.
 * - Supports configurable per-class credit mapping (cell_value, fixed_1, fixed_2).
 */
final class AttendanceWorkbookParser
{
    public const string CREDIT_MODE_CELL_VALUE = 'cell_value';

    public const string CREDIT_MODE_FIXED_1 = 'fixed_1';

    public const string CREDIT_MODE_FIXED_2 = 'fixed_2';

    /**
     * @return array{
     *     sheets_scanned: list<string>,
     *     available_sheets: list<string>,
     *     skipped_sheets: list<array{sheet: string, reason: string}>,
     *     selected_sheet: ?string,
     *     sheet_data: ?array{
     *         sheet_name: string,
     *         metadata: array{
     *             teacher_name: ?string,
     *             course: ?string,
     *             subject: ?string,
     *             batch: ?string,
     *             shift: ?string,
     *             schedule: ?string,
     *             course_duration: ?string,
     *             class_duration: ?string,
     *             duration_minutes: int,
     *             start_date: ?string
     *         },
     *         reported_counters: array{total: ?int, bt_to: ?int, bt_from: ?int, dout: ?int},
     *         sessions: list<array{
     *             col_index: int,
     *             session_number: int,
     *             session_date: ?string,
     *             session_credit: float,
     *             duration_minutes: int
     *         }>,
     *         students: list<array{
     *             row_number: int,
     *             student_code: string,
     *             name: string,
     *             raw_class_status: ?string,
     *             records: array<int, array{status: string, credit: float}>
     *         }>,
     *         invalid_cells: list<array{sheet: string, row_number: int, student_code: string, session_number: int, value: string, message: string}>,
     *         duplicate_students: list<array{sheet: string, row_number: int, student_code: string}>,
     *         warnings: list<array{sheet: string, row_number: int, message: string}>
     *     }
     * }
     */
    public function parse(
        string $path,
        string $creditMode = self::CREDIT_MODE_CELL_VALUE,
        ?string $targetSheetName = null,
    ): array {
        if (! is_file($path)) {
            throw new RuntimeException("Attendance workbook not found at [{$path}].");
        }

        $reader = new XlsxReader($path);
        $allSheets = $reader->sheetNames();

        $skippedSheets = [];
        $availableSheets = [];

        foreach ($allSheets as $sheetName) {
            if ($this->isFollowUpSheet($sheetName)) {
                $skippedSheets[] = [
                    'sheet' => $sheetName,
                    'reason' => "Skipped 'Follow Up' sheet.",
                ];

                continue;
            }
            $availableSheets[] = $sheetName;
        }

        $selectedSheet = null;
        if ($targetSheetName !== null && $targetSheetName !== '') {
            if (! in_array($targetSheetName, $availableSheets, true)) {
                throw new RuntimeException("Worksheet [{$targetSheetName}] was not found among non-Follow-Up attendance sheets.");
            }
            $selectedSheet = $targetSheetName;
        } elseif ($availableSheets !== []) {
            $selectedSheet = $availableSheets[0];
        }

        if ($selectedSheet === null) {
            return [
                'sheets_scanned' => $allSheets,
                'available_sheets' => [],
                'skipped_sheets' => $skippedSheets,
                'selected_sheet' => null,
                'sheet_data' => null,
            ];
        }

        $rows = $reader->readSheetAsIndexedRows($selectedSheet, 1500);
        $sheetData = $this->parseWorksheet($selectedSheet, $rows, $creditMode);

        return [
            'sheets_scanned' => $allSheets,
            'available_sheets' => $availableSheets,
            'skipped_sheets' => $skippedSheets,
            'selected_sheet' => $selectedSheet,
            'sheet_data' => $sheetData,
        ];
    }

    public function isFollowUpSheet(string $sheetName): bool
    {
        $normalized = strtolower(trim(preg_replace('/\s+/', ' ', $sheetName) ?? $sheetName));

        return str_contains($normalized, 'follow up') || str_contains($normalized, 'followup');
    }

    /**
     * @param  array<int, list<int|float|string|bool|null>>  $rows
     * @return array{
     *     sheet_name: string,
     *     metadata: array{
     *         teacher_name: ?string,
     *         course: ?string,
     *         subject: ?string,
     *         batch: ?string,
     *         shift: ?string,
     *         schedule: ?string,
     *         course_duration: ?string,
     *         class_duration: ?string,
     *         duration_minutes: int,
     *         start_date: ?string
     *     },
     *     reported_counters: array{total: ?int, bt_to: ?int, bt_from: ?int, dout: ?int},
     *     sessions: list<array{
     *         col_index: int,
     *         session_number: int,
     *         session_date: ?string,
     *         session_credit: float,
     *         duration_minutes: int
     *     }>,
     *     students: list<array{
     *         row_number: int,
     *         student_code: string,
     *         name: string,
     *         raw_class_status: ?string,
     *         records: array<int, array{status: string, credit: float}>
     *     }>,
     *     invalid_cells: list<array{sheet: string, row_number: int, student_code: string, session_number: int, value: string, message: string}>,
     *     duplicate_students: list<array{sheet: string, row_number: int, student_code: string}>,
     *     warnings: list<array{sheet: string, row_number: int, message: string}>
     * }
     */
    private function parseWorksheet(string $sheetName, array $rows, string $creditMode): array
    {
        $warnings = [];
        $invalidCells = [];
        $duplicateStudents = [];

        $headerRowNum = $this->detectHeaderRow($rows);
        if ($headerRowNum === null) {
            throw new RuntimeException("Unable to detect attendance table header row on sheet [{$sheetName}].");
        }

        $metadata = $this->extractMetadata($rows, $headerRowNum);
        $reportedCounters = $this->extractReportedCounters($rows, $headerRowNum);
        [$idCol, $nameCol, $classStatusCol, $lastLeftMetaCol, $swapped] = $this->detectIdentityColumns($rows, $headerRowNum);

        if ($swapped) {
            $warnings[] = [
                'sheet' => $sheetName,
                'row_number' => $headerRowNum,
                'message' => 'Swapped Student Name and ID header labels detected; columns aligned via Student ID format.',
            ];
        }

        $dateRowNum = $this->detectDateRow($rows, $headerRowNum, $lastLeftMetaCol);
        $rawSessions = $this->detectSessionColumns(
            $sheetName,
            $rows,
            $headerRowNum,
            $dateRowNum,
            $lastLeftMetaCol,
            $warnings,
        );

        // Parse student rows cleanly while handling mid-sheet horizontal shifts & dividers
        $rawStudentEntries = [];
        $seenCodes = [];

        foreach ($rows as $rowNum => $cells) {
            if ($rowNum <= $headerRowNum) {
                continue;
            }

            if ($this->isFooterOrDividerRow($cells)) {
                continue;
            }

            [$rowIdCol, $rowNameCol, $colShift] = $this->resolveRowIdentityColumns($cells, $idCol, $nameCol);
            if ($rowIdCol === null) {
                continue;
            }

            $rawId = trim((string) ($cells[$rowIdCol] ?? ''));
            if ($rawId === '' || ! StudentCodeParser::looksLikeStudentCode($rawId)) {
                continue;
            }

            $studentCode = strtoupper($rawId);
            if (isset($seenCodes[$studentCode])) {
                $duplicateStudents[] = [
                    'sheet' => $sheetName,
                    'row_number' => $rowNum,
                    'student_code' => $studentCode,
                ];

                continue;
            }
            $seenCodes[$studentCode] = true;

            $name = $rowNameCol !== null ? trim((string) ($cells[$rowNameCol] ?? '')) : '';
            $rawClassStatus = $classStatusCol !== null ? trim((string) ($cells[$classStatusCol + $colShift] ?? '')) : '';

            $rawStudentEntries[] = [
                'row_number' => $rowNum,
                'student_code' => $studentCode,
                'name' => $name,
                'raw_class_status' => $rawClassStatus !== '' ? $rawClassStatus : null,
                'col_shift' => $colShift,
                'cells' => $cells,
            ];
        }

        // Determine per-session credit weight & convert each student's session cells
        $sessions = [];
        foreach ($rawSessions as $sess) {
            $colIdx = $sess['col_index'];
            $maxCellCredit = $this->detectSessionMaxNumericValue($rawStudentEntries, $colIdx);
            $sessionCredit = match ($creditMode) {
                self::CREDIT_MODE_FIXED_1 => 1.0,
                self::CREDIT_MODE_FIXED_2 => 2.0,
                default => $maxCellCredit >= 2.0 ? 2.0 : 1.0,
            };

            $sessions[] = [
                'col_index' => $colIdx,
                'session_number' => $sess['session_number'],
                'session_date' => $sess['session_date'],
                'session_credit' => $sessionCredit,
                'duration_minutes' => $metadata['duration_minutes'],
            ];
        }

        $students = [];
        foreach ($rawStudentEntries as $entry) {
            $records = [];
            $shift = $entry['col_shift'];

            foreach ($sessions as $sess) {
                $colIdx = $sess['col_index'] + $shift;
                $rawVal = $entry['cells'][$colIdx] ?? null;
                $parsedCell = $this->interpretAttendanceCell(
                    $rawVal,
                    $sess['session_credit'],
                    $creditMode,
                );

                if ($parsedCell['error'] !== null) {
                    $invalidCells[] = [
                        'sheet' => $sheetName,
                        'row_number' => $entry['row_number'],
                        'student_code' => $entry['student_code'],
                        'session_number' => $sess['session_number'],
                        'value' => trim((string) $rawVal),
                        'message' => $parsedCell['error'],
                    ];

                    continue;
                }

                $records[$sess['session_number']] = [
                    'status' => $parsedCell['status'],
                    'credit' => $parsedCell['credit'],
                ];
            }

            $students[] = [
                'row_number' => $entry['row_number'],
                'student_code' => $entry['student_code'],
                'name' => $entry['name'],
                'raw_class_status' => $entry['raw_class_status'],
                'records' => $records,
            ];
        }

        return [
            'sheet_name' => $sheetName,
            'metadata' => $metadata,
            'reported_counters' => $reportedCounters,
            'sessions' => $sessions,
            'students' => $students,
            'invalid_cells' => $invalidCells,
            'duplicate_students' => $duplicateStudents,
            'warnings' => $warnings,
        ];
    }

    /**
     * @param  array<int, list<int|float|string|bool|null>>  $rows
     */
    private function detectHeaderRow(array $rows): ?int
    {
        foreach ($rows as $rowNum => $cells) {
            if ($rowNum > 20) {
                break;
            }

            $joined = strtolower(implode(' ', array_map(static fn (mixed $v): string => trim((string) ($v ?? '')), $cells)));
            if ((str_contains($joined, 'student name') || str_contains($joined, 'sl')) && (str_contains($joined, 'id') || str_contains($joined, 'class status'))) {
                return $rowNum;
            }
        }

        return null;
    }

    /**
     * @param  array<int, list<int|float|string|bool|null>>  $rows
     * @return array{
     *     teacher_name: ?string,
     *     course: ?string,
     *     subject: ?string,
     *     batch: ?string,
     *     shift: ?string,
     *     schedule: ?string,
     *     course_duration: ?string,
     *     class_duration: ?string,
     *     duration_minutes: int,
     *     start_date: ?string
     * }
     */
    private function extractMetadata(array $rows, int $headerRowNum): array
    {
        $meta = [
            'teacher_name' => null,
            'course' => null,
            'subject' => null,
            'batch' => null,
            'shift' => null,
            'schedule' => null,
            'course_duration' => null,
            'class_duration' => null,
            'duration_minutes' => (int) config('academic.attendance.default_duration_minutes', 120),
            'start_date' => null,
        ];

        for ($r = 1; $r < $headerRowNum; $r++) {
            $cells = $rows[$r] ?? [];
            $count = count($cells);

            for ($c = 0; $c < $count; $c++) {
                $raw = trim((string) ($cells[$c] ?? ''));
                if ($raw === '') {
                    continue;
                }
                $lower = strtolower($raw);

                if (str_contains($lower, "teacher's name") || str_contains($lower, 'teacher name')) {
                    $meta['teacher_name'] ??= $this->nextNonEmptyRight($cells, $c);
                } elseif ($lower === 'course') {
                    $meta['course'] ??= $this->nextNonEmptyRight($cells, $c);
                } elseif ($lower === 'subject') {
                    $meta['subject'] ??= $this->nextNonEmptyRight($cells, $c);
                } elseif ($lower === 'batch') {
                    $meta['batch'] ??= $this->nextNonEmptyRight($cells, $c);
                } elseif (str_starts_with($lower, 'shift')) {
                    $afterColon = trim((string) preg_replace('/^shift\s*:?\s*/i', '', $raw));
                    $meta['shift'] ??= $afterColon !== '' ? $afterColon : $this->nextNonEmptyRight($cells, $c);
                } elseif (str_contains($lower, 'course duration')) {
                    $meta['course_duration'] ??= $this->nextNonEmptyRight($cells, $c);
                } elseif (str_contains($lower, 'class duration')) {
                    $val = $this->nextNonEmptyRight($cells, $c);
                    if ($val !== null) {
                        $meta['class_duration'] ??= $val;
                        $meta['duration_minutes'] = $this->parseDurationMinutes($val, $meta['duration_minutes']);
                    }
                } elseif (str_starts_with($lower, 'start date')) {
                    $next = $this->nextNonEmptyRightRaw($cells, $c);
                    $meta['start_date'] ??= $this->parseDateValue($next);
                } elseif (str_starts_with($lower, 'class time')) {
                    $meta['schedule'] ??= $raw;
                }
            }
        }

        return $meta;
    }

    /**
     * @param  array<int, list<int|float|string|bool|null>>  $rows
     * @return array{total: ?int, bt_to: ?int, bt_from: ?int, dout: ?int}
     */
    private function extractReportedCounters(array $rows, int $headerRowNum): array
    {
        $counters = [
            'total' => null,
            'bt_to' => null,
            'bt_from' => null,
            'dout' => null,
        ];

        for ($r = 1; $r < $headerRowNum; $r++) {
            $cells = $rows[$r] ?? [];
            foreach ($cells as $idx => $cell) {
                $label = strtolower(trim((string) ($cell ?? '')));
                if ($label === '') {
                    continue;
                }
                if (str_contains($label, 'total stu')) {
                    $counters['total'] = $this->nextNumericRight($cells, $idx);
                } elseif ($label === 'bt to') {
                    $counters['bt_to'] = $this->nextNumericRight($cells, $idx);
                } elseif ($label === 'bt from') {
                    $counters['bt_from'] = $this->nextNumericRight($cells, $idx);
                } elseif ($label === 'dout' || $label === 'drop out') {
                    $counters['dout'] = $this->nextNumericRight($cells, $idx);
                }
            }
        }

        return $counters;
    }

    /**
     * @param  array<int, list<int|float|string|bool|null>>  $rows
     * @return array{0: ?int, 1: ?int, 2: ?int, 3: int, 4: bool}
     */
    private function detectIdentityColumns(array $rows, int $headerRowNum): array
    {
        $headerCells = $rows[$headerRowNum] ?? [];
        $idCol = null;
        $nameCol = null;
        $classStatusCol = null;
        $lastLeftMetaCol = 0;

        foreach ($headerCells as $colIdx => $val) {
            $label = strtolower(trim((string) ($val ?? '')));
            if ($label === '') {
                continue;
            }

            if (is_numeric($label)) {
                break;
            }

            if ($idCol === null && ($label === 'id' || str_contains($label, 'student id') || str_contains($label, 'id no'))) {
                $idCol = $colIdx;
                $lastLeftMetaCol = max($lastLeftMetaCol, $colIdx);
            } elseif ($nameCol === null && (str_contains($label, 'student name') || $label === 'name')) {
                $nameCol = $colIdx;
                $lastLeftMetaCol = max($lastLeftMetaCol, $colIdx);
            } elseif (str_contains($label, 'class status') || str_contains($label, 'accounts status') || str_contains($label, 'cell') || str_contains($label, 'email') || str_contains($label, 'comment') || $label === 'sl') {
                if (str_contains($label, 'class status')) {
                    $classStatusCol = $colIdx;
                }
                $lastLeftMetaCol = max($lastLeftMetaCol, $colIdx);
            }
        }

        // Verify actual data columns to catch swapped ID/Name headers (20 of 27 DIPTI sheets)
        $votes = [];
        $sampled = 0;
        foreach ($rows as $rNum => $cells) {
            if ($rNum <= $headerRowNum) {
                continue;
            }
            $matchedRow = false;
            foreach ($cells as $cIdx => $cellVal) {
                if ($cIdx <= $lastLeftMetaCol + 2 && StudentCodeParser::looksLikeStudentCode($cellVal)) {
                    $votes[$cIdx] = ($votes[$cIdx] ?? 0) + 1;
                    $matchedRow = true;
                }
            }
            if ($matchedRow) {
                $sampled++;
                if ($sampled >= 12) {
                    break;
                }
            }
        }

        $swapped = false;
        if ($votes !== []) {
            arsort($votes);
            $actualIdCol = (int) array_key_first($votes);
            if ($idCol !== null && $nameCol !== null && $actualIdCol === $nameCol) {
                $swapped = true;
                $nameCol = $idCol;
                $idCol = $actualIdCol;
            } elseif ($idCol === null) {
                $idCol = $actualIdCol;
            }
        }

        return [$idCol, $nameCol, $classStatusCol, $lastLeftMetaCol, $swapped];
    }

    /**
     * @param  array<int, list<int|float|string|bool|null>>  $rows
     */
    private function detectDateRow(array $rows, int $headerRowNum, int $lastLeftMetaCol): ?int
    {
        for ($r = $headerRowNum - 1; $r >= max(1, $headerRowNum - 5); $r--) {
            $cells = $rows[$r] ?? [];
            $dateMatches = 0;
            foreach ($cells as $colIdx => $val) {
                if ($colIdx <= $lastLeftMetaCol) {
                    continue;
                }
                if ($this->parseDateValue($val) !== null) {
                    $dateMatches++;
                }
            }
            if ($dateMatches >= 1) {
                return $r;
            }
        }

        return null;
    }

    /**
     * @param  array<int, list<int|float|string|bool|null>>  $rows
     * @param  list<array{sheet: string, row_number: int, message: string}>  $warnings
     * @return list<array{col_index: int, session_number: int, session_date: ?string}>
     */
    private function detectSessionColumns(
        string $sheetName,
        array $rows,
        int $headerRowNum,
        ?int $dateRowNum,
        int $lastLeftMetaCol,
        array &$warnings,
    ): array {
        $headerCells = $rows[$headerRowNum] ?? [];
        $dateCells = $dateRowNum !== null ? ($rows[$dateRowNum] ?? []) : [];

        $maxCol = max(
            count($headerCells),
            count($dateCells),
        ) - 1;

        $sessions = [];
        $seenNumbers = [];

        for ($col = $lastLeftMetaCol + 1; $col <= $maxCol; $col++) {
            $headerLabel = trim((string) ($headerCells[$col] ?? ''));
            $headerLower = strtolower($headerLabel);

            // Stop at right-hand summary block (Class Status, Total Classes, Attendance Marks)
            if ($this->isSummaryColumnLabel($headerLower) || $this->upperRowsSaySummary($rows, $headerRowNum, $col)) {
                break;
            }

            $parsedDate = $this->parseDateValue($dateCells[$col] ?? null);
            $sessionNumber = is_numeric($headerLabel) && (int) $headerLabel > 0 && (int) $headerLabel <= 300
                ? (int) $headerLabel
                : null;

            if ($sessionNumber === null) {
                if ($parsedDate !== null && $this->columnHasStudentAttendanceValues($rows, $headerRowNum, $col)) {
                    $sessionNumber = $seenNumbers !== [] ? (max($seenNumbers) + 1) : 1;
                    $warnings[] = [
                        'sheet' => $sheetName,
                        'row_number' => $headerRowNum,
                        'message' => "Session column [{$col}] has date {$parsedDate} without header number; assigned sequence #{$sessionNumber}.",
                    ];
                } else {
                    continue;
                }
            }

            if (in_array($sessionNumber, $seenNumbers, true)) {
                continue;
            }
            $seenNumbers[] = $sessionNumber;

            $sessions[] = [
                'col_index' => $col,
                'session_number' => $sessionNumber,
                'session_date' => $parsedDate,
            ];
        }

        return $sessions;
    }

    private function isSummaryColumnLabel(string $lower): bool
    {
        if ($lower === '') {
            return false;
        }

        return str_contains($lower, 'class status')
            || str_contains($lower, 'total class')
            || str_contains($lower, 'attendance mark')
            || str_contains($lower, 'attendence mark')
            || str_contains($lower, 'total')
            || str_contains($lower, 'comment')
            || str_contains($lower, 'remark');
    }

    /**
     * @param  array<int, list<int|float|string|bool|null>>  $rows
     */
    private function upperRowsSaySummary(array $rows, int $headerRowNum, int $col): bool
    {
        for ($r = max(1, $headerRowNum - 5); $r < $headerRowNum; $r++) {
            $val = strtolower(trim((string) ($rows[$r][$col] ?? '')));
            if ($val !== '' && (str_contains($val, 'total class') || str_contains($val, 'attendance mark') || str_contains($val, 'attendence mark') || str_contains($val, 'class status'))) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<int, list<int|float|string|bool|null>>  $rows
     */
    private function columnHasStudentAttendanceValues(array $rows, int $headerRowNum, int $col): bool
    {
        foreach ($rows as $rNum => $cells) {
            if ($rNum <= $headerRowNum) {
                continue;
            }
            $val = $cells[$col] ?? null;
            if ($val !== null && $val !== '') {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  list<int|float|string|bool|null>  $cells
     * @return array{0: ?int, 1: ?int, 2: int}
     */
    private function resolveRowIdentityColumns(array $cells, ?int $defaultIdCol, ?int $defaultNameCol): array
    {
        if ($defaultIdCol !== null && StudentCodeParser::looksLikeStudentCode($cells[$defaultIdCol] ?? null)) {
            return [$defaultIdCol, $defaultNameCol, 0];
        }

        foreach ($cells as $colIdx => $cellVal) {
            if ($colIdx <= 6 && StudentCodeParser::looksLikeStudentCode($cellVal)) {
                $shift = $defaultIdCol !== null ? ($colIdx - $defaultIdCol) : 0;
                $candidateNameCol = $defaultNameCol !== null ? ($defaultNameCol + $shift) : ($colIdx + 1);

                return [$colIdx, $candidateNameCol, $shift];
            }
        }

        return [$defaultIdCol, $defaultNameCol, 0];
    }

    /**
     * @param  list<int|float|string|bool|null>  $cells
     */
    private function isFooterOrDividerRow(array $cells): bool
    {
        $joined = strtolower(implode(' ', array_map(static fn (mixed $v): string => trim((string) ($v ?? '')), $cells)));
        if ($joined === '') {
            return true;
        }

        if (str_contains($joined, 'total student') || str_contains($joined, 'executive director') || str_contains($joined, 'every faculty must submit')) {
            return true;
        }

        return false;
    }

    /**
     * @param  list<array{row_number: int, student_code: string, name: string, raw_class_status: ?string, col_shift: int, cells: list<int|float|string|bool|null>}>  $entries
     */
    private function detectSessionMaxNumericValue(array $entries, int $colIdx): float
    {
        $max = 0.0;
        foreach ($entries as $entry) {
            $val = $entry['cells'][$colIdx + $entry['col_shift']] ?? null;
            if (is_numeric($val)) {
                $max = max($max, (float) $val);
            }
        }

        return $max;
    }

    /**
     * @return array{status: string, credit: float, error: ?string}
     */
    private function interpretAttendanceCell(mixed $rawVal, float $sessionCredit, string $creditMode): array
    {
        if ($rawVal === null || $rawVal === '') {
            return [
                'status' => AttendanceStatus::Absent->value,
                'credit' => 0.0,
                'error' => null,
            ];
        }

        if (is_bool($rawVal)) {
            return $rawVal
                ? ['status' => AttendanceStatus::Present->value, 'credit' => $sessionCredit, 'error' => null]
                : ['status' => AttendanceStatus::Absent->value, 'credit' => 0.0, 'error' => null];
        }

        $strVal = strtoupper(trim((string) $rawVal));
        if ($strVal === '' || in_array($strVal, ['A', 'AB', 'ABSENT'], true)) {
            return [
                'status' => AttendanceStatus::Absent->value,
                'credit' => 0.0,
                'error' => null,
            ];
        }

        if (in_array($strVal, ['P', 'PRESENT'], true)) {
            return [
                'status' => AttendanceStatus::Present->value,
                'credit' => $sessionCredit,
                'error' => null,
            ];
        }

        if (in_array($strVal, ['L', 'LATE'], true)) {
            return [
                'status' => AttendanceStatus::Late->value,
                'credit' => round($sessionCredit * 0.5, 2),
                'error' => null,
            ];
        }

        if (in_array($strVal, ['E', 'EXCUSED'], true)) {
            return [
                'status' => AttendanceStatus::Excused->value,
                'credit' => $sessionCredit,
                'error' => null,
            ];
        }

        if (! is_numeric($strVal)) {
            return [
                'status' => AttendanceStatus::Absent->value,
                'credit' => 0.0,
                'error' => "Unrecognized attendance code [{$rawVal}]. Expected numeric credit (0, 1, 2) or P/A/L/E.",
            ];
        }

        $num = (float) $strVal;
        if ($num < 0) {
            return [
                'status' => AttendanceStatus::Absent->value,
                'credit' => 0.0,
                'error' => "Negative attendance credit [{$num}] is invalid.",
            ];
        }

        if ($num === 0.0) {
            return [
                'status' => AttendanceStatus::Absent->value,
                'credit' => 0.0,
                'error' => null,
            ];
        }

        if ($creditMode === self::CREDIT_MODE_FIXED_1) {
            return [
                'status' => AttendanceStatus::Present->value,
                'credit' => 1.0,
                'error' => null,
            ];
        }

        if ($creditMode === self::CREDIT_MODE_FIXED_2) {
            return [
                'status' => AttendanceStatus::Present->value,
                'credit' => 2.0,
                'error' => null,
            ];
        }

        if ($num > 4.0) {
            return [
                'status' => AttendanceStatus::Absent->value,
                'credit' => 0.0,
                'error' => "Attendance value [{$num}] exceeds plausible class credit range.",
            ];
        }

        $status = $num < $sessionCredit
            ? AttendanceStatus::Late->value
            : AttendanceStatus::Present->value;

        return [
            'status' => $status,
            'credit' => round($num, 2),
            'error' => null,
        ];
    }

    /**
     * @param  list<int|float|string|bool|null>  $cells
     */
    private function nextNonEmptyRight(array $cells, int $startCol): ?string
    {
        $raw = $this->nextNonEmptyRightRaw($cells, $startCol);
        if ($raw === null) {
            return null;
        }
        $str = trim((string) $raw);

        return $str !== '' ? $str : null;
    }

    /**
     * @param  list<int|float|string|bool|null>  $cells
     */
    private function nextNonEmptyRightRaw(array $cells, int $startCol): int|float|string|bool|null
    {
        $limit = min(count($cells), $startCol + 8);
        for ($i = $startCol + 1; $i < $limit; $i++) {
            $val = $cells[$i] ?? null;
            if ($val !== null && trim((string) $val) !== '') {
                return $val;
            }
        }

        return null;
    }

    /**
     * @param  list<int|float|string|bool|null>  $cells
     */
    private function nextNumericRight(array $cells, int $startCol): ?int
    {
        $limit = count($cells);
        for ($i = $startCol + 1; $i < $limit; $i++) {
            $val = $cells[$i] ?? null;
            if (is_numeric($val)) {
                return (int) round((float) $val);
            }
        }

        return null;
    }

    private function parseDurationMinutes(string $raw, int $defaultMinutes): int
    {
        if (preg_match('/(\d+(?:\.\d+)?)\s*h/i', $raw, $m) === 1) {
            return max(15, (int) round(((float) $m[1]) * 60));
        }

        if (is_numeric($raw)) {
            return max(15, (int) round((float) $raw));
        }

        return $defaultMinutes;
    }

    private function parseDateValue(mixed $raw): ?string
    {
        if ($raw === null || $raw === '' || is_bool($raw)) {
            return null;
        }

        if (is_int($raw) || is_float($raw)) {
            $serial = (float) $raw;
            if ($serial >= 35000.0 && $serial <= 75000.0) {
                return CarbonImmutable::create(1899, 12, 30)->addDays((int) floor($serial))->toDateString();
            }

            return null;
        }

        $str = trim((string) $raw);
        if ($str === '') {
            return null;
        }

        if (is_numeric($str)) {
            $serial = (float) $str;
            if ($serial >= 35000.0 && $serial <= 75000.0) {
                return CarbonImmutable::create(1899, 12, 30)->addDays((int) floor($serial))->toDateString();
            }

            return null;
        }

        foreach (['Y-m-d', 'd/m/Y', 'd-m-Y', 'd/m/y', 'd-m-y', 'm/d/Y', 'j/n/Y', 'j-n-Y'] as $format) {
            try {
                $dt = CarbonImmutable::createFromFormat("!{$format}", $str);
                if ($dt instanceof CarbonImmutable) {
                    return $dt->toDateString();
                }
            } catch (\Throwable) {
                continue;
            }
        }

        return null;
    }
}
