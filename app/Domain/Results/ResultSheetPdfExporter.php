<?php

namespace App\Domain\Results;

use App\Domain\Documents\Contracts\PdfRendererInterface;
use App\Domain\Documents\Data\PdfDocumentSpec;
use App\Models\PublishedResultSnapshot;
use App\Models\ResultRun;

final class ResultSheetPdfExporter
{
    public function __construct(
        private readonly ResultSheetBuilder $builder,
        private readonly PdfRendererInterface $pdfRenderer,
    ) {}

    public function exportSnapshot(PublishedResultSnapshot $snapshot): string
    {
        return $this->renderData($this->builder->fromSnapshot($snapshot));
    }

    public function exportRun(ResultRun $run): string
    {
        return $this->renderData($this->builder->fromResultRun($run));
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function renderData(array $data): string
    {
        $columns = [
            ['label' => 'ID', 'width' => 15.0, 'align' => 'center'],
            ['label' => 'Student Name', 'width' => 22.0, 'align' => 'left'],
        ];

        $subjects = $data['subjects'];
        foreach ($subjects as $subj) {
            $short = $subj['subject_code'] !== '' ? $subj['subject_code'] : $subj['subject_name'];
            foreach ($subj['group_keys'] as $gk) {
                $columns[] = ['label' => "{$short} ".strtoupper($gk), 'width' => 7.0, 'align' => 'center'];
            }
            $columns[] = ['label' => "{$short} Tot", 'width' => 7.5, 'align' => 'center'];
            $columns[] = ['label' => "{$short} Grd", 'width' => 6.5, 'align' => 'center'];
        }

        $columns[] = ['label' => 'Grand Tot', 'width' => 9.0, 'align' => 'center'];
        $columns[] = ['label' => 'Avg', 'width' => 7.5, 'align' => 'center'];
        $columns[] = ['label' => 'Grade', 'width' => 7.5, 'align' => 'center'];
        $columns[] = ['label' => 'Status', 'width' => 8.0, 'align' => 'center'];

        $rows = [];
        foreach ($data['students'] as $stu) {
            $isAlert = in_array($stu['status_code'], ['FAIL', 'ENA', 'DO', 'BT'], true);
            $fill = $isAlert ? '#FEF2F2' : null;
            $row = [
                ['text' => $stu['student_code'], 'fill' => $fill],
                ['text' => $stu['student_name'], 'fill' => $fill],
            ];
            foreach ($subjects as $idx => $subj) {
                $subjData = $stu['subjects'][$idx] ?? ['groups' => [], 'total' => '', 'grade' => ''];
                foreach ($subj['group_keys'] as $gk) {
                    $row[] = ['text' => $subjData['groups'][$gk] ?? '', 'fill' => $fill];
                }
                $row[] = ['text' => $subjData['total'], 'fill' => $fill];
                $row[] = ['text' => $subjData['grade'], 'bold' => true, 'fill' => $fill];
            }
            $row[] = ['text' => $stu['grand_total'], 'bold' => true, 'fill' => $fill];
            $row[] = ['text' => $stu['average'], 'bold' => true, 'fill' => $fill];
            $row[] = ['text' => $stu['grade'], 'bold' => true, 'fill' => $fill];
            $row[] = ['text' => $stu['status_code'], 'bold' => true, 'fill' => $fill];
            $rows[] = $row;
        }

        $stats = $data['summary_stats'];
        $statsItems = [
            ['label' => 'Total', 'value' => (string) ($stats['total_students'] ?? 0)],
            ['label' => 'Appeared', 'value' => (string) ($stats['appeared_count'] ?? 0)],
            ['label' => 'DO', 'value' => (string) ($stats['do_count'] ?? 0)],
            ['label' => 'BT', 'value' => (string) ($stats['bt_count'] ?? 0)],
            ['label' => 'ENA', 'value' => (string) ($stats['ena_count'] ?? 0)],
            ['label' => 'Passed', 'value' => (string) ($stats['passed_count'] ?? 0)],
            ['label' => 'Failed', 'value' => (string) ($stats['failed_count'] ?? 0)],
            ['label' => 'Pass Rate', 'value' => ($stats['pass_rate'] ?? 0).'%'],
            ['label' => 'Fail Rate', 'value' => ($stats['fail_rate'] ?? 0).'%'],
        ];

        /** @var list<array{label: string, value: string}> $legendItems */
        $legendItems = array_values(array_map(
            static fn (array $band): array => ['label' => (string) ($band['label'] ?? ''), 'value' => (string) ($band['range'] ?? '')],
            $data['grade_legend'],
        ));

        /** @var list<array{title: string, items: list<array{label: string, value: string}>}> $summaryBoxes */
        $summaryBoxes = [
            ['title' => 'Statistics Summary', 'items' => $statsItems],
            ['title' => 'Grade Scale & Status Legend', 'items' => $legendItems],
        ];

        /** @var list<array{name: string, title: string, image_path?: string|null}> $signatures */
        $signatures = array_values(array_map(
            static fn (string $label): array => ['name' => $label, 'title' => 'Authorized Signatory'],
            $data['signatures'],
        ));

        $spec = new PdfDocumentSpec(
            title: (string) $data['title'],
            paper: 'a4',
            orientation: 'landscape',
            securityBorder: false,
            headerLines: [
                ['text' => (string) $data['institute_name'], 'size' => 13, 'bold' => true, 'align' => 'center'],
                ['text' => (string) $data['subtitle'], 'size' => 11, 'bold' => true, 'align' => 'center'],
                ['text' => (string) $data['meta_line'], 'size' => 9, 'bold' => false, 'align' => 'center'],
            ],
            sections: [
                [
                    'title' => 'Semester Result Sheet',
                    'columns' => $columns,
                    'rows' => $rows,
                    'repeatHeader' => true,
                ],
            ],
            summaryBoxes: $summaryBoxes,
            signatures: $signatures,
            footerText: 'DIPTI Academic Automation — Semester Result Sheet',
        );

        return $this->pdfRenderer->render($spec);
    }
}
