<?php

namespace App\Domain\Marks;

use App\Domain\Offerings\OfferingRosterResolver;
use App\Domain\Sheets\SheetRowReader;
use App\Enums\MarksWorkflowStatus;
use App\Models\AssessmentMark;
use App\Models\Offering;
use App\Models\User;
use App\Support\Spreadsheets\XlsxReader;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Reads marks from the demo sheet or from DIPTI's own tabulation layout. A blank cell keeps the
 * mark that is already saved, and nothing is saved when any row has a problem.
 */
final class ImportMarksSheetAction
{
    private const array ID_HEADINGS = ['studentid', 'studentsid', 'id', 'idno'];

    /** @var array<string, list<string>> */
    private const array HEADING_ALIASES = [
        'mid' => ['mid', 'midterm', 'midtermexam', 'midexam'],
        'final_exam' => ['final', 'finalexam', 'finalterm', 'exam'],
        'viva' => ['viva', 'vivavoce'],
        'project' => ['project', 'practicalproject', 'projectmark'],
    ];

    public function __construct(
        private readonly OfferingRosterResolver $rosterResolver,
        private readonly SaveOfferingMarksAction $saveMarks,
        private readonly SyncOfferingAttendanceAction $syncAttendance,
        private readonly SyncLinkedMarksToFinalAction $linkedMarks,
    ) {}

    /**
     * Import one Mid or Final sheet and return how many students received marks.
     */
    public function execute(Offering $sheet, User $actor, string $path): int
    {
        $tables = $this->readTables($path, $sheet);
        if ($tables === []) {
            $this->fail(['No mark table was found. Download the demo sheet of this class and type the marks there.']);
        }

        $table = $tables[0];
        if ($table['class_no'] !== null && $table['class_no'] !== $sheet->id) {
            $this->fail(['This file belongs to another class or exam. Download the demo sheet from this page.']);
        }

        return DB::transaction(fn (): int => $this->saveTable($sheet, $actor, $table['rows']));
    }

    /**
     * Import a workbook with one worksheet per class, matched by the "Class No" line on each worksheet.
     *
     * @param  Collection<int, Offering>  $sheets
     * @return array{classes: int, students: int}
     */
    public function executeWorkbook(Collection $sheets, User $actor, string $path): array
    {
        return DB::transaction(function () use ($sheets, $actor, $path): array {
            $classes = 0;
            $students = 0;

            foreach ($sheets as $sheet) {
                $table = Arr::first(
                    $this->readTables($path, $sheet),
                    static fn (array $table): bool => $table['class_no'] === $sheet->id,
                );
                if ($table === null || $this->hasNoMarks($sheet, $table['rows'])) {
                    continue;
                }

                $students += $this->saveTable($sheet, $actor, $table['rows']);
                $classes++;
            }

            if ($classes === 0) {
                $this->fail(['No marks were found for these classes. Download the demo workbook and type the marks there.']);
            }

            return ['classes' => $classes, 'students' => $students];
        });
    }

    /**
     * @param  array<int, array{student_code: string, scores: array<string, int|float|string>}>  $rows
     */
    private function saveTable(Offering $sheet, User $actor, array $rows): int
    {
        $label = $sheet->subject->name;
        if ($sheet->marks_workflow_status !== MarksWorkflowStatus::Draft) {
            $this->fail(["{$label}: this sheet is already submitted. It must be sent back before marks can change."]);
        }

        $this->syncAttendance->execute($sheet, $actor);

        $roster = $this->rosterResolver->resolve($sheet)
            ->keyBy(static fn ($enrollment): string => strtoupper($enrollment->student->student_code));
        $savedMarks = AssessmentMark::query()->where('offering_id', $sheet->id)->get()->keyBy('enrollment_id');

        $entries = [];
        $rowNumbers = [];
        $errors = [];
        foreach ($rows as $rowNumber => $row) {
            $enrollment = $roster->get($row['student_code']);
            if ($enrollment === null) {
                $errors[] = "Row {$rowNumber}: {$row['student_code']} is not in this class.";

                continue;
            }
            if ($row['scores'] === []) {
                continue;
            }

            $saved = $savedMarks->get($enrollment->id);
            $scores = [...($saved->component_scores ?? []), ...$row['scores']];
            if ($saved?->attendance_auto_score !== null) {
                $scores['attendance'] = $saved->component_scores['attendance'] ?? $saved->attendance_auto_score;
            }

            $entries[] = [
                'enrollment_id' => $enrollment->id,
                'component_scores' => $scores,
                'status_code' => $saved?->status_code,
            ];
            $rowNumbers[] = $rowNumber;
        }

        $this->fail($errors);
        if ($entries === []) {
            $this->fail(['The mark columns are empty. Type the marks and import the file again.']);
        }

        try {
            $this->saveMarks->execute($sheet, $actor, $entries, 'Marks imported from Excel');
        } catch (ValidationException $exception) {
            foreach ($exception->errors() as $field => $messages) {
                $index = preg_match('/^entries\.(\d+)\./', $field, $matches) === 1 ? (int) $matches[1] : null;
                $errors[] = ($index !== null ? "Row {$rowNumbers[$index]}: " : '').$messages[0];
            }
            $this->fail($errors);
        }

        return count($entries);
    }

    /**
     * @return list<array{class_no: ?int, rows: array<int, array{student_code: string, scores: array<string, int|float|string>}>}>
     */
    private function readTables(string $path, Offering $sheet): array
    {
        try {
            $reader = new XlsxReader($path);
        } catch (RuntimeException) {
            $this->fail(['This file could not be read. Save it as an Excel (.xlsx) file and try again.']);

            return [];
        }

        $componentKeys = array_map(strval(...), array_keys($sheet->resolveEffectiveScheme()->definition['components'] ?? []));
        $labels = array_map(
            static fn (array $component): string => (string) ($component['label'] ?? ''),
            $sheet->resolveEffectiveScheme()->definition['components'] ?? [],
        );

        $tables = [];
        foreach ($reader->sheetNames() as $sheetName) {
            $rows = $reader->readSheetAsIndexedRows($sheetName);
            $classNo = null;
            $headingRow = null;
            $idColumn = null;
            $scoreColumns = [];

            foreach ($rows as $rowNumber => $cells) {
                foreach ($cells as $cell) {
                    if (preg_match('/^Class No:\s*(\d+)/i', trim((string) $cell), $matches) === 1) {
                        $classNo = (int) $matches[1];
                    }
                }

                [$idColumn, $scoreColumns] = $this->matchHeadings($cells, $componentKeys, $labels);
                if ($idColumn !== null && $scoreColumns !== []) {
                    $headingRow = $rowNumber;

                    break;
                }
            }

            if ($headingRow === null) {
                continue;
            }

            $records = [];
            foreach ($rows as $rowNumber => $cells) {
                $studentCode = strtoupper(trim((string) ($cells[$idColumn] ?? '')));
                if ($rowNumber <= $headingRow || $studentCode === '') {
                    continue;
                }

                $scores = [];
                foreach ($scoreColumns as $componentKey => $column) {
                    $value = $cells[$column] ?? null;
                    if ($value !== null && ! is_bool($value) && trim((string) $value) !== '') {
                        $scores[$componentKey] = is_string($value) ? trim($value) : $value;
                    }
                }
                $records[$rowNumber] = ['student_code' => $studentCode, 'scores' => $scores];
            }

            if ($records !== []) {
                $tables[] = ['class_no' => $classNo, 'rows' => $records];
            }
        }

        return $tables;
    }

    /**
     * @param  list<int|float|string|bool|null>  $cells
     * @param  list<string>  $componentKeys
     * @param  array<string, string>  $labels
     * @return array{0: ?int, 1: array<string, int>}
     */
    private function matchHeadings(array $cells, array $componentKeys, array $labels): array
    {
        $idColumn = null;
        $scoreColumns = [];

        foreach ($cells as $column => $cell) {
            $heading = SheetRowReader::normalize((string) $cell);
            if ($heading === '') {
                continue;
            }
            if ($idColumn === null && in_array($heading, self::ID_HEADINGS, true)) {
                $idColumn = $column;

                continue;
            }

            $heading = preg_replace('/(marks?)?\d*$/', '', $heading) ?? $heading;
            foreach ($componentKeys as $componentKey) {
                $names = [
                    SheetRowReader::normalize($componentKey),
                    SheetRowReader::normalize($labels[$componentKey] ?? ''),
                    ...(self::HEADING_ALIASES[$componentKey] ?? []),
                ];
                if (! isset($scoreColumns[$componentKey]) && in_array($heading, $names, true)) {
                    $scoreColumns[$componentKey] = $column;

                    break;
                }
            }
        }

        return [$idColumn, $scoreColumns];
    }

    /**
     * The demo workbook already carries marks that come from other sheets, so those alone do not count.
     *
     * @param  array<int, array{student_code: string, scores: array<string, int|float|string>}>  $rows
     */
    private function hasNoMarks(Offering $sheet, array $rows): bool
    {
        $automatic = ['attendance', ...array_keys($this->linkedMarks->linkedScoresFor($sheet))];
        foreach ($rows as $row) {
            if (array_diff(array_keys($row['scores']), $automatic) !== []) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  list<string>  $errors
     */
    private function fail(array $errors): void
    {
        if ($errors === []) {
            return;
        }

        $shown = array_slice($errors, 0, 12);
        if (count($errors) > count($shown)) {
            $shown[] = '… and '.(count($errors) - count($shown)).' more.';
        }

        throw ValidationException::withMessages(['file' => implode("\n", $shown)]);
    }
}
