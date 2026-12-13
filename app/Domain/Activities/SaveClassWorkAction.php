<?php

namespace App\Domain\Activities;

use App\Domain\Marks\SyncLinkedMarksToFinalAction;
use App\Enums\ClassWorkKind;
use App\Enums\MarksWorkflowStatus;
use App\Models\ActivitySubmission;
use App\Models\ClassActivity;
use App\Models\Offering;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class SaveClassWorkAction
{
    public function __construct(
        private readonly ClassWorkSheetBuilder $sheetBuilder,
        private readonly ManageClassActivityAction $manageActivity,
        private readonly SaveActivitySubmissionsAction $saveSubmissions,
        private readonly SyncLinkedMarksToFinalAction $syncLinkedMarks,
    ) {}

    /**
     * Save typed cells. Only cells that differ from what is stored are written, and an emptied cell
     * removes its mark. Nothing is saved when any cell is wrong.
     *
     * @param  array<int, array<int, int|float|string|null>>  $marks  Keyed by activity, then enrollment.
     * @return int Number of changed cells.
     */
    public function saveMarks(Offering $class, ClassWorkKind $kind, User $actor, array $marks): int
    {
        $this->ensureOpen($class);
        $sheet = $this->sheetBuilder->build($class, $kind);
        $items = $this->sheetBuilder->items($class, $kind)->keyBy('id');
        $errors = [];
        $changes = [];
        $emptied = [];

        foreach ($sheet['items'] as $column => $item) {
            foreach ($sheet['rows'] as $row) {
                if (! array_key_exists($row['enrollment_id'], $marks[$item['id']] ?? [])) {
                    continue;
                }

                $value = $this->normalize($marks[$item['id']][$row['enrollment_id']]);
                if ($value === $row['marks'][$column]) {
                    continue;
                }
                if (is_string($value) && $value !== ClassWorkSheetBuilder::ABSENT || is_float($value) && ($value < 0 || $value > $item['max'])) {
                    $errors[] = "{$row['student_name']}, {$item['title']}: write a mark from 0 to {$item['max']}, or A for absent.";
                } elseif ($value === null) {
                    $emptied[$item['id']][] = $row['enrollment_id'];
                } else {
                    $changes[$item['id']][] = [
                        'enrollment_id' => $row['enrollment_id'],
                        'marks_obtained' => is_float($value) ? $value : null,
                        'is_ans' => is_string($value),
                        // Marks are typed after the test, which does not make the student's work late
                        'submitted_at' => $item['date'],
                    ];
                }
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages(['marks' => implode("\n", array_slice($errors, 0, 12))]);
        }

        DB::transaction(function () use ($class, $actor, $items, $changes, $emptied): void {
            foreach ($changes as $itemId => $entries) {
                $this->saveSubmissions->executeForActivity($items->get($itemId), $actor, $entries);
            }
            foreach ($emptied as $itemId => $enrollmentIds) {
                ActivitySubmission::query()
                    ->where('class_activity_id', $itemId)
                    ->whereIn('enrollment_id', $enrollmentIds)
                    ->get()
                    ->each(static fn (ActivitySubmission $submission): ?bool => $submission->delete());
            }
            $this->syncLinkedMarks->execute($class, $actor);
        });

        return array_sum(array_map(count(...), $changes)) + array_sum(array_map(count(...), $emptied));
    }

    /**
     * @param  array{title: string, date?: ?string, max: int|float|string}  $data
     */
    public function createItem(Offering $class, ClassWorkKind $kind, User $actor, array $data): ClassActivity
    {
        $this->ensureOpen($class);

        return $this->manageActivity->create($class, $actor, [
            'type' => $kind->types()[0]->value,
            'title' => $data['title'],
            'due_at' => $data['date'] ?? null,
            'max_marks' => $data['max'],
        ]);
    }

    /**
     * @param  array{title: string, date?: ?string, max: int|float|string}  $data
     */
    public function updateItem(ClassActivity $item, User $actor, array $data): void
    {
        $this->ensureOpen($item->offering);
        $highest = (float) $item->submissions()->max('marks_obtained');
        if ((float) $data['max'] < $highest) {
            throw ValidationException::withMessages(['max' => "A student already has {$highest}, so the full marks cannot be less."]);
        }

        DB::transaction(function () use ($item, $actor, $data): void {
            $this->manageActivity->update($item, $actor, [
                'title' => $data['title'],
                'due_at' => $data['date'] ?? null,
                'max_marks' => $data['max'],
            ]);
            $this->syncLinkedMarks->execute($item->offering, $actor);
        });
    }

    public function deleteItem(ClassActivity $item, ClassWorkKind $kind, User $actor): void
    {
        $this->ensureOpen($item->offering);

        DB::transaction(function () use ($item, $kind, $actor): void {
            $class = $item->offering;
            $wasLinked = $this->sheetBuilder->finalScores($class, $kind) !== null;
            $this->manageActivity->delete($item);

            // Marks that came only from the deleted work must not stay behind on the Final sheet
            $isLinked = $this->sheetBuilder->finalScores($class, $kind) !== null;
            $this->syncLinkedMarks->execute($class, $actor, $wasLinked && ! $isLinked ? [$kind->componentKey()] : []);
        });
    }

    private function ensureOpen(Offering $class): void
    {
        if ($class->marks_workflow_status !== MarksWorkflowStatus::Draft) {
            throw ValidationException::withMessages([
                'marks' => 'The Final sheet is already submitted. It must be sent back before class work can change.',
            ]);
        }
    }

    private function normalize(int|float|string|null $value): float|string|null
    {
        $text = strtoupper(trim((string) $value));

        return match (true) {
            $text === '' => null,
            is_numeric($text) => (float) $text,
            $text === 'ANS' => ClassWorkSheetBuilder::ABSENT,
            default => $text,
        };
    }
}
