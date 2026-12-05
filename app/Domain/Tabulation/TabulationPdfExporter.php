<?php

namespace App\Domain\Tabulation;

use App\Domain\Documents\Contracts\PdfRendererInterface;
use App\Domain\Documents\Data\PdfDocumentSpec;
use App\Models\Offering;

final class TabulationPdfExporter
{
    public function __construct(
        private readonly TabulationBuilder $builder,
        private readonly PdfRendererInterface $pdfRenderer,
    ) {}

    public function export(Offering $offering): string
    {
        $data = $this->builder->build($offering);

        $columns = [
            ['label' => 'SL', 'width' => 6.0, 'align' => 'center'],
            ['label' => 'STUDENT ID', 'width' => 17.0, 'align' => 'center'],
            ['label' => 'STUDENT NAME', 'width' => 24.0, 'align' => 'left'],
        ];
        foreach ($data['components'] as $comp) {
            $columns[] = ['label' => $comp['label'], 'width' => 10.0, 'align' => 'center'];
        }
        if ($data['include_total_column']) {
            $columns[] = ['label' => 'Total Marks', 'width' => 11.0, 'align' => 'center'];
        }

        $marksOnRow = [
            ['text' => '-', 'bold' => true, 'fill' => '#F1F5F9'],
            ['text' => 'MARKS ON', 'bold' => true, 'fill' => '#F1F5F9'],
            ['text' => '', 'bold' => true, 'fill' => '#F1F5F9'],
        ];
        foreach ($data['components'] as $comp) {
            $marksOnRow[] = ['text' => (string) $comp['max'], 'bold' => true, 'fill' => '#F1F5F9'];
        }
        if ($data['include_total_column']) {
            $marksOnRow[] = ['text' => (string) $data['total_max'], 'bold' => true, 'fill' => '#F1F5F9'];
        }

        $tableRows = [$marksOnRow];

        if ($data['pass_on'] !== null) {
            $passRow = [
                ['text' => '-', 'bold' => true, 'fill' => '#F8FAFC'],
                ['text' => 'PASS ON', 'bold' => true, 'fill' => '#F8FAFC'],
                ['text' => (string) $data['pass_on'], 'bold' => true, 'fill' => '#F8FAFC'],
            ];
            for ($i = 3; $i < count($columns); $i++) {
                $passRow[] = ['text' => $i === count($columns) - 1 ? (string) $data['pass_on'] : '-', 'bold' => true, 'fill' => '#F8FAFC'];
            }
            $tableRows[] = $passRow;
        }

        foreach ($data['rows'] as $row) {
            $cells = [
                ['text' => (string) $row['sl']],
                ['text' => $row['student_code']],
                ['text' => $row['student_name']],
            ];
            foreach ($data['components'] as $comp) {
                $cells[] = ['text' => $row['cells'][$comp['key']] ?? ''];
            }
            if ($data['include_total_column']) {
                $cells[] = ['text' => $row['total_display'], 'bold' => true];
            }
            $tableRows[] = $cells;
        }

        $spec = new PdfDocumentSpec(
            title: 'Tabulation Sheet - '.$data['subject_line'],
            paper: 'a4',
            orientation: $data['landscape'] ? 'landscape' : 'portrait',
            securityBorder: false,
            headerLines: [
                ['text' => $data['institute_name'], 'size' => 13, 'bold' => true, 'align' => 'center'],
                ['text' => $data['semester_heading'], 'size' => 11, 'bold' => true, 'align' => 'center'],
                ['text' => $data['batch_line'].'  |  '.$data['subject_line'], 'size' => 10, 'bold' => true, 'align' => 'center'],
                ['text' => $data['date_line'].'  |  '.$data['teacher_line'], 'size' => 9, 'bold' => false, 'align' => 'center'],
            ],
            sections: [
                [
                    'title' => null,
                    'columns' => $columns,
                    'rows' => $tableRows,
                    'repeatHeader' => true,
                ],
            ],
            signatures: array_map(
                static fn (string $label): array => ['name' => $label, 'title' => 'Authorized Signatory'],
                $data['signatures'],
            ),
            footerText: 'DIPTI Academic Automation — Tabulation Export (Status: '.$offering->marks_workflow_status->label().')',
        );

        return $this->pdfRenderer->render($spec);
    }
}
