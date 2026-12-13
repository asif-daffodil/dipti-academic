<?php

namespace App\Domain\Tabulation;

use App\Domain\Marks\SyncLinkedMarksToFinalAction;
use App\Domain\Sheets\SheetDocument;
use App\Models\Offering;
use Illuminate\Support\Str;

/**
 * Turns the tabulation data of one Mid or Final sheet into DIPTI's paper layout, either filled in
 * for printing or as the demo sheet teachers type marks into.
 */
final class MarksSheetDocumentBuilder
{
    public function __construct(
        private readonly TabulationBuilder $tabulationBuilder,
        private readonly SyncLinkedMarksToFinalAction $linkedMarks,
    ) {}

    public function forPrint(Offering $sheet): SheetDocument
    {
        return $this->build($sheet, false);
    }

    /**
     * The class roster with empty mark cells. "Class No" lets the import check that a file belongs
     * to the sheet it is uploaded to.
     */
    public function demo(Offering $sheet): SheetDocument
    {
        return $this->build($sheet, true);
    }

    private function build(Offering $sheet, bool $isDemo): SheetDocument
    {
        $data = $this->tabulationBuilder->build($sheet);
        $components = $data['components'];
        $hasTotal = $data['include_total_column'] && ! $isDemo;
        $isMid = count($components) === 1 && $components[0]['key'] === 'mid';

        $automatic = ['attendance', ...array_keys($this->linkedMarks->linkedScoresFor($sheet))];

        $columns = [
            ['label' => 'SL NO', 'align' => 'center'],
            ['label' => 'STUDENT ID', 'align' => 'center'],
            ['label' => 'STUDENT NAME'],
        ];
        $marksOn = ['', '', 'MARKS ON'];
        $passOn = ['', '', 'PASS ON (40%)'];
        $passRatio = $data['pass_on'] !== null && $data['total_max'] > 0 ? 0.4 : null;

        foreach ($components as $component) {
            $columns[] = ['label' => strtoupper($component['label']).($isMid ? ' MARKS' : ''), 'align' => 'center'];
            $marksOn[] = $component['max'];
            $passOn[] = $passRatio !== null ? round($component['max'] * $passRatio, 1) : '';
        }
        if ($hasTotal) {
            $columns[] = ['label' => 'TOTAL', 'align' => 'center'];
            $marksOn[] = $data['total_max'];
            $passOn[] = $data['pass_on'];
        }

        $rows = [];
        foreach ($data['rows'] as $row) {
            $cells = [$row['sl'], $row['student_code'], $row['student_name']];
            foreach ($components as $component) {
                $value = $row['cells'][$component['key']] ?? '';
                $keep = ! $isDemo || (! $isMid && in_array($component['key'], $automatic, true));
                $cells[] = $keep ? (is_numeric($value) ? (float) $value : $value) : '';
            }
            if ($hasTotal) {
                $cells[] = $row['total_display'];
            }
            $rows[] = $cells;
        }

        $sheet->loadMissing(['batch', 'subject']);

        return new SheetDocument(
            name: $isDemo
                ? "{$sheet->id} {$sheet->subject->code} ".($isMid ? 'Mid' : 'Final')
                : "{$sheet->batch->label} {$sheet->subject->name} ".($isMid ? 'Mid' : 'Final'),
            titles: array_values(array_filter([
                $data['institute_name'],
                $data['semester_heading'],
                $data['batch_line'],
                $data['subject_line'],
                $isDemo ? null : $data['date_line'],
            ])),
            columns: $columns,
            rows: $rows,
            details: $isDemo ? ["Class No: {$sheet->id}", $data['teacher_line']] : [$data['teacher_line']],
            summaryRows: $passRatio !== null ? [$marksOn, $passOn] : [$marksOn],
            notes: $isDemo
                ? ['Write A for absent. Do not change the Student ID or Class No.'.($isMid ? '' : ' Marks already in the sheet come from attendance, Mid, class tests and assignments.')]
                : ['A = Absent'],
            signatures: $isDemo ? [] : $data['signatures'],
            landscape: $data['landscape'],
        );
    }

    public function filename(Offering $sheet, string $prefix): string
    {
        $sheet->loadMissing(['batch', 'subject']);

        return Str::slug("{$prefix} batch {$sheet->batch->batch_number} {$sheet->subject->name} {$sheet->assessment_type->label()}");
    }
}
