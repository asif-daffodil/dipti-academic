<?php

namespace App\Domain\Sheets;

use App\Support\Spreadsheets\XlsxReader;
use Illuminate\Validation\ValidationException;
use RuntimeException;

final class SheetRowReader
{
    /**
     * Read the first worksheet, find its heading row, and return the rows below it keyed by column.
     *
     * @param  list<array{key: string, label: string, required?: bool}>  $columns
     * @return array<int, array<string, string|null>> Keyed by the row number shown in Excel.
     */
    public function read(string $path, array $columns): array
    {
        try {
            $reader = new XlsxReader($path);
            $rows = $reader->readSheetAsIndexedRows($reader->sheetNames()[0] ?? '');
        } catch (RuntimeException) {
            throw ValidationException::withMessages([
                'file' => 'This file could not be read. Save it as an Excel (.xlsx) file and try again.',
            ]);
        }

        $headingRow = null;
        $positions = null;
        foreach ($rows as $rowNumber => $cells) {
            $positions = $this->matchColumns($cells, $columns);
            if ($positions !== null) {
                $headingRow = $rowNumber;

                break;
            }
        }

        if ($headingRow === null || $positions === null) {
            $required = array_column(array_filter($columns, static fn (array $column): bool => $column['required'] ?? false), 'label');

            throw ValidationException::withMessages([
                'file' => 'The heading row was not found. The sheet needs these columns: '.implode(', ', $required).'. Download the demo sheet to see the format.',
            ]);
        }

        $records = [];
        foreach ($rows as $rowNumber => $cells) {
            if ($rowNumber <= $headingRow) {
                continue;
            }

            $record = [];
            foreach ($columns as $column) {
                $position = $positions[$column['key']] ?? null;
                $value = $position !== null ? trim((string) ($cells[$position] ?? '')) : '';
                $record[$column['key']] = $value !== '' ? $value : null;
            }

            if (array_filter($record, static fn (?string $value): bool => $value !== null) !== []) {
                $records[$rowNumber] = $record;
            }
        }

        return $records;
    }

    /**
     * @param  list<int|float|string|bool|null>  $cells
     * @param  list<array{key: string, label: string, required?: bool}>  $columns
     * @return array<string, int>|null
     */
    private function matchColumns(array $cells, array $columns): ?array
    {
        $headings = array_map(static fn (mixed $cell): string => self::normalize((string) $cell), $cells);
        $positions = [];

        foreach ($columns as $column) {
            $position = array_search(self::normalize($column['label']), $headings, true);
            if ($position !== false) {
                $positions[$column['key']] = $position;
            } elseif ($column['required'] ?? false) {
                return null;
            }
        }

        return $positions;
    }

    public static function normalize(string $label): string
    {
        // Sheets made before "Program" was renamed to "Course" still import
        return str_replace('program', 'course', preg_replace('/[^a-z0-9]+/', '', strtolower($label)) ?? '');
    }
}
