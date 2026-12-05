<?php

namespace App\Domain\Reports;

use App\Domain\Documents\Contracts\PdfRendererInterface;
use App\Domain\Documents\Data\PdfDocumentSpec;
use App\Models\InstituteSetting;
use App\Support\Spreadsheets\XlsxWriter;
use Illuminate\Support\Facades\Storage;

final class AttendanceReportExporter
{
    public function __construct(
        private readonly XlsxWriter $xlsxWriter,
        private readonly PdfRendererInterface $pdfRenderer,
    ) {}

    /**
     * Build multi-tab Excel workbook replicating DIPTI attendance grid plus analytical summary sheets.
     *
     * @param  array<string, mixed>  $report
     */
    public function toXlsx(array $report): string
    {
        $sheets = [];

        if (is_array($report['class_sheet'])) {
            $sheets[] = $this->buildClassAttendanceWorksheet($report['class_sheet']);
        }

        $sheets[] = $this->buildSimpleWorksheet(
            'Student Summary',
            ['Student ID', 'Name', 'Program', 'Batch', 'Subject', 'Status', 'Held', 'Present', 'Absent', 'Late', 'Excused', 'Attended Cr', 'Held Cr', 'Attendance %', 'Mark'],
            array_values(array_map(static fn (array $r): array => [
                $r['student_code'],
                $r['student_name'],
                $r['program_code'],
                $r['batch_label'],
                $r['subject_name'],
                $r['enrollment_status_label'],
                $r['held_sessions'],
                $r['present_sessions'],
                $r['absent_sessions'],
                $r['late_sessions'],
                $r['excused_sessions'],
                $r['attended_credit'],
                $r['held_credit'],
                $r['attendance_percent'],
                $r['calculated_mark'],
            ], $report['student_summary'])),
        );

        $sheets[] = $this->buildSimpleWorksheet(
            'Low Attendance',
            ['Student ID', 'Name', 'Batch', 'Subject', 'Attended Cr', 'Held Cr', 'Attendance %', 'Status'],
            array_values(array_map(static fn (array $r): array => [
                $r['student_code'],
                $r['student_name'],
                $r['batch_label'],
                $r['subject_name'],
                $r['attended_credit'],
                $r['held_credit'],
                $r['attendance_percent'],
                $r['enrollment_status_label'],
            ], $report['low_attendance'])),
        );

        $sheets[] = $this->buildSimpleWorksheet(
            'Consecutive Absences',
            ['Student ID', 'Name', 'Offering', 'Max Consecutive', 'Current Trailing', 'Last Absent Date', 'Absent Dates', 'Follow-Up Case'],
            array_values(array_map(static fn (array $r): array => [
                $r['student_code'],
                $r['student_name'],
                $r['offering_label'],
                $r['max_consecutive_absences'],
                $r['current_trailing_absences'],
                $r['last_absent_date'] ?? '—',
                implode(', ', $r['absent_dates']),
                $r['open_case_status'] ?? 'None',
            ], $report['consecutive_absences'])),
        );

        $sheets[] = $this->buildSimpleWorksheet(
            'Submission Compliance',
            ['Offering', 'Teacher', 'Shift', 'Month', 'Due Date', 'Status', 'Late', 'Days Late', 'Compliance'],
            array_values(array_map(static fn (array $r): array => [
                $r['offering_label'],
                $r['teacher_name'],
                $r['shift_label'],
                $r['year_month'],
                $r['due_date'],
                strtoupper((string) $r['status']),
                $r['is_late'] ? 'Yes' : 'No',
                $r['days_late'],
                $r['compliance_state'],
            ], $report['submission_compliance'])),
        );

        $sheets[] = $this->buildSimpleWorksheet(
            'Absent Report',
            ['Period', 'Batch', 'Subject', 'Student ID', 'Student Name', 'Absent Count', 'Absent Dates', 'Follow-Up Case'],
            array_values(array_map(static fn (array $r): array => [
                $r['period_label'],
                $r['batch_label'],
                $r['subject_name'],
                $r['student_code'],
                $r['student_name'],
                $r['absent_count'],
                implode(', ', $r['absent_dates']),
                $r['open_case_id'] ? "#{$r['open_case_id']} ({$r['open_case_status']})" : 'None',
            ], $report['absent_report'])),
        );

        return $this->xlsxWriter->toBinary($sheets);
    }

    /**
     * Render formatted PDF report including DIPTI class-sheet grid, threshold summaries, and compliance.
     *
     * @param  array<string, mixed>  $report
     */
    public function toPdf(array $report): string
    {
        $settings = InstituteSetting::current();
        $disk = Storage::disk((string) config('academic.transcripts.storage_disk', 'local'));
        $logoPath = $settings->logo_path !== null && $disk->exists($settings->logo_path)
            ? $disk->path($settings->logo_path)
            : null;

        /** @var list<array{title?: string|null, columns: list<array{label: string, width: float, align?: 'center'|'left'|'right'}>, rows: list<list<array{text: string, bold?: bool, fill?: string|null}>>, repeatHeader?: bool}> $sections */
        $sections = [];
        $metaRows = [];
        $summaryBoxes = [];

        if (is_array($report['class_sheet'])) {
            $cs = $report['class_sheet'];
            $h = $cs['header'];
            $counters = $h['counters'];

            $metaRows = [
                [
                    ['label' => "Teacher's Name", 'value' => (string) $h['teacher_name']],
                    ['label' => 'Shift', 'value' => (string) $h['shift']],
                ],
                [
                    ['label' => 'Subject', 'value' => "{$h['subject_name']} ({$h['subject_code']})"],
                    ['label' => 'Batch', 'value' => (string) $h['batch_label']],
                ],
                [
                    ['label' => 'Schedule', 'value' => (string) $h['schedule']],
                    ['label' => 'Held Credits', 'value' => (string) $h['held_credit_total']],
                ],
            ];

            $summaryBoxes[] = [
                'title' => 'Student Status Counters',
                'items' => [
                    ['label' => 'Total Stu.', 'value' => (string) $counters['total']],
                    ['label' => 'BT To', 'value' => (string) $counters['bt_to']],
                    ['label' => 'BT From', 'value' => (string) $counters['bt_from']],
                    ['label' => 'Dout', 'value' => (string) $counters['dout']],
                ],
            ];

            $gridCols = [
                ['label' => 'SL', 'width' => 4.5, 'align' => 'center'],
                ['label' => 'Student ID', 'width' => 15.0, 'align' => 'left'],
                ['label' => 'Name', 'width' => 18.0, 'align' => 'left'],
                ['label' => 'Status', 'width' => 8.0, 'align' => 'center'],
            ];
            $sessionsSlice = array_slice($cs['sessions'], 0, 14);
            foreach ($sessionsSlice as $s) {
                $shortDate = substr((string) $s['session_date'], 5);
                $gridCols[] = ['label' => "#{$s['session_number']}\n{$shortDate}", 'width' => 4.6, 'align' => 'center'];
            }
            $gridCols[] = ['label' => 'Att', 'width' => 5.5, 'align' => 'center'];
            $gridCols[] = ['label' => 'Held', 'width' => 5.5, 'align' => 'center'];
            $gridCols[] = ['label' => '%', 'width' => 6.0, 'align' => 'center'];
            $gridCols[] = ['label' => 'Mark', 'width' => 6.0, 'align' => 'center'];

            $gridRows = [];
            foreach ($cs['rows'] as $row) {
                $rCells = [
                    ['text' => (string) $row['sl']],
                    ['text' => (string) $row['student_code']],
                    ['text' => (string) $row['student_name']],
                    ['text' => (string) $row['class_status']],
                ];
                foreach ($sessionsSlice as $s) {
                    $c = $row['cells'][$s['id']] ?? null;
                    $valText = $c !== null && $c['credit'] !== null ? (string) $c['credit'] : '—';
                    $rCells[] = [
                        'text' => $valText,
                        'fill' => ($c['status'] ?? '') === 'absent' ? '#FEF2F2' : null,
                    ];
                }
                $rCells[] = ['text' => (string) $row['attended_credit'], 'bold' => true];
                $rCells[] = ['text' => (string) $row['held_credit']];
                $rCells[] = ['text' => $row['attendance_percent'].'%'];
                $rCells[] = ['text' => (string) $row['calculated_mark'], 'bold' => true];
                $gridRows[] = $rCells;
            }

            $sections[] = [
                'title' => 'Class-Wise Attendance Sheet',
                'columns' => $gridCols,
                'rows' => $gridRows,
                'repeatHeader' => true,
            ];
        }

        if ($report['low_attendance'] !== []) {
            $lowRows = array_values(array_map(static fn (array $r): array => [
                ['text' => (string) $r['student_code']],
                ['text' => (string) $r['student_name']],
                ['text' => (string) $r['subject_name']],
                ['text' => "{$r['attended_credit']} / {$r['held_credit']}"],
                ['text' => $r['attendance_percent'].'%', 'bold' => true, 'fill' => '#FEF2F2'],
            ], array_slice($report['low_attendance'], 0, 50)));

            $sections[] = [
                'title' => "Low Attendance (< {$report['filters']['low_attendance_percent']}%)",
                'columns' => [
                    ['label' => 'Student ID', 'width' => 18.0, 'align' => 'left'],
                    ['label' => 'Name', 'width' => 28.0, 'align' => 'left'],
                    ['label' => 'Subject', 'width' => 24.0, 'align' => 'left'],
                    ['label' => 'Credits', 'width' => 15.0, 'align' => 'center'],
                    ['label' => 'Attendance %', 'width' => 15.0, 'align' => 'center'],
                ],
                'rows' => $lowRows,
                'repeatHeader' => true,
            ];
        }

        if ($report['submission_compliance'] !== []) {
            $compRows = array_values(array_map(static fn (array $r): array => [
                ['text' => (string) $r['offering_label']],
                ['text' => (string) $r['teacher_name']],
                ['text' => (string) $r['year_month']],
                ['text' => (string) $r['due_date']],
                ['text' => (string) $r['compliance_state'], 'bold' => true, 'fill' => ($r['is_late'] || $r['is_overdue']) ? '#FEF2F2' : null],
            ], array_slice($report['submission_compliance'], 0, 40)));

            $sections[] = [
                'title' => 'Teacher Monthly Accounts Submission Compliance',
                'columns' => [
                    ['label' => 'Offering', 'width' => 30.0, 'align' => 'left'],
                    ['label' => 'Teacher', 'width' => 24.0, 'align' => 'left'],
                    ['label' => 'Month', 'width' => 12.0, 'align' => 'center'],
                    ['label' => 'Due Date', 'width' => 14.0, 'align' => 'center'],
                    ['label' => 'Compliance', 'width' => 20.0, 'align' => 'center'],
                ],
                'rows' => $compRows,
                'repeatHeader' => true,
            ];
        }

        $spec = new PdfDocumentSpec(
            title: 'Attendance & Compliance Report',
            paper: 'a4',
            orientation: 'landscape',
            securityBorder: false,
            watermark: null,
            logoPath: $logoPath,
            headerLines: [
                ['text' => $settings->institute_name, 'size' => 13, 'bold' => true, 'align' => 'center'],
                ['text' => 'Attendance, Threshold & Submission Compliance Report', 'size' => 10, 'bold' => true, 'align' => 'center'],
                ['text' => 'Generated on '.now()->format('d F Y, H:i'), 'size' => 8, 'bold' => false, 'align' => 'center'],
            ],
            metaRows: $metaRows,
            sections: $sections,
            summaryBoxes: $summaryBoxes,
            signatures: [
                ['name' => 'Teacher / Faculty', 'title' => 'Submitted By'],
                ['name' => 'Course Coordinator', 'title' => 'Verified By'],
                ['name' => 'Academic / Accounts Section', 'title' => 'Reviewed By'],
            ],
            footerText: 'DIPTI Attendance & Follow-Up Analytics Report',
        );

        return $this->pdfRenderer->render($spec);
    }

    /**
     * @param  array<string, mixed>  $classSheet
     * @return array{name: string, rows: list<list<array{value: int|float|string|bool|null, style?: int}|int|float|string|bool|null>>, merges: list<string>, landscape: bool}
     */
    private function buildClassAttendanceWorksheet(array $classSheet): array
    {
        $h = $classSheet['header'];
        $counters = $h['counters'];
        $sessions = $classSheet['sessions'];

        $rows = [];
        // Rows 1..6: Header metadata block & Student Status counters matching DIPTI grid
        $rows[] = [['value' => (string) $h['institute_name'], 'style' => 1]];
        $rows[] = [
            ['value' => "Teacher's Name", 'style' => 2],
            ['value' => (string) $h['teacher_name'], 'style' => 3],
            '',
            ['value' => "Shift: {$h['shift']}", 'style' => 3],
            '',
            ['value' => 'Student Status', 'style' => 2],
            ['value' => 'Count', 'style' => 2],
        ];
        $rows[] = [
            ['value' => 'Course', 'style' => 2],
            ['value' => (string) $h['courses'], 'style' => 3],
            '',
            ['value' => "Course Duration: {$h['course_duration']}", 'style' => 3],
            '',
            ['value' => 'Total Stu.', 'style' => 3],
            ['value' => (int) $counters['total'], 'style' => 4],
        ];
        $rows[] = [
            ['value' => 'Subject', 'style' => 2],
            ['value' => "{$h['subject_name']} ({$h['subject_code']})", 'style' => 3],
            '',
            ['value' => "Class Duration: {$h['class_duration']}", 'style' => 3],
            '',
            ['value' => 'BT To', 'style' => 3],
            ['value' => (int) $counters['bt_to'], 'style' => 4],
        ];
        $rows[] = [
            ['value' => 'Batch', 'style' => 2],
            ['value' => "{$h['batch_label']} ({$h['semester_name']})", 'style' => 3],
            '',
            ['value' => "Start Date: {$h['start_date']}", 'style' => 3],
            '',
            ['value' => 'BT From', 'style' => 3],
            ['value' => (int) $counters['bt_from'], 'style' => 4],
        ];
        $rows[] = [
            ['value' => 'Schedule', 'style' => 2],
            ['value' => (string) $h['schedule'], 'style' => 3],
            '',
            '',
            '',
            ['value' => 'Dout', 'style' => 3],
            ['value' => (int) $counters['dout'], 'style' => 4],
        ];

        // Row 7 (Date row) & Row 8 (Headers)
        $dateRow = ['', '', '', 'Session Date', ''];
        $headerRow = [
            ['value' => 'SL', 'style' => 2],
            ['value' => 'ID', 'style' => 2],
            ['value' => 'Student Name', 'style' => 2],
            ['value' => 'Class Status', 'style' => 2],
            ['value' => 'Accounts Status', 'style' => 2],
        ];
        foreach ($sessions as $s) {
            $dateRow[] = ['value' => (string) $s['session_date'], 'style' => 5];
            $headerRow[] = ['value' => (int) $s['session_number'], 'style' => 2];
        }
        array_push(
            $dateRow,
            ['value' => 'Totals', 'style' => 5],
            ['value' => 'Held', 'style' => 5],
            ['value' => '%', 'style' => 5],
            ['value' => 'Marks', 'style' => 5],
        );
        array_push(
            $headerRow,
            ['value' => 'Total Classes', 'style' => 2],
            ['value' => 'Held Credits', 'style' => 2],
            ['value' => 'Attendance %', 'style' => 2],
            ['value' => "Attendance Marks (/{$h['component_max']})", 'style' => 2],
        );
        $rows[] = $dateRow;
        $rows[] = $headerRow;

        foreach ($classSheet['rows'] as $row) {
            $r = [
                ['value' => (int) $row['sl'], 'style' => 4],
                ['value' => (string) $row['student_code'], 'style' => 3],
                ['value' => (string) $row['student_name'], 'style' => 3],
                ['value' => (string) $row['class_status'], 'style' => 4],
                ['value' => (string) $row['accounts_status'], 'style' => 4],
            ];
            foreach ($sessions as $s) {
                $cell = $row['cells'][$s['id']] ?? null;
                $credit = $cell !== null ? $cell['credit'] : null;
                $style = ($cell['status'] ?? '') === 'absent' ? 6 : 4;
                $r[] = ['value' => $credit ?? '', 'style' => $style];
            }
            $r[] = ['value' => (float) $row['attended_credit'], 'style' => 4];
            $r[] = ['value' => (float) $row['held_credit'], 'style' => 4];
            $r[] = ['value' => (float) $row['attendance_percent'], 'style' => 4];
            $r[] = ['value' => (float) $row['calculated_mark'], 'style' => 4];
            $rows[] = $r;
        }

        $lastColLetter = XlsxWriter::columnIndexToLetter(max(6, 8 + count($sessions)));

        return [
            'name' => 'Class Attendance',
            'rows' => $rows,
            'merges' => ["A1:{$lastColLetter}1"],
            'landscape' => true,
        ];
    }

    /**
     * @param  list<string>  $headers
     * @param  list<list<int|float|string>>  $dataRows
     * @return array{name: string, rows: list<list<array{value: int|float|string|bool|null, style?: int}>>, landscape: bool}
     */
    private function buildSimpleWorksheet(string $name, array $headers, array $dataRows): array
    {
        $rows = [
            array_map(static fn (string $h): array => ['value' => $h, 'style' => 2], $headers),
        ];

        foreach ($dataRows as $r) {
            $rows[] = array_map(
                static fn (int|float|string $v): array => ['value' => $v, 'style' => is_string($v) ? 3 : 4],
                $r,
            );
        }

        return [
            'name' => $name,
            'rows' => $rows,
            'landscape' => true,
        ];
    }
}
