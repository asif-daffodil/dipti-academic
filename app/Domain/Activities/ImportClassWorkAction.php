<?php

namespace App\Domain\Activities;

use App\Domain\Offerings\OfferingRosterResolver;
use App\Domain\Sheets\SheetRowReader;
use App\Enums\ClassWorkKind;
use App\Models\Offering;
use App\Models\User;
use App\Support\Spreadsheets\XlsxReader;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Reads class test or assignment marks from Excel. A column is recognised by a heading such as
 * "Class Test 1 (10)"; one that does not exist yet is added when it holds marks.
 */
final class ImportClassWorkAction
{
    private const string ITEM_HEADING = '/^(.{1,100}?)\s*\(\s*(\d+(?:\.\d+)?)\s*\)$/';

    public function __construct(
        private readonly ClassWorkSheetBuilder $sheetBuilder,
        private readonly OfferingRosterResolver $rosterResolver,
        private readonly SaveClassWorkAction $saveClassWork,
    ) {}

    /**
     * @return int Number of changed marks.
     */
    public function execute(Offering $class, ClassWorkKind $kind, User $actor, string $path): int
    {
        [$idColumn, $headings, $rows] = $this->read($class, $path);
        $roster = $this->rosterResolver->resolve($class)
            ->mapWithKeys(static fn ($enrollment): array => [strtoupper($enrollment->student->student_code) => $enrollment->id]);

        $errors = [];
        $cells = [];
        foreach ($rows as $rowNumber => $row) {
            $studentCode = strtoupper(trim((string) ($row[$idColumn] ?? '')));
            if ($studentCode === '') {
                continue;
            }
            $enrollmentId = $roster->get($studentCode);

            foreach ($headings as $column => $heading) {
                $value = trim((string) ($row[$column] ?? ''));
                if ($value === '') {
                    continue;
                }
                if ($enrollmentId === null) {
                    $errors[] = "Row {$rowNumber}: {$studentCode} is not in this class.";

                    break;
                }
                $cells[$column][$enrollmentId] = $value;
            }
        }

        $this->failWith($errors);
        if ($cells === []) {
            $this->failWith(['The mark columns are empty. Type the marks and import the file again.']);
        }

        return DB::transaction(function () use ($class, $kind, $actor, $headings, $cells): int {
            $items = $this->sheetBuilder->items($class, $kind)
                ->keyBy(static fn ($item): string => SheetRowReader::normalize($item->title));

            $marks = [];
            foreach ($cells as $column => $byStudent) {
                [$title, $max] = $headings[$column];
                $item = $items->get(SheetRowReader::normalize($title));
                if ($item !== null && $item->max_marks !== $max) {
                    $this->failWith(["{$item->title} is out of {$item->max_marks} here, but {$max} in the file."]);
                }
                $item ??= $this->saveClassWork->createItem($class, $kind, $actor, ['title' => $title, 'max' => $max]);
                $marks[$item->id] = $byStudent;
            }

            try {
                return $this->saveClassWork->saveMarks($class, $kind, $actor, $marks);
            } catch (ValidationException $exception) {
                $this->failWith([$exception->getMessage()]);

                return 0;
            }
        });
    }

    /**
     * @return array{0: int, 1: array<int, array{0: string, 1: float}>, 2: array<int, list<int|float|string|bool|null>>}
     */
    private function read(Offering $class, string $path): array
    {
        try {
            $reader = new XlsxReader($path);
            $rows = $reader->readSheetAsIndexedRows($reader->sheetNames()[0] ?? '');
        } catch (RuntimeException) {
            throw ValidationException::withMessages([
                'file' => 'This file could not be read. Save it as an Excel (.xlsx) file and try again.',
            ]);
        }

        foreach ($rows as $rowNumber => $row) {
            $idColumn = null;
            $headings = [];
            foreach ($row as $column => $cell) {
                $text = trim((string) $cell);
                if (preg_match('/^Class No:\s*(\d+)/i', $text, $matches) === 1 && (int) $matches[1] !== $class->id) {
                    $this->failWith(['This file belongs to another class. Download the demo sheet from this page.']);
                }
                if (in_array(SheetRowReader::normalize($text), ['studentid', 'studentsid', 'id', 'idno'], true)) {
                    $idColumn = $column;
                } elseif (preg_match(self::ITEM_HEADING, $text, $matches) === 1) {
                    $headings[$column] = [trim($matches[1]), (float) $matches[2]];
                }
            }

            if ($idColumn !== null && $headings !== []) {
                return [$idColumn, $headings, array_filter($rows, static fn (int $number): bool => $number > $rowNumber, ARRAY_FILTER_USE_KEY)];
            }
        }

        throw ValidationException::withMessages([
            'file' => 'No mark columns were found. The heading row needs Student ID and a name with full marks, for example: Class Test 1 (10).',
        ]);
    }

    /**
     * @param  list<string>  $errors
     */
    private function failWith(array $errors): void
    {
        if ($errors !== []) {
            throw ValidationException::withMessages(['file' => implode("\n", array_slice($errors, 0, 12))]);
        }
    }
}
