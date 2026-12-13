<?php

namespace App\Domain\Roster;

use App\Enums\AccountsStatus;
use App\Enums\EnrollmentStatus;
use App\Enums\StudyMode;
use App\Support\PhoneNormalizer;
use App\Support\Spreadsheets\XlsxReader;
use App\Support\StudentCodeParser;
use RuntimeException;

/**
 * Parses XLSX or CSV student roster files, tolerating messy real-world DIPTI sheet layouts:
 * - Header rows on varying offsets (row 1, 2, 10, 12, or headerless)
 * - Swapped "Student Name" vs "Student ID" header labels (resolved via ID regex pattern)
 * - Numeric Excel phones missing leading zero ("17XXXXXXXX" -> "017XXXXXXXX")
 * - Non-email notes inside email columns, program divider rows, and summary footers
 */
final class RosterFileParser
{
    /**
     * @return array{
     *     sheets_scanned: list<string>,
     *     rows: list<array{
     *         sheet: string,
     *         row_number: int,
     *         student_code: string,
     *         name: string,
     *         phone: ?string,
     *         secondary_phone: ?string,
     *         email: ?string,
     *         program_code: ?string,
     *         batch_number: ?int,
     *         status: string,
     *         study_mode: string,
     *         accounts_status: string,
     *         notes: ?string
     *     }>,
     *     errors: list<array{sheet: string, row_number: int, student_code: ?string, field: string, message: string}>,
     *     warnings: list<array{sheet: string, row_number: int, message: string}>,
     *     skipped_rows: int
     * }
     */
    public function parse(string $path, string $originalFilename = ''): array
    {
        if (! is_file($path)) {
            throw new RuntimeException("Uploaded roster file not found at [{$path}].");
        }

        $extension = strtolower(pathinfo($originalFilename !== '' ? $originalFilename : $path, PATHINFO_EXTENSION));

        $worksheets = $extension === 'csv' || $extension === 'txt'
            ? ['CSV' => $this->readCsvRows($path)]
            : $this->readXlsxWorksheets($path);

        $parsedRows = [];
        $errors = [];
        $warnings = [];
        $skippedRows = 0;
        $seenCodes = [];
        $sheetsScanned = array_keys($worksheets);

        foreach ($worksheets as $sheetName => $rows) {
            if ($rows === []) {
                continue;
            }

            $detection = $this->detectColumns($rows);
            if ($detection['swapped_id_name']) {
                $warnings[] = [
                    'sheet' => $sheetName,
                    'row_number' => $detection['header_row'] ?? 1,
                    'message' => 'Detected swapped Student ID and Student Name headers; mapped columns automatically by ID pattern.',
                ];
            }

            $headerRow = $detection['header_row'] ?? 0;

            foreach ($rows as $rowNumber => $cells) {
                if ($rowNumber <= $headerRow && $headerRow > 0) {
                    continue;
                }

                $nonEmptyValues = array_values(array_filter(
                    array_map(static fn (mixed $v): string => trim((string) ($v ?? '')), $cells),
                    static fn (string $s): bool => $s !== '',
                ));

                if ($nonEmptyValues === [] || $this->isDividerOrFooterRow($nonEmptyValues)) {
                    $skippedRows++;

                    continue;
                }

                // Re-detect ID/Name dynamically on mid-sheet column shifts when neither detected column looks right
                [$idCol, $nameCol] = $this->resolveRowIdAndNameColumns($cells, $detection['id_col'], $detection['name_col']);

                $rawId = $idCol !== null ? trim((string) ($cells[$idCol] ?? '')) : '';
                $rawName = $nameCol !== null ? trim((string) ($cells[$nameCol] ?? '')) : '';

                // Ignore program headings between student groups; their attendance cells may hold stray zeros
                $textValues = array_filter($nonEmptyValues, static fn (string $value): bool => ! is_numeric($value));
                if ($rawId === '' && count($textValues) <= 2 && ! $this->rowHasAnyPhone($cells)) {
                    $skippedRows++;

                    continue;
                }

                if ($rawId === '') {
                    $errors[] = [
                        'sheet' => $sheetName,
                        'row_number' => $rowNumber,
                        'student_code' => null,
                        'field' => 'student_code',
                        'message' => 'Missing Student ID.',
                    ];

                    continue;
                }

                $studentCode = strtoupper($rawId);

                // A DIPTI workbook lists the same student again on every subject worksheet
                if (isset($seenCodes[$studentCode]) && $seenCodes[$studentCode]['sheet'] !== $sheetName) {
                    $skippedRows++;

                    continue;
                }

                if (isset($seenCodes[$studentCode])) {
                    $errors[] = [
                        'sheet' => $sheetName,
                        'row_number' => $rowNumber,
                        'student_code' => $studentCode,
                        'field' => 'student_code',
                        'message' => "Duplicate Student ID [{$studentCode}] in upload (first seen on row {$seenCodes[$studentCode]['row']}).",
                    ];

                    continue;
                }
                $seenCodes[$studentCode] = ['sheet' => $sheetName, 'row' => $rowNumber];

                if ($rawName === '') {
                    $errors[] = [
                        'sheet' => $sheetName,
                        'row_number' => $rowNumber,
                        'student_code' => $studentCode,
                        'field' => 'name',
                        'message' => "Missing student name for [{$studentCode}].",
                    ];

                    continue;
                }

                $phoneRaw = $detection['phone_col'] !== null ? ($cells[$detection['phone_col']] ?? null) : null;
                $phoneResult = PhoneNormalizer::normalize($phoneRaw);
                if (! $phoneResult['valid']) {
                    $errors[] = [
                        'sheet' => $sheetName,
                        'row_number' => $rowNumber,
                        'student_code' => $studentCode,
                        'field' => 'phone',
                        'message' => (string) $phoneResult['error'],
                    ];

                    continue;
                }

                $secondaryRaw = $detection['secondary_phone_col'] !== null ? ($cells[$detection['secondary_phone_col']] ?? null) : null;
                $secondaryResult = PhoneNormalizer::normalize($secondaryRaw);
                if (! $secondaryResult['valid']) {
                    $warnings[] = [
                        'sheet' => $sheetName,
                        'row_number' => $rowNumber,
                        'message' => "Secondary phone ignored for [{$studentCode}]: {$secondaryResult['error']}",
                    ];
                    $secondaryPhone = null;
                } else {
                    $secondaryPhone = $secondaryResult['normalized'];
                }

                $notesParts = [];
                $email = null;
                $emailRaw = $detection['email_col'] !== null ? trim((string) ($cells[$detection['email_col']] ?? '')) : '';
                if ($emailRaw !== '') {
                    if (filter_var($emailRaw, FILTER_VALIDATE_EMAIL) !== false) {
                        $email = strtolower($emailRaw);
                    } else {
                        $notesParts[] = 'Email cell note: '.$emailRaw;
                        $warnings[] = [
                            'sheet' => $sheetName,
                            'row_number' => $rowNumber,
                            'message' => "Non-email text [{$emailRaw}] moved to student notes for [{$studentCode}].",
                        ];
                    }
                }

                $rawStatus = $detection['status_col'] !== null ? trim((string) ($cells[$detection['status_col']] ?? '')) : '';
                $rawMode = $detection['mode_col'] !== null ? trim((string) ($cells[$detection['mode_col']] ?? '')) : '';
                $rawAccounts = $detection['accounts_col'] !== null ? trim((string) ($cells[$accounts_col = $detection['accounts_col']] ?? '')) : '';

                $parsedCode = StudentCodeParser::parse($studentCode);
                $rawProgram = $detection['program_col'] !== null ? strtoupper(trim((string) ($cells[$detection['program_col']] ?? ''))) : '';
                $rawBatch = $detection['batch_col'] !== null ? trim((string) ($cells[$detection['batch_col']] ?? '')) : '';

                $batchNumber = is_numeric($rawBatch) ? (int) $rawBatch : $parsedCode['batch_number'];
                $programCode = $rawProgram !== '' ? $rawProgram : $parsedCode['program_code'];

                $parsedRows[] = [
                    'sheet' => $sheetName,
                    'row_number' => $rowNumber,
                    'student_code' => $studentCode,
                    'name' => $rawName,
                    'phone' => $phoneResult['normalized'],
                    'secondary_phone' => $secondaryPhone,
                    'email' => $email,
                    'program_code' => $programCode,
                    'batch_number' => $batchNumber,
                    'status' => $this->normalizeEnrollmentStatus($rawStatus),
                    'study_mode' => $this->normalizeStudyMode($rawMode),
                    'accounts_status' => $this->normalizeAccountsStatus($rawAccounts),
                    'notes' => $notesParts !== [] ? implode(' | ', $notesParts) : null,
                ];
            }
        }

        return [
            'sheets_scanned' => $sheetsScanned,
            'rows' => $parsedRows,
            'errors' => $errors,
            'warnings' => $warnings,
            'skipped_rows' => $skippedRows,
        ];
    }

    /**
     * @return array<int, list<int|float|string|bool|null>>
     */
    private function readCsvRows(string $path): array
    {
        $handle = fopen($path, 'rb');
        if ($handle === false) {
            throw new RuntimeException("Unable to open CSV file [{$path}].");
        }

        $rows = [];
        $line = 1;
        while (($data = fgetcsv($handle)) !== false) {
            if ($line === 1 && isset($data[0])) {
                // Strip UTF-8 BOM if present
                $data[0] = preg_replace('/^\xEF\xBB\xBF/', '', $data[0]) ?? $data[0];
            }
            $rows[$line] = $data;
            $line++;
        }
        fclose($handle);

        return $rows;
    }

    /**
     * @return array<string, array<int, list<int|float|string|bool|null>>>
     */
    private function readXlsxWorksheets(string $path): array
    {
        $reader = new XlsxReader($path);
        $result = [];
        foreach ($reader->sheetNames() as $name) {
            $result[$name] = $reader->readSheetAsIndexedRows($name, 5000);
        }

        return $result;
    }

    /**
     * @param  array<int, list<int|float|string|bool|null>>  $rows
     * @return array{
     *     header_row: ?int,
     *     id_col: ?int,
     *     name_col: ?int,
     *     phone_col: ?int,
     *     secondary_phone_col: ?int,
     *     email_col: ?int,
     *     program_col: ?int,
     *     batch_col: ?int,
     *     status_col: ?int,
     *     mode_col: ?int,
     *     accounts_col: ?int,
     *     swapped_id_name: bool
     * }
     */
    private function detectColumns(array $rows): array
    {
        $headerRow = null;
        $headerMap = [];

        $rowNumbers = array_slice(array_keys($rows), 0, 25);

        // DIPTI attendance sheets open with lines such as "Teacher's Name", so prefer the real table heading.
        foreach ($rowNumbers as $rowNum) {
            $labels = array_map(static fn (mixed $cell): string => strtolower(trim((string) ($cell ?? ''))), $rows[$rowNum]);
            if (array_intersect(['id', 'student id'], $labels) !== [] && array_intersect(['name', 'student name', 'students name'], $labels) !== []) {
                $rowNumbers = [$rowNum];

                break;
            }
        }

        foreach ($rowNumbers as $rowNum) {
            $cells = $rows[$rowNum];
            $joined = strtolower(implode(' ', array_map(static fn (mixed $v): string => (string) ($v ?? ''), $cells)));
            if (
                str_contains($joined, 'id')
                || str_contains($joined, 'name')
                || str_contains($joined, 'phone')
                || str_contains($joined, 'mobile')
                || str_contains($joined, 'contact')
            ) {
                if (StudentCodeParser::looksLikeStudentCode($cells[0] ?? null) || StudentCodeParser::looksLikeStudentCode($cells[1] ?? null) || StudentCodeParser::looksLikeStudentCode($cells[2] ?? null)) {
                    continue;
                }
                $headerRow = $rowNum;
                foreach ($cells as $colIdx => $cellVal) {
                    $label = strtolower(trim((string) ($cellVal ?? '')));
                    if ($label !== '') {
                        $headerMap[$colIdx] = $label;
                    }
                }
                break;
            }
        }

        $idCol = null;
        $nameCol = null;
        $phoneCol = null;
        $secondaryPhoneCol = null;
        $emailCol = null;
        $programCol = null;
        $batchCol = null;
        $statusCol = null;
        $modeCol = null;
        $accountsCol = null;

        foreach ($headerMap as $colIdx => $label) {
            if ($idCol === null && (str_contains($label, 'student id') || $label === 'id' || str_contains($label, 'student_code') || str_contains($label, 'id no'))) {
                $idCol = $colIdx;
            } elseif ($nameCol === null && (str_contains($label, 'student name') || $label === 'name')) {
                $nameCol = $colIdx;
            } elseif (str_contains($label, 'secondary') || str_contains($label, 'alt')) {
                $secondaryPhoneCol ??= $colIdx;
            } elseif ($phoneCol === null && (str_contains($label, 'phone') || str_contains($label, 'mobile') || str_contains($label, 'contact'))) {
                $phoneCol = $colIdx;
            } elseif ($emailCol === null && (str_contains($label, 'email') || str_contains($label, 'mail'))) {
                $emailCol = $colIdx;
            } elseif ($programCol === null && (str_contains($label, 'program') || str_contains($label, 'course'))) {
                $programCol = $colIdx;
            } elseif ($batchCol === null && str_contains($label, 'batch')) {
                $batchCol = $colIdx;
            } elseif ($accountsCol === null && (str_contains($label, 'account') || str_contains($label, 'dues') || str_contains($label, 'payment'))) {
                $accountsCol = $colIdx;
            } elseif ($modeCol === null && (str_contains($label, 'mode') || str_contains($label, 'online'))) {
                $modeCol = $colIdx;
            } elseif ($statusCol === null && str_contains($label, 'status')) {
                $statusCol = $colIdx;
            }
        }

        // Sample actual data rows to catch swapped ID/Name headers or headerless sheets
        $swapped = false;
        $dataRows = array_filter(
            $rows,
            static fn (int $rNum): bool => $headerRow === null || $rNum > $headerRow,
            ARRAY_FILTER_USE_KEY,
        );

        $idColumnVotes = [];
        $sampleCount = 0;
        foreach ($dataRows as $cells) {
            $foundCodeInRow = false;
            foreach ($cells as $colIdx => $cellVal) {
                if (StudentCodeParser::looksLikeStudentCode($cellVal)) {
                    $idColumnVotes[$colIdx] = ($idColumnVotes[$colIdx] ?? 0) + 1;
                    $foundCodeInRow = true;
                }
            }
            if ($foundCodeInRow) {
                $sampleCount++;
                if ($sampleCount >= 10) {
                    break;
                }
            }
        }

        if ($idColumnVotes !== []) {
            arsort($idColumnVotes);
            $detectedIdCol = (int) array_key_first($idColumnVotes);
            if ($idCol !== null && $nameCol !== null && $detectedIdCol === $nameCol) {
                $swapped = true;
                $nameCol = $idCol;
                $idCol = $detectedIdCol;
            } elseif ($idCol === null) {
                $idCol = $detectedIdCol;
            }
        }

        // Positional fallback for headerless sheets (SL | ID | Name | Phone | Email)
        if ($headerRow === null) {
            $idCol ??= 1;
            $nameCol ??= ($idCol === 0 ? 1 : 2);
            $phoneCol ??= $nameCol + 1;
            $emailCol ??= $nameCol + 2;
        }

        return [
            'header_row' => $headerRow,
            'id_col' => $idCol,
            'name_col' => $nameCol,
            'phone_col' => $phoneCol,
            'secondary_phone_col' => $secondaryPhoneCol,
            'email_col' => $emailCol,
            'program_col' => $programCol,
            'batch_col' => $batchCol,
            'status_col' => $statusCol,
            'mode_col' => $modeCol,
            'accounts_col' => $accountsCol,
            'swapped_id_name' => $swapped,
        ];
    }

    /**
     * Handle mid-sheet column shifts (such as NLP - M where ID/Name shift by 1 column).
     *
     * @param  list<int|float|string|bool|null>  $cells
     * @return array{0: ?int, 1: ?int}
     */
    private function resolveRowIdAndNameColumns(array $cells, ?int $defaultIdCol, ?int $defaultNameCol): array
    {
        if ($defaultIdCol !== null && StudentCodeParser::looksLikeStudentCode($cells[$defaultIdCol] ?? null)) {
            return [$defaultIdCol, $defaultNameCol];
        }

        foreach ($cells as $colIdx => $cellVal) {
            if (StudentCodeParser::looksLikeStudentCode($cellVal)) {
                $candidateNameCol = $defaultNameCol === $colIdx
                    ? ($defaultIdCol ?? $colIdx + 1)
                    : (($cells[$colIdx + 1] ?? null) !== null ? $colIdx + 1 : $defaultNameCol);

                return [$colIdx, $candidateNameCol];
            }
        }

        return [$defaultIdCol, $defaultNameCol];
    }

    /**
     * @param  list<int|float|string|bool|null>  $cells
     */
    private function rowHasAnyPhone(array $cells): bool
    {
        foreach ($cells as $cell) {
            $digits = preg_replace('/\D+/', '', (string) ($cell ?? '')) ?? '';
            if (strlen($digits) >= 10) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  list<string>  $nonEmptyValues
     */
    private function isDividerOrFooterRow(array $nonEmptyValues): bool
    {
        $joined = strtolower(implode(' ', $nonEmptyValues));

        if (
            str_contains($joined, 'total student')
            || str_contains($joined, 'drop/hold')
            || str_contains($joined, 'drop out')
            || str_starts_with($joined, 'pgdds')
        ) {
            foreach ($nonEmptyValues as $val) {
                if (StudentCodeParser::looksLikeStudentCode($val)) {
                    return false;
                }
            }

            return true;
        }

        return false;
    }

    private function normalizeEnrollmentStatus(string $value): string
    {
        return match (strtoupper(trim($value))) {
            'DO', 'DROP OUT', 'DROPOUT' => EnrollmentStatus::Do->value,
            'BT', 'BATCH TRANSFER', 'TRANSFER' => EnrollmentStatus::Bt->value,
            'COMPLETED', 'PASS' => EnrollmentStatus::Completed->value,
            default => EnrollmentStatus::Active->value,
        };
    }

    private function normalizeStudyMode(string $value): string
    {
        return match (strtolower(trim($value))) {
            'online' => StudyMode::Online->value,
            'hybrid' => StudyMode::Hybrid->value,
            default => StudyMode::Physical->value,
        };
    }

    private function normalizeAccountsStatus(string $value): string
    {
        $lower = strtolower(trim($value));
        if (str_contains($lower, 'hold')) {
            return AccountsStatus::PaymentHold->value;
        }
        if (str_contains($lower, 'due') || str_contains($lower, 'follow')) {
            return AccountsStatus::DuesFollowUp->value;
        }

        return AccountsStatus::Clear->value;
    }
}
