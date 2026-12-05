<?php

namespace App\Domain\Activities;

use App\Domain\Documents\Contracts\PdfRendererInterface;
use App\Domain\Documents\Data\PdfDocumentSpec;
use App\Models\InstituteSetting;
use App\Support\Spreadsheets\XlsxWriter;
use Illuminate\Support\Facades\Storage;

final class ClassActivityReportExporter
{
    public function __construct(
        private readonly XlsxWriter $xlsxWriter,
        private readonly PdfRendererInterface $pdfRenderer,
    ) {}

    /**
     * Export Class Activity & Participation report to multi-tab XLSX binary.
     *
     * @param  array<string, mixed>  $report
     */
    public function toXlsx(array $report): string
    {
        $summary = $report['summary'] ?? [];

        $sheets = [
            $this->buildWorksheet(
                'Activities Summary',
                ['Offering', 'Type', 'Activity Title', 'Due Date', 'Max Marks', 'Targets', 'Completed', 'Graded', 'Late', 'Missing/ANS', 'Completion %', 'Avg Marks', 'Avg %'],
                array_values(array_map(static fn (array $r): array => [
                    (string) $r['offering_label'],
                    (string) $r['type_label'],
                    (string) $r['title'],
                    (string) ($r['due_at'] ?? '—'),
                    (float) $r['max_marks'],
                    (int) $r['target_count'],
                    (int) $r['completed_count'],
                    (int) $r['graded_count'],
                    (int) $r['late_count'],
                    (int) $r['missing_count'],
                    (float) $r['completion_rate'],
                    (float) $r['average_marks'],
                    (float) $r['average_percent'],
                ], $report['activity_breakdown'] ?? [])),
                [
                    'DIPTI — Class Activity & Participation Report',
                    sprintf(
                        'Offerings: %d | Activities: %d | Completion: %s%% | Avg Score: %s%% | Participation: %s%% | At-Risk: %d',
                        (int) ($summary['offerings_count'] ?? 0),
                        (int) ($summary['activities_count'] ?? 0),
                        (string) ($summary['overall_completion_rate'] ?? 0),
                        (string) ($summary['average_marks_percent'] ?? 0),
                        (string) ($summary['average_participation_score'] ?? 0),
                        (int) ($summary['risk_flagged_count'] ?? 0),
                    ),
                ],
            ),
            $this->buildWorksheet(
                'Student Participation',
                ['Student ID', 'Name', 'Program', 'Batch', 'Offering', 'Total Act.', 'Completed', 'Late', 'Missing', 'ANS', 'Completion %', 'Marks Earned', 'Marks Max', 'Activity Avg %', 'Attendance %', 'Participation %', 'Risk Flag'],
                array_values(array_map(static fn (array $r): array => [
                    (string) $r['student_code'],
                    (string) $r['student_name'],
                    (string) $r['program_code'],
                    (string) $r['batch_label'],
                    (string) $r['offering_label'],
                    (int) $r['activities_total'],
                    (int) $r['completed_count'],
                    (int) $r['late_count'],
                    (int) $r['missing_count'],
                    (int) $r['ans_count'],
                    (float) $r['completion_rate'],
                    (float) $r['marks_earned'],
                    (float) $r['marks_possible'],
                    (float) $r['activity_average_percent'],
                    (float) $r['attendance_percent'],
                    (float) $r['participation_score'],
                    $r['is_at_risk'] ? 'AT RISK' : 'Normal',
                ], $report['student_rows'] ?? [])),
            ),
            $this->buildWorksheet(
                'Late & Missing List',
                ['Student ID', 'Name', 'Batch', 'Offering', 'Type', 'Activity Title', 'Due Date', 'Status', 'Submitted At'],
                array_values(array_map(static fn (array $r): array => [
                    (string) $r['student_code'],
                    (string) $r['student_name'],
                    (string) $r['batch_label'],
                    (string) $r['offering_label'],
                    (string) $r['activity_type_label'],
                    (string) $r['activity_title'],
                    (string) ($r['due_at'] ?? '—'),
                    (string) $r['status_label'],
                    (string) ($r['submitted_at'] ?? '—'),
                ], $report['late_missing_entries'] ?? [])),
            ),
        ];

        return $this->xlsxWriter->toBinary($sheets);
    }

    /**
     * Render printable Class Activity & Participation PDF binary.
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

        $summary = $report['summary'] ?? [];
        $thresholds = $report['thresholds'] ?? [];

        $summaryBoxes = [
            [
                'title' => 'Activity & Participation Overview',
                'items' => [
                    ['label' => 'Offerings', 'value' => (string) ($summary['offerings_count'] ?? 0)],
                    ['label' => 'Activities', 'value' => (string) ($summary['activities_count'] ?? 0)],
                    ['label' => 'Completion Rate', 'value' => ($summary['overall_completion_rate'] ?? 0).'%'],
                    ['label' => 'Avg Activity Score', 'value' => ($summary['average_marks_percent'] ?? 0).'%'],
                    ['label' => 'Participation Index', 'value' => ($summary['average_participation_score'] ?? 0).'%'],
                    ['label' => 'At-Risk Flagged', 'value' => (string) ($summary['risk_flagged_count'] ?? 0)],
                ],
            ],
        ];

        /** @var list<array{title?: string|null, columns: list<array{label: string, width: float, align?: 'center'|'left'|'right'}>, rows: list<list<array{text: string, bold?: bool, fill?: string|null}>>, repeatHeader?: bool}> $sections */
        $sections = [];

        $activityRows = array_values(array_map(static fn (array $a): array => [
            ['text' => (string) $a['offering_label']],
            ['text' => (string) $a['type_label']],
            ['text' => (string) $a['title']],
            ['text' => (string) ($a['due_at'] ?? '—')],
            ['text' => (string) $a['max_marks']],
            ['text' => "{$a['completed_count']}/{$a['target_count']} ({$a['completion_rate']}%)"],
            ['text' => "{$a['average_marks']} ({$a['average_percent']}%)"],
            ['text' => "L:{$a['late_count']} / M:{$a['missing_count']} / ANS:{$a['ans_count']}", 'fill' => ($a['late_count'] > 0 || $a['missing_count'] > 0) ? '#FEF2F2' : null],
        ], array_slice($report['activity_breakdown'] ?? [], 0, 40)));

        if ($activityRows !== []) {
            $sections[] = [
                'title' => 'Activity Breakdown & Completion Rate',
                'columns' => [
                    ['label' => 'Offering', 'width' => 22.0, 'align' => 'left'],
                    ['label' => 'Type', 'width' => 11.0, 'align' => 'center'],
                    ['label' => 'Activity Title', 'width' => 21.0, 'align' => 'left'],
                    ['label' => 'Due Date', 'width' => 13.0, 'align' => 'center'],
                    ['label' => 'Max', 'width' => 6.0, 'align' => 'center'],
                    ['label' => 'Completion', 'width' => 12.0, 'align' => 'center'],
                    ['label' => 'Avg Marks', 'width' => 12.0, 'align' => 'center'],
                    ['label' => 'Late / Missing', 'width' => 15.0, 'align' => 'center'],
                ],
                'rows' => $activityRows,
                'repeatHeader' => true,
            ];
        }

        $studentPdfRows = array_values(array_map(static fn (array $r): array => [
            ['text' => (string) $r['student_code']],
            ['text' => (string) $r['student_name']],
            ['text' => (string) $r['offering_label']],
            ['text' => "{$r['completed_count']}/{$r['activities_total']} ({$r['completion_rate']}%)"],
            ['text' => "{$r['marks_earned']}/{$r['marks_possible']} ({$r['activity_average_percent']}%)"],
            ['text' => $r['has_attendance'] ? "{$r['attendance_percent']}%" : '—'],
            ['text' => "{$r['participation_score']}%", 'bold' => true],
            ['text' => "L:{$r['late_count']} M:{$r['missing_count']} ANS:{$r['ans_count']}"],
            ['text' => $r['is_at_risk'] ? 'AT RISK' : 'Normal', 'bold' => $r['is_at_risk'], 'fill' => $r['is_at_risk'] ? '#FEF2F2' : null],
        ], array_slice($report['student_rows'] ?? [], 0, 60)));

        if ($studentPdfRows !== []) {
            $sections[] = [
                'title' => sprintf(
                    'Student Participation & Risk Flags (Attendance < %s%%, Missing >= %d [%s])',
                    (string) ($thresholds['low_attendance_percent'] ?? 75),
                    (int) ($thresholds['risk_min_missing_activities'] ?? 1),
                    strtoupper((string) ($thresholds['risk_logic_mode'] ?? 'and')),
                ),
                'columns' => [
                    ['label' => 'Student ID', 'width' => 14.0, 'align' => 'left'],
                    ['label' => 'Name', 'width' => 17.0, 'align' => 'left'],
                    ['label' => 'Offering', 'width' => 20.0, 'align' => 'left'],
                    ['label' => 'Activities', 'width' => 12.0, 'align' => 'center'],
                    ['label' => 'Avg Score', 'width' => 12.0, 'align' => 'center'],
                    ['label' => 'Att %', 'width' => 7.0, 'align' => 'center'],
                    ['label' => 'Partic. %', 'width' => 8.0, 'align' => 'center'],
                    ['label' => 'Late/Missing', 'width' => 12.0, 'align' => 'center'],
                    ['label' => 'Status', 'width' => 10.0, 'align' => 'center'],
                ],
                'rows' => $studentPdfRows,
                'repeatHeader' => true,
            ];
        }

        $lateMissingPdfRows = array_values(array_map(static fn (array $r): array => [
            ['text' => (string) $r['student_code']],
            ['text' => (string) $r['student_name']],
            ['text' => (string) $r['offering_label']],
            ['text' => (string) $r['activity_type_label']],
            ['text' => (string) $r['activity_title']],
            ['text' => (string) ($r['due_at'] ?? '—')],
            ['text' => (string) $r['status_label'], 'bold' => true, 'fill' => '#FEF2F2'],
        ], array_slice($report['late_missing_entries'] ?? [], 0, 50)));

        if ($lateMissingPdfRows !== []) {
            $sections[] = [
                'title' => 'Late, Missing & ANS Submissions',
                'columns' => [
                    ['label' => 'Student ID', 'width' => 14.0, 'align' => 'left'],
                    ['label' => 'Name', 'width' => 18.0, 'align' => 'left'],
                    ['label' => 'Offering', 'width' => 22.0, 'align' => 'left'],
                    ['label' => 'Type', 'width' => 12.0, 'align' => 'center'],
                    ['label' => 'Activity Title', 'width' => 22.0, 'align' => 'left'],
                    ['label' => 'Due Date', 'width' => 14.0, 'align' => 'center'],
                    ['label' => 'Status', 'width' => 12.0, 'align' => 'center'],
                ],
                'rows' => $lateMissingPdfRows,
                'repeatHeader' => true,
            ];
        }

        $spec = new PdfDocumentSpec(
            title: 'Class Activity & Participation Report',
            paper: 'a4',
            orientation: 'landscape',
            securityBorder: false,
            watermark: null,
            logoPath: $logoPath,
            headerLines: [
                ['text' => $settings->institute_name, 'size' => 13, 'bold' => true, 'align' => 'center'],
                ['text' => 'Class Activities, Completion & Combined Participation Report', 'size' => 10, 'bold' => true, 'align' => 'center'],
                ['text' => 'Generated on '.now()->format('d F Y, H:i'), 'size' => 8, 'bold' => false, 'align' => 'center'],
            ],
            sections: $sections,
            summaryBoxes: $summaryBoxes,
            signatures: [
                ['name' => 'Teacher / Faculty', 'title' => 'Prepared By'],
                ['name' => 'Course Coordinator', 'title' => 'Reviewed By'],
                ['name' => 'Academic Section', 'title' => 'Approved By'],
            ],
            footerText: 'DIPTI Class Activity & Student Performance Report',
        );

        return $this->pdfRenderer->render($spec);
    }

    /**
     * @param  list<string>  $headers
     * @param  list<list<int|float|string>>  $dataRows
     * @param  list<string>  $titleLines
     * @return array{name: string, rows: list<list<array{value: int|float|string|bool|null, style?: int}>>, merges?: list<string>, landscape: bool}
     */
    private function buildWorksheet(string $name, array $headers, array $dataRows, array $titleLines = []): array
    {
        $rows = [];
        $merges = [];
        $lastColLetter = XlsxWriter::columnIndexToLetter(max(1, count($headers) - 1));

        foreach ($titleLines as $idx => $line) {
            $rowNumber = $idx + 1;
            $rows[] = [['value' => $line, 'style' => $idx === 0 ? 1 : 3]];
            $merges[] = "A{$rowNumber}:{$lastColLetter}{$rowNumber}";
        }

        $rows[] = array_map(static fn (string $h): array => ['value' => $h, 'style' => 2], $headers);

        foreach ($dataRows as $r) {
            $rows[] = array_map(
                static fn (int|float|string $v): array => ['value' => $v, 'style' => is_string($v) ? 3 : 4],
                $r,
            );
        }

        $sheet = [
            'name' => $name,
            'rows' => $rows,
            'landscape' => true,
        ];

        if ($merges !== []) {
            $sheet['merges'] = $merges;
        }

        return $sheet;
    }
}
