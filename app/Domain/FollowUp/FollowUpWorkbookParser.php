<?php

namespace App\Domain\FollowUp;

use App\Domain\Attendance\AttendanceWorkbookParser;
use App\Enums\FollowUpOutcomeCode;
use App\Support\PhoneNormalizer;
use App\Support\Spreadsheets\XlsxReader;
use App\Support\StudentCodeParser;
use Carbon\CarbonImmutable;
use RuntimeException;

/**
 * Parses legacy 'Follow Up ...' worksheets from DIPTI Excel attendance workbooks:
 * - Supports Dedicated Row 2 header layout (Date:DD-MM-YYYY row 1, SL|ID|Name|Contact|Remarks... row 2)
 * - Supports Headerless Row 3 dates layout (Follow Up MongoDB / Max-E) with swapped ID/Name detection
 * - Skips attendance-clone Follow Up sheets & empty stubs while reporting why
 * - Infers structured outcome codes (ACS, SAS, CRS, PHR, WAN, DO) while preserving UTF-8 Bangla/English remarks
 */
final class FollowUpWorkbookParser
{
    /**
     * @return array{
     *     sheets_scanned: list<string>,
     *     follow_up_sheets: list<string>,
     *     skipped_sheets: list<array{sheet: string, reason: string}>,
     *     entries: list<array{
     *         sheet: string,
     *         row_number: int,
     *         student_code: string,
     *         student_name: string,
     *         contact_phone: ?string,
     *         logs: list<array{logged_at: ?string, outcome_code: string, remarks: string}>
     *     }>
     * }
     */
    public function parse(string $path): array
    {
        if (! is_file($path)) {
            throw new RuntimeException("Follow-up workbook not found at [{$path}].");
        }

        $reader = new XlsxReader($path);
        $allSheets = $reader->sheetNames();
        $attendanceParser = new AttendanceWorkbookParser;

        $followUpSheets = [];
        $skippedSheets = [];
        $entries = [];

        foreach ($allSheets as $sheetName) {
            if (! $attendanceParser->isFollowUpSheet($sheetName)) {
                continue;
            }

            $followUpSheets[] = $sheetName;
            $rows = $reader->readSheetAsIndexedRows($sheetName, 1500);

            if ($rows === []) {
                $skippedSheets[] = ['sheet' => $sheetName, 'reason' => 'Empty worksheet.'];

                continue;
            }

            $parsed = $this->parseFollowUpSheet($sheetName, $rows);
            if ($parsed['skip_reason'] !== null) {
                $skippedSheets[] = ['sheet' => $sheetName, 'reason' => $parsed['skip_reason']];

                continue;
            }

            array_push($entries, ...$parsed['entries']);
        }

        return [
            'sheets_scanned' => $allSheets,
            'follow_up_sheets' => $followUpSheets,
            'skipped_sheets' => $skippedSheets,
            'entries' => $entries,
        ];
    }

    /**
     * @param  array<int, list<int|float|string|bool|null>>  $rows
     * @return array{
     *     skip_reason: ?string,
     *     entries: list<array{
     *         sheet: string,
     *         row_number: int,
     *         student_code: string,
     *         student_name: string,
     *         contact_phone: ?string,
     *         logs: list<array{logged_at: ?string, outcome_code: string, remarks: string}>
     *     }>
     * }
     */
    private function parseFollowUpSheet(string $sheetName, array $rows): array
    {
        // Detect if sheet is actually a cloned 12-row attendance grid (like Follow Up NodeJs / SEM-A)
        foreach ([10, 12] as $rCandidate) {
            $joined = strtolower(implode(' ', array_map(static fn (mixed $v): string => (string) ($v ?? ''), $rows[$rCandidate] ?? [])));
            if (str_contains($joined, 'class status') && str_contains($joined, 'accounts status')) {
                return [
                    'skip_reason' => 'Cloned attendance grid without dated remark columns.',
                    'entries' => [],
                ];
            }
        }

        $headerRowNum = $this->detectFollowUpHeaderRow($rows);
        $dateRowNum = $headerRowNum !== null ? max(1, $headerRowNum - 1) : $this->detectHeaderlessDateRow($rows);

        if ($dateRowNum === null) {
            return [
                'skip_reason' => 'Legend or stub sheet without dated remark columns.',
                'entries' => [],
            ];
        }

        $remarkCols = $this->detectRemarkDateColumns($rows, $headerRowNum, $dateRowNum);
        if ($remarkCols === []) {
            return [
                'skip_reason' => 'No dated remark columns found.',
                'entries' => [],
            ];
        }

        $firstRemarkCol = (int) min(array_keys($remarkCols));
        $startDataRow = ($headerRowNum ?? $dateRowNum) + 1;
        [$defaultIdCol, $defaultNameCol, $phoneCol] = $this->detectStudentCols($rows, $startDataRow, $firstRemarkCol);

        $entries = [];
        foreach ($rows as $rowNum => $cells) {
            if ($rowNum < $startDataRow) {
                continue;
            }

            $idCol = $defaultIdCol;
            $nameCol = $defaultNameCol;

            if (! StudentCodeParser::looksLikeStudentCode($cells[$idCol] ?? null)) {
                $foundId = null;
                for ($c = 0; $c < $firstRemarkCol; $c++) {
                    if (StudentCodeParser::looksLikeStudentCode($cells[$c] ?? null)) {
                        $foundId = $c;
                        break;
                    }
                }
                if ($foundId === null) {
                    continue;
                }
                $idCol = $foundId;
                $nameCol = $foundId === $defaultNameCol ? ($defaultIdCol !== $foundId ? $defaultIdCol : $foundId + 1) : ($foundId + 1);
            }

            $studentCode = strtoupper(trim((string) ($cells[$idCol] ?? '')));
            $studentName = trim((string) ($cells[$nameCol] ?? ''));
            $rawPhone = $phoneCol !== null ? ($cells[$phoneCol] ?? null) : null;
            $phoneNorm = PhoneNormalizer::normalize($rawPhone);

            $logs = [];
            foreach ($remarkCols as $colIdx => $colDate) {
                $rawRemark = $cells[$colIdx] ?? null;
                if ($rawRemark === null || trim((string) $rawRemark) === '') {
                    continue;
                }

                $remarkText = trim((string) $rawRemark);
                $logs[] = [
                    'logged_at' => $colDate,
                    'outcome_code' => $this->inferOutcomeCode($remarkText)->value,
                    'remarks' => $remarkText,
                ];
            }

            if ($logs !== []) {
                $entries[] = [
                    'sheet' => $sheetName,
                    'row_number' => $rowNum,
                    'student_code' => $studentCode,
                    'student_name' => $studentName,
                    'contact_phone' => $phoneNorm['valid'] ? $phoneNorm['normalized'] : null,
                    'logs' => $logs,
                ];
            }
        }

        return [
            'skip_reason' => null,
            'entries' => $entries,
        ];
    }

    /**
     * @param  array<int, list<int|float|string|bool|null>>  $rows
     */
    private function detectFollowUpHeaderRow(array $rows): ?int
    {
        foreach ([1, 2, 3, 4] as $r) {
            $joined = strtolower(implode(' ', array_map(static fn (mixed $v): string => (string) ($v ?? ''), $rows[$r] ?? [])));
            if ((str_contains($joined, 'remarks') || str_contains($joined, 'contact')) && (str_contains($joined, 'id') || str_contains($joined, 'name'))) {
                return $r;
            }
        }

        return null;
    }

    /**
     * @param  array<int, list<int|float|string|bool|null>>  $rows
     */
    private function detectHeaderlessDateRow(array $rows): ?int
    {
        foreach ([1, 2, 3, 4] as $r) {
            $cells = $rows[$r] ?? [];
            foreach ($cells as $col => $val) {
                if ($col >= 4 && $this->parseDateToken($val) !== null) {
                    return $r;
                }
            }
        }

        return null;
    }

    /**
     * @param  array<int, list<int|float|string|bool|null>>  $rows
     * @return array<int, ?string>
     */
    private function detectRemarkDateColumns(array $rows, ?int $headerRowNum, int $dateRowNum): array
    {
        $cols = [];
        $dateCells = $rows[$dateRowNum] ?? [];
        $headerCells = $headerRowNum !== null ? ($rows[$headerRowNum] ?? []) : [];

        $maxCol = max(count($dateCells), count($headerCells)) - 1;
        $lastSeenDate = null;

        for ($c = 4; $c <= $maxCol; $c++) {
            $hdr = strtolower(trim((string) ($headerCells[$c] ?? '')));
            $dateToken = $dateCells[$c] ?? null;
            $parsedDate = $this->parseDateToken($dateToken);

            $isDateLabel = is_string($dateToken) && str_contains(strtolower($dateToken), 'date');
            $isRemarkHdr = str_contains($hdr, 'remark') || str_contains($hdr, 'follow') || str_contains($hdr, 'status');

            if ($parsedDate !== null || $isDateLabel || $isRemarkHdr) {
                $effectiveDate = $parsedDate ?? $lastSeenDate;
                $lastSeenDate = $effectiveDate;
                $cols[$c] = $effectiveDate;
            }
        }

        return $cols;
    }

    /**
     * @param  array<int, list<int|float|string|bool|null>>  $rows
     * @return array{0: int, 1: int, 2: ?int}
     */
    private function detectStudentCols(array $rows, int $startRow, int $firstRemarkCol): array
    {
        $votes = [];
        $count = 0;
        foreach ($rows as $r => $cells) {
            if ($r < $startRow) {
                continue;
            }
            for ($c = 0; $c < $firstRemarkCol; $c++) {
                if (StudentCodeParser::looksLikeStudentCode($cells[$c] ?? null)) {
                    $votes[$c] = ($votes[$c] ?? 0) + 1;
                    $count++;
                    break;
                }
            }
            if ($count >= 10) {
                break;
            }
        }

        if ($votes !== []) {
            arsort($votes);
            $idCol = (int) array_key_first($votes);
            $nameCol = $idCol === 2 ? 1 : 2;
            $phoneCol = $firstRemarkCol > 3 ? 3 : null;

            return [$idCol, $nameCol, $phoneCol];
        }

        return [1, 2, $firstRemarkCol > 3 ? 3 : null];
    }

    public function inferOutcomeCode(string $remarks): FollowUpOutcomeCode
    {
        $upper = strtoupper($remarks);
        foreach (FollowUpOutcomeCode::cases() as $case) {
            if (preg_match('/\b'.preg_quote($case->value, '/').'\b/', $upper) === 1) {
                return $case;
            }
        }

        $lower = strtolower($remarks);
        if (str_contains($lower, 'not receive') || str_contains($lower, 'switch off') || str_contains($lower, 'busy') || str_contains($lower, 'phr')) {
            return FollowUpOutcomeCode::Phr;
        }
        if (str_contains($lower, 'continue korbe na') || str_contains($lower, 'drop') || str_contains($lower, 'korbe na')) {
            return FollowUpOutcomeCode::Do;
        }
        if (str_contains($lower, 'next class') || str_contains($lower, 'attend') || str_contains($lower, 'friday class') || str_contains($lower, 'video dekhbe') || str_contains($lower, 'try korben')) {
            return FollowUpOutcomeCode::Wan;
        }
        if (str_contains($lower, 'payment') || str_contains($lower, 'dues') || str_contains($lower, 'account') || str_contains($lower, 'late fee')) {
            return FollowUpOutcomeCode::Acs;
        }
        if (str_contains($lower, 'guardian') || str_contains($lower, 'counsel') || str_contains($lower, 'sir er sathe')) {
            return FollowUpOutcomeCode::Crs;
        }

        return FollowUpOutcomeCode::Sas;
    }

    private function parseDateToken(mixed $raw): ?string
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

        $clean = trim((string) preg_replace('/^date\s*:?\s*/i', '', trim((string) $raw)));
        if ($clean === '') {
            return null;
        }

        if (is_numeric($clean)) {
            return $this->parseDateToken((float) $clean);
        }

        foreach (['d-m-Y', 'd/m/Y', 'Y-m-d', 'd-m-y', 'd/m/y', 'j-n-Y', 'j/n/Y'] as $fmt) {
            try {
                $dt = CarbonImmutable::createFromFormat("!{$fmt}", $clean);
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
