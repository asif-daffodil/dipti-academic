<?php

namespace App\Domain\Activities;

use App\Domain\Grading\RoundingHelper;
use App\Domain\Offerings\OfferingRosterResolver;
use App\Domain\Sheets\SheetDocument;
use App\Enums\ActivitySubmissionStatus;
use App\Enums\ClassWorkKind;
use App\Models\ActivitySubmission;
use App\Models\ClassActivity;
use App\Models\InstituteSetting;
use App\Models\Offering;
use Illuminate\Database\Eloquent\Collection;

/**
 * Class tests or assignments of one class: a column for each test, a row for each student, and the
 * mark that goes to the Final sheet.
 */
final class ClassWorkSheetBuilder
{
    public const string ABSENT = 'A';

    public function __construct(
        private readonly OfferingRosterResolver $rosterResolver,
        private readonly RoundingHelper $roundingHelper,
    ) {}

    /**
     * @return array{
     *     items: list<array{id: int, title: string, date: ?string, max: float}>,
     *     rows: list<array{enrollment_id: int, student_code: string, student_name: string, left_as: ?string, marks: list<float|string|null>, final: float|null}>,
     *     final_label: ?string,
     *     final_max: float|null
     * }
     */
    public function build(Offering $class, ClassWorkKind $kind): array
    {
        $items = $this->items($class, $kind);
        $marks = $this->marks($items);
        $finals = $this->finalScores($class, $kind) ?? [];
        $component = $class->resolveEffectiveScheme()->definition['components'][$kind->componentKey()] ?? null;

        $rows = [];
        foreach ($this->rosterResolver->resolve($class) as $enrollment) {
            $rows[] = [
                'enrollment_id' => $enrollment->id,
                'student_code' => $enrollment->student->student_code,
                'student_name' => $enrollment->student->name,
                'left_as' => $enrollment->status->marksCode(),
                'marks' => array_values($items->map(
                    static fn (ClassActivity $item): float|string|null => $marks[$item->id][$enrollment->id] ?? null,
                )->all()),
                'final' => $finals[$enrollment->id] ?? null,
            ];
        }

        return [
            'items' => array_values($items->map(static fn (ClassActivity $item): array => [
                'id' => $item->id,
                'title' => $item->title,
                'date' => $item->due_at?->toDateString(),
                'max' => $item->max_marks,
            ])->all()),
            'rows' => $rows,
            'final_label' => $component !== null ? (string) ($component['label'] ?? $kind->componentKey()) : null,
            'final_max' => $component !== null ? (float) ($component['max'] ?? 0) : null,
        ];
    }

    /**
     * @return Collection<int, ClassActivity>
     */
    public function items(Offering $class, ClassWorkKind $kind): Collection
    {
        return ClassActivity::query()
            ->where('offering_id', $class->id)
            ->whereIn('type', $kind->types())
            ->orderBy('due_at')
            ->orderBy('id')
            ->get();
    }

    /**
     * Each student's share of all marks given so far, scaled to the Final sheet column. Work nobody
     * has been marked for is left out; an absent or missing mark counts as zero. Null when nothing
     * is marked yet, so the column can be typed by hand on the Final sheet.
     *
     * @return array<int, float>|null
     */
    public function finalScores(Offering $class, ClassWorkKind $kind): ?array
    {
        $max = (float) ($class->resolveEffectiveScheme()->definition['components'][$kind->componentKey()]['max'] ?? 0);
        if ($max <= 0.0) {
            return null;
        }

        $items = $this->items($class, $kind);
        $marks = array_filter($this->marks($items), static fn (array $byStudent): bool => $byStudent !== []);
        if ($marks === []) {
            return null;
        }

        $possible = (float) $items->whereIn('id', array_keys($marks))->sum('max_marks');
        $earned = [];
        foreach ($marks as $byStudent) {
            foreach ($byStudent as $enrollmentId => $mark) {
                $earned[$enrollmentId] = ($earned[$enrollmentId] ?? 0.0) + (is_float($mark) ? $mark : 0.0);
            }
        }

        $settings = InstituteSetting::current()->resolvedActivitySettings();

        return array_map(fn (float $sum): float => min($max, $this->roundingHelper->round(
            $sum / $possible * $max,
            $settings['mapping_round_precision'],
            $settings['mapping_round_mode'],
        )), $earned);
    }

    public function document(Offering $class, ClassWorkKind $kind): SheetDocument
    {
        $sheet = $this->build($class, $kind);
        $columns = $this->studentColumns();
        foreach ($sheet['items'] as $item) {
            $columns[] = ['label' => $this->heading($item['title'], $item['max']), 'align' => 'center'];
        }
        if ($sheet['final_max'] !== null) {
            $columns[] = ['label' => "FINAL SHEET MARK, OUT OF {$sheet['final_max']}", 'align' => 'center'];
        }

        return $this->toDocument($class, $kind, $columns, array_map(static fn (array $row, int $index): array => [
            $index + 1,
            $row['student_code'],
            $row['student_name'],
            ...$row['marks'],
            ...($sheet['final_max'] !== null ? [$row['final']] : []),
        ], $sheet['rows'], array_keys($sheet['rows'])), ['A = Absent or not submitted']);
    }

    /**
     * The class roster with the columns that exist, or two example columns when there are none.
     */
    public function demo(Offering $class, ClassWorkKind $kind): SheetDocument
    {
        $sheet = $this->build($class, $kind);
        $headings = array_map(fn (array $item): string => $this->heading($item['title'], $item['max']), $sheet['items'])
            ?: ["{$kind->singular()} 1 (10)", "{$kind->singular()} 2 (10)"];

        return $this->toDocument(
            $class,
            $kind,
            [...$this->studentColumns(), ...array_map(static fn (string $label): array => ['label' => $label, 'align' => 'center'], $headings)],
            array_map(static fn (array $row, int $index): array => [
                $index + 1, $row['student_code'], $row['student_name'], ...array_fill(0, count($headings), ''),
            ], $sheet['rows'], array_keys($sheet['rows'])),
            [
                'Write A for absent. An empty cell keeps the mark already saved.',
                "For one more, add a column and write its name with the full marks, for example: {$kind->singular()} 3 (20)",
            ],
            ["Class No: {$class->id}"],
        );
    }

    private function heading(string $title, float $max): string
    {
        return "{$title} ({$max})";
    }

    /**
     * @return list<array{label: string, align?: 'left'|'center'}>
     */
    private function studentColumns(): array
    {
        return [
            ['label' => 'SL NO', 'align' => 'center'],
            ['label' => 'STUDENT ID', 'align' => 'center'],
            ['label' => 'STUDENT NAME'],
        ];
    }

    /**
     * @param  list<array{label: string, align?: 'left'|'center'}>  $columns
     * @param  list<list<string|int|float|null>>  $rows
     * @param  list<string>  $notes
     * @param  list<string>  $details
     */
    private function toDocument(Offering $class, ClassWorkKind $kind, array $columns, array $rows, array $notes, array $details = []): SheetDocument
    {
        $class->loadMissing(['batch', 'subject', 'semester', 'teacher']);

        return new SheetDocument(
            name: "{$class->batch->label} {$class->subject->name} {$kind->label()}",
            titles: [
                InstituteSetting::current()->institute_name,
                "{$class->subject->name}: {$kind->label()}",
                "Batch: {$class->batch->batch_number}, {$class->semester->name}",
            ],
            columns: $columns,
            rows: $rows,
            details: [...$details, 'Teacher: '.($class->teacher->name ?? '')],
            notes: $notes,
            landscape: count($columns) > 7,
        );
    }

    /**
     * @param  Collection<int, ClassActivity>  $items
     * @return array<int, array<int, float|string>>
     */
    private function marks(Collection $items): array
    {
        $marks = array_fill_keys($items->modelKeys(), []);
        $submissions = ActivitySubmission::query()->whereIn('class_activity_id', $items->modelKeys())->get();

        foreach ($submissions as $submission) {
            if ($submission->is_ans || $submission->status === ActivitySubmissionStatus::Missing) {
                $marks[$submission->class_activity_id][$submission->enrollment_id] = self::ABSENT;
            } elseif ($submission->marks_obtained !== null) {
                $marks[$submission->class_activity_id][$submission->enrollment_id] = $submission->marks_obtained;
            }
        }

        return $marks;
    }
}
