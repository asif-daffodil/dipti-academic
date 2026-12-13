<?php

namespace App\Domain\Sheets;

use App\Support\Spreadsheets\XlsxWriter;

final class SheetXlsxExporter
{
    private const int PLAIN = 0;

    private const int TITLE = 1;

    private const int HEADER = 2;

    private const int LEFT = 3;

    private const int CENTER = 4;

    private const int SUMMARY = 5;

    public function __construct(
        private readonly XlsxWriter $xlsxWriter,
    ) {}

    public function export(SheetDocument ...$documents): string
    {
        return $this->xlsxWriter->toBinary(array_map($this->worksheet(...), array_values($documents)));
    }

    /**
     * @return array{name: string, rows: list<list<array{value: int|float|string|null, style: int}>>, merges: list<string>, column_widths: array<int, float>, landscape: bool}
     */
    private function worksheet(SheetDocument $document): array
    {
        $lastColumn = XlsxWriter::columnIndexToLetter(max(0, count($document->columns) - 1));
        $rows = [];
        $merges = [];

        foreach ([[$document->titles, self::TITLE], [$document->details, self::PLAIN]] as [$lines, $style]) {
            foreach ($lines as $line) {
                $rows[] = [['value' => $line, 'style' => $style]];
                $merges[] = 'A'.count($rows).":{$lastColumn}".count($rows);
            }
        }

        if ($document->groups !== []) {
            $groupRow = [];
            $rowNumber = count($rows) + 1;
            foreach ($document->groups as $group) {
                $start = count($groupRow);
                $groupRow[] = ['value' => $group['label'], 'style' => self::HEADER];
                for ($i = 1; $i < $group['span']; $i++) {
                    $groupRow[] = ['value' => '', 'style' => self::HEADER];
                }
                if ($group['span'] > 1) {
                    $merges[] = XlsxWriter::columnIndexToLetter($start).$rowNumber
                        .':'.XlsxWriter::columnIndexToLetter($start + $group['span'] - 1).$rowNumber;
                }
            }
            $rows[] = $groupRow;
        }

        $rows[] = array_map(
            static fn (array $column): array => ['value' => $column['label'], 'style' => self::HEADER],
            $document->columns,
        );

        foreach ($document->summaryRows as $summaryRow) {
            $rows[] = array_map(
                static fn (string|int|float|null $value): array => ['value' => $value ?? '', 'style' => self::SUMMARY],
                $summaryRow,
            );
        }

        foreach ($document->rows as $row) {
            $cells = [];
            foreach ($row as $index => $value) {
                $cells[] = [
                    'value' => $value ?? '',
                    'style' => ($document->columns[$index]['align'] ?? 'left') === 'center' ? self::CENTER : self::LEFT,
                ];
            }
            $rows[] = $cells;
        }

        if ($document->notes !== []) {
            $rows[] = [];
        }
        foreach ($document->notes as $note) {
            $rows[] = [['value' => $note, 'style' => self::PLAIN]];
        }
        if ($document->signatures !== []) {
            $rows[] = [];
            $rows[] = [];
            $rows[] = [['value' => implode('          ', $document->signatures), 'style' => self::PLAIN]];
        }

        return [
            'name' => $document->name,
            'rows' => $rows,
            'merges' => $merges,
            'column_widths' => $this->columnWidths($document),
            'landscape' => $document->landscape,
        ];
    }

    /**
     * @return array<int, float>
     */
    private function columnWidths(SheetDocument $document): array
    {
        $widths = [];
        foreach ($document->columns as $index => $column) {
            $longest = mb_strlen($column['label']);
            foreach ($document->rows as $row) {
                $longest = max($longest, mb_strlen((string) ($row[$index] ?? '')));
            }
            $widths[$index] = (float) min(40, max(7, $longest + 3));
        }

        return $widths;
    }
}
