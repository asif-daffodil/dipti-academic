<?php

namespace App\Domain\Tabulation;

use App\Models\Offering;
use App\Support\Spreadsheets\DocxWriter;

final class TabulationDocxExporter
{
    public function __construct(
        private readonly TabulationBuilder $builder,
        private readonly DocxWriter $docxWriter,
    ) {}

    public function export(Offering $offering): string
    {
        $data = $this->builder->build($offering);

        $headers = [
            ['text' => $data['institute_name'], 'align' => 'center', 'bold' => true, 'size' => 13],
            ['text' => $data['semester_heading'], 'align' => 'center', 'bold' => true, 'size' => 11],
            ['text' => $data['batch_line'], 'align' => 'center', 'bold' => true, 'size' => 10],
            ['text' => $data['subject_line'], 'align' => 'center', 'bold' => true, 'size' => 10],
            ['text' => $data['date_line'], 'align' => 'center', 'bold' => false, 'size' => 10],
            ['text' => $data['teacher_line'], 'align' => 'left', 'bold' => true, 'size' => 10],
        ];

        $totalTableCols = 3 + count($data['components']) + ($data['include_total_column'] ? 1 : 0);
        $usableTwips = $data['landscape'] ? 15300 : 10400;
        $slW = 650;
        $idW = 1950;
        $nameW = 2800;
        $remainingCols = max(1, $totalTableCols - 3);
        $compW = intdiv($usableTwips - ($slW + $idW + $nameW), $remainingCols);

        $widths = [$slW, $idW, $nameW];
        for ($i = 0; $i < $remainingCols; $i++) {
            $widths[] = $compW;
        }

        $headerCells = [
            ['text' => 'SL NO', 'bold' => true, 'fill' => 'E2E8F0', 'align' => 'center'],
            ['text' => 'STUDENT ID', 'bold' => true, 'fill' => 'E2E8F0', 'align' => 'center'],
            ['text' => 'STUDENT NAME', 'bold' => true, 'fill' => 'E2E8F0', 'align' => 'left'],
        ];
        foreach ($data['components'] as $comp) {
            $headerCells[] = ['text' => $comp['label'], 'bold' => true, 'fill' => 'E2E8F0', 'align' => 'center'];
        }
        if ($data['include_total_column']) {
            $headerCells[] = ['text' => 'Total Marks', 'bold' => true, 'fill' => 'E2E8F0', 'align' => 'center'];
        }

        $marksOnCells = [
            ['text' => 'MARKS ON', 'bold' => true, 'fill' => 'F1F5F9', 'align' => 'center', 'grid_span' => 3],
        ];
        foreach ($data['components'] as $comp) {
            $marksOnCells[] = ['text' => (string) $comp['max'], 'bold' => true, 'fill' => 'F1F5F9', 'align' => 'center'];
        }
        if ($data['include_total_column']) {
            $marksOnCells[] = ['text' => (string) $data['total_max'], 'bold' => true, 'fill' => 'F1F5F9', 'align' => 'center'];
        }

        $tableRows = [
            ['header' => true, 'cells' => $headerCells],
            ['header' => true, 'cells' => $marksOnCells],
        ];

        if ($data['pass_on'] !== null) {
            $passOnCells = [
                ['text' => 'PASS ON', 'bold' => true, 'fill' => 'F8FAFC', 'align' => 'center', 'grid_span' => 3],
                [
                    'text' => (string) $data['pass_on'],
                    'bold' => true,
                    'fill' => 'F8FAFC',
                    'align' => 'center',
                    'grid_span' => $remainingCols,
                ],
            ];
            $tableRows[] = ['header' => true, 'cells' => $passOnCells];
        }

        foreach ($data['rows'] as $row) {
            $rowCells = [
                ['text' => (string) $row['sl'], 'align' => 'center'],
                ['text' => $row['student_code'], 'align' => 'center'],
                ['text' => $row['student_name'], 'align' => 'left'],
            ];
            foreach ($data['components'] as $comp) {
                $rowCells[] = ['text' => $row['cells'][$comp['key']] ?? '', 'align' => 'center'];
            }
            if ($data['include_total_column']) {
                $rowCells[] = ['text' => $row['total_display'], 'bold' => true, 'align' => 'center'];
            }
            $tableRows[] = ['header' => false, 'cells' => $rowCells];
        }

        return $this->docxWriter->toBinary([
            'landscape' => $data['landscape'],
            'headers' => $headers,
            'table' => [
                'column_widths_twips' => $widths,
                'rows' => $tableRows,
            ],
            'signatures' => $data['signatures'],
        ]);
    }
}
