<?php

namespace App\Domain\Results;

use App\Domain\Sheets\SheetDocument;
use App\Enums\OfferingAssessmentType;
use App\Models\Batch;
use App\Models\Enrollment;
use App\Models\InstituteSetting;
use App\Models\Offering;
use App\Models\Semester;
use Illuminate\Database\Eloquent\Collection;

/**
 * Builds the result of one semester, or of the whole course when no semester is given, from the
 * Final sheets the office has accepted.
 */
final class BatchResultSheetBuilder
{
    public function __construct(
        private readonly BatchResultCalculator $calculator,
    ) {}

    /**
     * @return array{
     *     title: string,
     *     subjects: list<array{offering_id: int, code: string, name: string, semester: string}>,
     *     rows: list<array{student_id: int, student_code: string, student_name: string, cells: list<array{total: float|null, grade: string}>, grand_total: float, average: float, grade: string, status: string, reasons: list<string>}>,
     *     pending: list<array{offering_id: int, subject: string, semester: string, teacher: string, status: string, label: string}>,
     *     summary: array{students: int, passed: int, failed: int, other: int}
     * }
     */
    public function build(Batch $batch, ?Semester $semester): array
    {
        $classes = $this->classes($batch, $semester);
        $accepted = $classes->filter(
            static fn (Offering $class): bool => $class->marks_workflow_status->isApprovedForResults(),
        )->values();

        $scheme = $accepted->first()?->resolveEffectiveScheme();
        $enrollments = Enrollment::query()
            ->with('student')
            ->whereHas('student')
            ->where('enrollments.batch_id', $batch->id)
            ->join('students', 'students.id', '=', 'enrollments.student_id')
            ->orderBy('students.student_code')
            ->select('enrollments.*')
            ->get()
            ->keyBy('id');

        $results = $scheme !== null ? $this->calculator->calculate($accepted, $enrollments, $scheme) : [];
        $rows = [];
        foreach ($results as $result) {
            $student = $enrollments->get($result['enrollment_id'])?->student;
            $rows[] = [
                'student_id' => $result['student_id'],
                'student_code' => $student->student_code ?? '',
                'student_name' => $student->name ?? '',
                'cells' => array_map(static fn (array $subject): array => [
                    'total' => $subject['status_code'] === 'NA' ? null : $subject['total'],
                    'grade' => $subject['grade'],
                ], $result['subject_results']),
                'grand_total' => $result['grand_total'],
                'average' => round($result['average'], 2),
                'grade' => $result['grade'],
                'status' => $result['status_code'],
                'reasons' => $result['reasons'],
            ];
        }

        $statuses = array_count_values(array_column($rows, 'status'));
        $passed = $statuses['PASS'] ?? 0;
        $failed = $statuses['FAIL'] ?? 0;

        return [
            'title' => $semester !== null ? "{$semester->name} Result" : 'Final Result (Full Course)',
            'subjects' => array_values($accepted->map(static fn (Offering $class): array => [
                'offering_id' => $class->id,
                'code' => $class->subject->code,
                'name' => $class->subject->name,
                'semester' => $class->semester->name,
            ])->all()),
            'rows' => $rows,
            'pending' => array_values($classes->reject(
                static fn (Offering $class): bool => $class->marks_workflow_status->isApprovedForResults(),
            )->map(static fn (Offering $class): array => [
                'offering_id' => $class->id,
                'subject' => $class->subject->name,
                'semester' => $class->semester->name,
                'teacher' => $class->teacher->name ?? 'No teacher yet',
                'status' => $class->marks_workflow_status->value,
                'label' => $class->marks_workflow_status->simpleLabel(),
            ])->all()),
            'summary' => [
                'students' => count($rows),
                'passed' => $passed,
                'failed' => $failed,
                'other' => count($rows) - $passed - $failed,
            ],
        ];
    }

    public function document(Batch $batch, ?Semester $semester): SheetDocument
    {
        $result = $this->build($batch, $semester);

        $columns = [['label' => 'SL', 'align' => 'center'], ['label' => 'STUDENT ID', 'align' => 'center'], ['label' => 'STUDENT NAME']];
        $groups = [['label' => '', 'span' => 3]];
        foreach ($result['subjects'] as $subject) {
            $groups[] = ['label' => $semester !== null ? $subject['name'] : "{$subject['name']} ({$subject['semester']})", 'span' => 2];
            $columns[] = ['label' => 'Total', 'align' => 'center'];
            $columns[] = ['label' => 'Grade', 'align' => 'center'];
        }
        $groups[] = ['label' => 'RESULT', 'span' => 4];
        foreach (['Grand Total', 'Average', 'Grade', 'Status'] as $label) {
            $columns[] = ['label' => $label, 'align' => 'center'];
        }

        $rows = [];
        foreach ($result['rows'] as $index => $row) {
            $cells = [];
            foreach ($row['cells'] as $cell) {
                $cells[] = $cell['total'];
                $cells[] = $cell['grade'];
            }
            $rows[] = [$index + 1, $row['student_code'], $row['student_name'], ...$cells, $row['grand_total'], $row['average'], $row['grade'], $row['status']];
        }

        $summary = $result['summary'];
        $notes = [
            "Students: {$summary['students']}     Passed: {$summary['passed']}     Failed: {$summary['failed']}     DO/BT/ENA: {$summary['other']}",
            'Grades: A+ 90-100, A 80-89, B+ 70-79, B 60-69, C+ 50-59, C 40-49, Fail below 40. DO = Drop Out, BT = Batch Transfer, ENA = Exam Not Attended.',
        ];
        if ($result['pending'] !== []) {
            $notes[] = 'PROVISIONAL: these sheets are not accepted yet: '.implode(', ', array_column($result['pending'], 'subject')).'.';
        }

        return new SheetDocument(
            name: "{$batch->label} {$result['title']}",
            titles: [InstituteSetting::current()->institute_name, $result['title'], "Batch: {$batch->batch_number}"],
            columns: $columns,
            rows: $rows,
            groups: $groups,
            notes: $notes,
            signatures: ['Course Coordinator', 'Deputy Academic Director', 'Executive Director'],
            landscape: true,
        );
    }

    /**
     * @return Collection<int, Offering>
     */
    public function classes(Batch $batch, ?Semester $semester): Collection
    {
        return Offering::query()
            ->main()
            ->with(['subject', 'semester', 'teacher', 'batch', 'assessmentScheme', 'programs'])
            ->where('offerings.batch_id', $batch->id)
            ->where('offerings.assessment_type', OfferingAssessmentType::Final->value)
            ->when($semester !== null, fn ($query) => $query->where('offerings.semester_id', $semester->id))
            ->join('semesters', 'semesters.id', '=', 'offerings.semester_id')
            ->orderBy('semesters.sequence_order')
            ->orderBy('offerings.id')
            ->select('offerings.*')
            ->get();
    }
}
