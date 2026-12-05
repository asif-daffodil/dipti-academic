<?php

namespace App\Domain\Tabulation;

use App\Models\Offering;
use App\Support\Spreadsheets\XlsxWriter;

final class TabulationXlsxExporter
{
    public function __construct(
        private readonly TabulationBuilder $builder,
        private readonly XlsxWriter $xlsxWriter,
    ) {}

    public function export(Offering $offering): string
    {
        $data = $this->builder->build($offering);
        $colCount = 3 + count($data['components']) + ($data['include_total_column'] ? 1 : 0);
        $lastColLetter = XlsxWriter::columnIndexToLetter($colCount - 1);

        $rows = [
            [['value' => $data['institute_name'], 'style' => 1]],
            [['value' => $data['semester_heading'], 'style' => 1]],
            [['value' => $data['batch_line'].' | '.$data['subject_line'], 'style' => 1]],
            [['value' => $data['date_line'], 'style' => 1]],
            [['value' => $data['teacher_line'], 'style' => 0]],
            [],
        ];

        $merges = [
            "A1:{$lastColLetter}1",
            "A2:{$lastColLetter}2",
            "A3:{$lastColLetter}3",
            "A4:{$lastColLetter}4",
            "A5:{$lastColLetter}5",
        ];

        $headerRow = [
            ['value' => 'SL NO', 'style' => 2],
            ['value' => 'STUDENT ID', 'style' => 2],
            ['value' => 'STUDENT NAME', 'style' => 2],
        ];
        foreach ($data['components'] as $comp) {
            $headerRow[] = ['value' => $comp['label'], 'style' => 2];
        }
        if ($data['include_total_column']) {
            $headerRow[] = ['value' => 'Total Marks', 'style' => 2];
        }
        $rows[] = $headerRow;

        $marksOnRowNum = count($rows) + 1;
        $marksOnRow = [
            ['value' => 'MARKS ON', 'style' => 5],
            ['value' => '', 'style' => 5],
            ['value' => '', 'style' => 5],
        ];
        foreach ($data['components'] as $comp) {
            $marksOnRow[] = ['value' => $comp['max'], 'style' => 5];
        }
        if ($data['include_total_column']) {
            $marksOnRow[] = ['value' => $data['total_max'], 'style' => 5];
        }
        $rows[] = $marksOnRow;
        $merges[] = "A{$marksOnRowNum}:C{$marksOnRowNum}";

        if ($data['pass_on'] !== null) {
            $passRowNum = count($rows) + 1;
            $passRow = [
                ['value' => 'PASS ON', 'style' => 5],
                ['value' => '', 'style' => 5],
                ['value' => '', 'style' => 5],
                ['value' => $data['pass_on'], 'style' => 5],
            ];
            for ($i = 4; $i < $colCount; $i++) {
                $passRow[] = ['value' => '', 'style' => 5];
            }
            $rows[] = $passRow;
            $merges[] = "A{$passRowNum}:C{$passRowNum}";
            if ($colCount > 4) {
                $merges[] = "D{$passRowNum}:{$lastColLetter}{$passRowNum}";
            }
        }

        foreach ($data['rows'] as $row) {
            $excelRow = [
                ['value' => $row['sl'], 'style' => 4],
                ['value' => $row['student_code'], 'style' => 4],
                ['value' => $row['student_name'], 'style' => 3],
            ];
            foreach ($data['components'] as $comp) {
                $cellStr = $row['cells'][$comp['key']] ?? '';
                $excelRow[] = [
                    'value' => is_numeric($cellStr) ? (float) $cellStr : $cellStr,
                    'style' => 4,
                ];
            }
            if ($data['include_total_column']) {
                $excelRow[] = [
                    'value' => is_numeric($row['total_display']) ? (float) $row['total_display'] : $row['total_display'],
                    'style' => $row['passed'] ? 5 : 6,
                ];
            }
            $rows[] = $excelRow;
        }

        $rows[] = [];
        $rows[] = array_map(static fn (string $sig): array => ['value' => $sig, 'style' => 0], $data['signatures']);

        $columnWidths = [8.0, 18.0, 28.0];
        for ($i = 3; $i < $colCount; $i++) {
            $columnWidths[] = 13.0;
        }

        return $this->xlsxWriter->toBinary([
            [
                'name' => 'Tabulation',
                'rows' => $rows,
                'merges' => $merges,
                'column_widths' => $columnWidths,
                'landscape' => $data['landscape'],
            ],
        ]);
    }
}
