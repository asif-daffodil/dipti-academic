<?php

namespace App\Domain\Results;

use App\Models\PublishedResultSnapshot;
use App\Models\ResultRun;
use App\Support\Spreadsheets\XlsxWriter;

final class ResultSheetXlsxExporter
{
    public function __construct(
        private readonly ResultSheetBuilder $builder,
        private readonly XlsxWriter $xlsxWriter,
    ) {}

    public function exportSnapshot(PublishedResultSnapshot $snapshot): string
    {
        return $this->exportData($this->builder->fromSnapshot($snapshot));
    }

    public function exportRun(ResultRun $run): string
    {
        return $this->exportData($this->builder->fromResultRun($run));
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function exportData(array $data): string
    {
        $subjects = $data['subjects'];
        $groupHeaderRow1 = [
            ['value' => 'ID', 'style' => 2],
            ['value' => 'Name', 'style' => 2],
        ];
        $groupHeaderRow2 = [
            ['value' => '', 'style' => 2],
            ['value' => '', 'style' => 2],
        ];
        $merges = ['A4:A5', 'B4:B5'];

        $colIdx = 2;
        foreach ($subjects as $subj) {
            $spanCols = count($subj['group_keys']) + 2; // groups + Total + Grade
            $startLetter = XlsxWriter::columnIndexToLetter($colIdx);
            $endLetter = XlsxWriter::columnIndexToLetter($colIdx + $spanCols - 1);

            $groupHeaderRow1[] = ['value' => $subj['subject_name'], 'style' => 2];
            for ($k = 1; $k < $spanCols; $k++) {
                $groupHeaderRow1[] = ['value' => '', 'style' => 2];
            }
            $merges[] = "{$startLetter}4:{$endLetter}4";

            foreach ($subj['group_keys'] as $gk) {
                $groupHeaderRow2[] = ['value' => $subj['group_labels'][$gk] ?? strtoupper($gk), 'style' => 5];
            }
            $groupHeaderRow2[] = ['value' => 'Total', 'style' => 5];
            $groupHeaderRow2[] = ['value' => 'Grade', 'style' => 5];

            $colIdx += $spanCols;
        }

        $overallHeaders = ['Grand Total', 'Average', 'Grade', 'Status'];
        foreach ($overallHeaders as $hdr) {
            $letter = XlsxWriter::columnIndexToLetter($colIdx);
            $groupHeaderRow1[] = ['value' => $hdr, 'style' => 2];
            $groupHeaderRow2[] = ['value' => '', 'style' => 2];
            $merges[] = "{$letter}4:{$letter}5";
            $colIdx++;
        }

        $lastColLetter = XlsxWriter::columnIndexToLetter($colIdx - 1);
        $mainRows = [
            [['value' => (string) $data['institute_name'], 'style' => 1]],
            [['value' => (string) $data['subtitle'], 'style' => 1]],
            [['value' => (string) $data['meta_line'], 'style' => 1]],
            $groupHeaderRow1,
            $groupHeaderRow2,
        ];
        $merges[] = "A1:{$lastColLetter}1";
        $merges[] = "A2:{$lastColLetter}2";
        $merges[] = "A3:{$lastColLetter}3";

        foreach ($data['students'] as $stu) {
            $row = [
                ['value' => (string) $stu['student_code'], 'style' => 4],
                ['value' => (string) $stu['student_name'], 'style' => 3],
            ];
            $isFail = $stu['status_code'] === 'FAIL' || $stu['status_code'] === 'ENA';

            foreach ($subjects as $sIdx => $subj) {
                $cellSubj = $stu['subjects'][$sIdx] ?? ['groups' => [], 'total' => '', 'grade' => ''];
                foreach ($subj['group_keys'] as $gk) {
                    $gVal = (string) ($cellSubj['groups'][$gk] ?? '');
                    $row[] = ['value' => is_numeric($gVal) ? (float) $gVal : $gVal, 'style' => 4];
                }
                $tot = (string) ($cellSubj['total'] ?? '');
                $row[] = ['value' => is_numeric($tot) ? (float) $tot : $tot, 'style' => 4];
                $gradeStr = (string) ($cellSubj['grade'] ?? '');
                $row[] = ['value' => $gradeStr, 'style' => $gradeStr === 'Fail' ? 6 : 4];
            }

            $row[] = ['value' => (float) $stu['grand_total'], 'style' => 5];
            $row[] = ['value' => (float) $stu['average'], 'style' => 5];
            $row[] = ['value' => (string) $stu['grade'], 'style' => $isFail ? 6 : 5];
            $row[] = ['value' => (string) $stu['status_code'], 'style' => $isFail ? 6 : 5];
            $mainRows[] = $row;
        }

        $mainRows[] = [];
        $mainRows[] = [['value' => 'Grade Scale Legend', 'style' => 2]];
        foreach ($data['grade_legend'] as $band) {
            $mainRows[] = [
                ['value' => (string) $band['label'], 'style' => 5],
                ['value' => (string) $band['range'], 'style' => 3],
            ];
        }

        $mainRows[] = [];
        $mainRows[] = array_values(array_map(static fn (mixed $s): array => ['value' => (string) $s, 'style' => 0], $data['signatures']));

        $statsRows = [
            [['value' => 'Semester Summary Statistics', 'style' => 1]],
            [['value' => 'Metric', 'style' => 2], ['value' => 'Value', 'style' => 2]],
        ];
        $stats = $data['summary_stats'];
        foreach ([
            'Total Students' => (int) ($stats['total_students'] ?? 0),
            'Drop Out (DO)' => (int) ($stats['do_count'] ?? 0),
            'Batch Transfer (BT)' => (int) ($stats['bt_count'] ?? 0),
            'Exam Not Attended (ENA)' => (int) ($stats['ena_count'] ?? 0),
            'Appeared' => (int) ($stats['appeared_count'] ?? 0),
            'Passed' => (int) ($stats['passed_count'] ?? 0),
            'Failed' => (int) ($stats['failed_count'] ?? 0),
            'Pass Rate (%)' => (float) ($stats['pass_rate'] ?? 0),
            'Fail Rate (%)' => (float) ($stats['fail_rate'] ?? 0),
        ] as $metric => $val) {
            $statsRows[] = [['value' => $metric, 'style' => 3], ['value' => $val, 'style' => 4]];
        }
        $statsRows[] = [];
        $statsRows[] = [['value' => 'Grade Distribution', 'style' => 2], ['value' => 'Count', 'style' => 2]];
        foreach (($stats['grade_distribution'] ?? []) as $grade => $cnt) {
            $statsRows[] = [['value' => (string) $grade, 'style' => 4], ['value' => (int) $cnt, 'style' => 4]];
        }

        $failRows = [
            [['value' => 'Fail List', 'style' => 1]],
            [
                ['value' => 'Student ID', 'style' => 2],
                ['value' => 'Student Name', 'style' => 2],
                ['value' => 'Grand Total', 'style' => 2],
                ['value' => 'Average', 'style' => 2],
                ['value' => 'Reasons', 'style' => 2],
            ],
        ];
        foreach ($data['fail_list'] as $f) {
            $failRows[] = [
                ['value' => (string) ($f['student_code'] ?? ''), 'style' => 4],
                ['value' => (string) ($f['student_name'] ?? ''), 'style' => 3],
                ['value' => (float) ($f['grand_total'] ?? 0), 'style' => 4],
                ['value' => (float) ($f['average'] ?? 0), 'style' => 4],
                ['value' => implode('; ', array_map('strval', $f['reasons'] ?? [])), 'style' => 3],
            ];
        }

        $enaRows = [
            [['value' => 'ENA List (Exam Not Attended)', 'style' => 1]],
            [
                ['value' => 'Student ID', 'style' => 2],
                ['value' => 'Student Name', 'style' => 2],
                ['value' => 'Reasons', 'style' => 2],
            ],
        ];
        foreach ($data['ena_list'] as $e) {
            $enaRows[] = [
                ['value' => (string) ($e['student_code'] ?? ''), 'style' => 4],
                ['value' => (string) ($e['student_name'] ?? ''), 'style' => 3],
                ['value' => implode('; ', array_map('strval', $e['reasons'] ?? [])), 'style' => 3],
            ];
        }

        return $this->xlsxWriter->toBinary([
            [
                'name' => 'Final Result',
                'rows' => $mainRows,
                'merges' => $merges,
                'column_widths' => [18.0, 26.0],
                'landscape' => true,
            ],
            [
                'name' => 'Statistics',
                'rows' => $statsRows,
                'column_widths' => [28.0, 16.0],
            ],
            [
                'name' => 'Fail List',
                'rows' => $failRows,
                'column_widths' => [18.0, 26.0, 14.0, 14.0, 40.0],
            ],
            [
                'name' => 'ENA List',
                'rows' => $enaRows,
                'column_widths' => [18.0, 26.0, 44.0],
            ],
        ]);
    }
}
