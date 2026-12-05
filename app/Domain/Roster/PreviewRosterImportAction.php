<?php

namespace App\Domain\Roster;

use App\Models\Batch;
use App\Models\Program;
use App\Models\Student;

final class PreviewRosterImportAction
{
    public function __construct(
        private readonly RosterFileParser $parser,
    ) {}

    /**
     * Run dry-run validation and conflict detection against existing database records.
     *
     * @return array{
     *     sheets_scanned: list<string>,
     *     total_parsed: int,
     *     valid_count: int,
     *     error_count: int,
     *     warning_count: int,
     *     skipped_rows: int,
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
     *         notes: ?string,
     *         existing_student: bool,
     *         resolved_program_id: ?int,
     *         resolved_batch_id: ?int
     *     }>,
     *     errors: list<array{sheet: string, row_number: int, student_code: ?string, field: string, message: string}>,
     *     warnings: list<array{sheet: string, row_number: int, message: string}>
     * }
     */
    public function execute(
        string $filePath,
        string $originalFilename = '',
        ?int $fallbackBatchId = null,
        ?int $fallbackProgramId = null,
    ): array {
        $parsed = $this->parser->parse($filePath, $originalFilename);

        $programsByCode = Program::query()->pluck('id', 'code')->all();
        $batchesByNumber = Batch::query()->pluck('id', 'batch_number')->all();
        $existingCodes = Student::query()
            ->whereIn('student_code', array_column($parsed['rows'], 'student_code'))
            ->pluck('id', 'student_code')
            ->all();

        $previewRows = [];
        $errors = $parsed['errors'];

        foreach ($parsed['rows'] as $row) {
            $programId = $row['program_code'] !== null && isset($programsByCode[$row['program_code']])
                ? (int) $programsByCode[$row['program_code']]
                : $fallbackProgramId;

            $batchId = $row['batch_number'] !== null && isset($batchesByNumber[$row['batch_number']])
                ? (int) $batchesByNumber[$row['batch_number']]
                : $fallbackBatchId;

            if ($programId === null) {
                $errors[] = [
                    'sheet' => $row['sheet'],
                    'row_number' => $row['row_number'],
                    'student_code' => $row['student_code'],
                    'field' => 'program_id',
                    'message' => 'Unable to resolve program ['.($row['program_code'] ?? 'none').']; select a fallback program.',
                ];

                continue;
            }

            if ($batchId === null) {
                $errors[] = [
                    'sheet' => $row['sheet'],
                    'row_number' => $row['row_number'],
                    'student_code' => $row['student_code'],
                    'field' => 'batch_id',
                    'message' => 'Unable to resolve batch ['.($row['batch_number'] ?? 'none').']; select a fallback batch.',
                ];

                continue;
            }

            $previewRows[] = [
                ...$row,
                'existing_student' => isset($existingCodes[$row['student_code']]),
                'resolved_program_id' => $programId,
                'resolved_batch_id' => $batchId,
            ];
        }

        return [
            'sheets_scanned' => $parsed['sheets_scanned'],
            'total_parsed' => count($previewRows) + count($errors),
            'valid_count' => count($previewRows),
            'error_count' => count($errors),
            'warning_count' => count($parsed['warnings']),
            'skipped_rows' => $parsed['skipped_rows'],
            'rows' => $previewRows,
            'errors' => $errors,
            'warnings' => $parsed['warnings'],
        ];
    }
}
