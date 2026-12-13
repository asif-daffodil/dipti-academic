<?php

namespace App\Domain\Attendance;

use App\Domain\Offerings\OfferingRosterResolver;
use App\Domain\Sheets\SheetDocument;
use App\Enums\ClassSessionStatus;
use App\Models\ClassSession;
use App\Models\InstituteSetting;
use App\Models\Offering;

/**
 * The class attendance sheet as DIPTI keeps it on paper: one row per student, one column per class
 * day, then the total and the attendance mark.
 */
final class AttendanceRegisterBuilder
{
    public function __construct(
        private readonly OfferingRosterResolver $rosterResolver,
        private readonly AttendanceMarksCalculator $calculator,
    ) {}

    /**
     * @return array{
     *     sessions: list<array{id: int, number: int, date: string, short_date: string, credit: float, is_held: bool}>,
     *     rows: list<array{enrollment_id: int, student_code: string, student_name: string, class_status: string, credits: list<float|null>, total: float, mark: float|null}>,
     *     held_credit: float,
     *     mark_max: float|null
     * }
     */
    public function build(Offering $offering): array
    {
        $sessions = ClassSession::query()
            ->where('offering_id', $offering->id)
            ->where('status', '!=', ClassSessionStatus::Cancelled->value)
            ->with('attendanceRecords')
            ->orderBy('session_date')
            ->orderBy('session_number')
            ->get();

        $creditsBySession = $sessions->mapWithKeys(static fn (ClassSession $session): array => [
            $session->id => $session->attendanceRecords->pluck('credit', 'enrollment_id')->all(),
        ])->all();
        $marks = $this->calculator->calculateForOffering($offering);

        $rows = [];
        foreach ($this->rosterResolver->resolve($offering) as $enrollment) {
            $credits = [];
            foreach ($sessions as $session) {
                $credit = $creditsBySession[$session->id][$enrollment->id] ?? null;
                $credits[] = $credit !== null ? (float) $credit : null;
            }

            $rows[] = [
                'enrollment_id' => $enrollment->id,
                'student_code' => $enrollment->student->student_code,
                'student_name' => $enrollment->student->name,
                'class_status' => $enrollment->status->marksCode() ?? $enrollment->study_mode->label(),
                'credits' => $credits,
                'total' => round(array_sum(array_filter($credits)), 2),
                'mark' => $marks[$enrollment->id]['score'] ?? null,
            ];
        }

        return [
            'sessions' => array_values($sessions->map(static fn (ClassSession $session): array => [
                'id' => $session->id,
                'number' => $session->session_number,
                'date' => $session->session_date->toDateString(),
                'short_date' => $session->session_date->format('j/n'),
                'credit' => (float) $session->session_credit,
                'is_held' => $session->status->countsAsHeld(),
            ])->all()),
            'rows' => $rows,
            'held_credit' => round((float) $sessions
                ->filter(static fn (ClassSession $session): bool => $session->status->countsAsHeld())
                ->sum('session_credit'), 2),
            'mark_max' => $this->calculator->resolveAttendanceComponentMax($offering),
        ];
    }

    /**
     * Excel keeps full dates so the downloaded sheet can be imported again; paper uses short ones.
     */
    public function document(Offering $offering, bool $forPrint): SheetDocument
    {
        $offering->loadMissing(['batch', 'subject', 'semester', 'teacher', 'programs']);
        $register = $this->build($offering);

        $dates = [['label' => '', 'span' => 2], ['label' => 'DATE', 'span' => 2]];
        $columns = [
            ['label' => 'SL', 'align' => 'center'],
            ['label' => 'ID', 'align' => 'center'],
            ['label' => 'Student Name'],
            ['label' => 'Class Status', 'align' => 'center'],
        ];
        foreach ($register['sessions'] as $session) {
            $columns[] = ['label' => (string) $session['number'], 'align' => 'center'];
            $dates[] = ['label' => $forPrint ? $session['short_date'] : $session['date'], 'span' => 1];
        }
        $columns[] = ['label' => 'Total Classes', 'align' => 'center'];
        $columns[] = ['label' => 'Attendance Marks', 'align' => 'center'];
        $dates[] = ['label' => (string) $register['held_credit'], 'span' => 1];
        $dates[] = ['label' => (string) $register['mark_max'], 'span' => 1];

        $rows = [];
        foreach ($register['rows'] as $index => $row) {
            $rows[] = [$index + 1, $row['student_code'], $row['student_name'], $row['class_status'], ...$row['credits'], $row['total'], $row['mark']];
        }

        $programs = $offering->programs->pluck('code')->implode(', ');

        return new SheetDocument(
            name: "{$offering->batch->label} {$offering->subject->name} Attendance",
            titles: [
                InstituteSetting::current()->institute_name,
                'Attendance Sheet - '.$offering->semester->name,
            ],
            columns: $columns,
            rows: $rows,
            details: [
                "Teacher's Name: ".($offering->teacher->name ?? '').'     Subject: '.$offering->subject->name,
                "Batch: {$offering->batch->batch_number}     Course: {$programs}     Shift: {$offering->shift->label()}     {$offering->schedule}",
            ],
            groups: $dates,
            notes: ['Total Student = '.count($rows)],
            signatures: ['Teacher', 'Course Coordinator', 'Assistant Director (Academic)'],
            landscape: true,
        );
    }
}
