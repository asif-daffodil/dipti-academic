<?php

namespace App\Domain\Offerings;

use App\Enums\OfferingShift;
use App\Models\Batch;
use App\Models\Offering;
use App\Models\Program;
use App\Models\ProgramSubject;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class SaveClassPlanAction
{
    public function __construct(
        private readonly ClassPlanBuilder $planBuilder,
        private readonly SaveClassAction $saveClass,
    ) {}

    /**
     * Put a teacher on each subject of a course for one batch. A subject that has no class yet gets
     * one as soon as a teacher is chosen.
     *
     * @param  list<array{program_subject_id: int, offering_id?: int|null, teacher_id?: int|null}>  $items
     * @return array{created: int, updated: int}
     */
    public function execute(Batch $batch, Program $program, array $items): array
    {
        $subjects = $this->planBuilder->subjects($program)->keyBy('id');
        $classes = $this->planBuilder->classes($batch, $program)->keyBy('id');

        return DB::transaction(function () use ($batch, $program, $items, $subjects, $classes): array {
            $created = 0;
            $updated = 0;

            foreach ($items as $item) {
                $subject = $subjects->get($item['program_subject_id']);
                $class = isset($item['offering_id']) ? $classes->get($item['offering_id']) : null;
                if (! $subject instanceof ProgramSubject || (isset($item['offering_id']) && ! $class instanceof Offering)) {
                    throw ValidationException::withMessages([
                        'items' => 'This course was changed by someone else. Refresh the page and try again.',
                    ]);
                }

                $teacherId = $item['teacher_id'] ?? null;
                if ($class instanceof Offering) {
                    if ($class->teacher_id !== $teacherId) {
                        $this->saveClass->execute(['teacher_id' => $teacherId], null, $class);
                        $updated++;
                    }

                    continue;
                }

                if ($teacherId === null) {
                    continue;
                }

                $hasClass = $classes->contains(
                    static fn (Offering $existing): bool => $existing->subject_id === $subject->subject_id && $existing->semester_id === $subject->semester_id,
                );
                if ($hasClass) {
                    throw ValidationException::withMessages([
                        'items' => "{$subject->subject->name} already has a class now. Refresh the page and try again.",
                    ]);
                }

                $this->saveClass->execute([
                    'batch_id' => $batch->id,
                    'semester_id' => $subject->semester_id,
                    'subject_id' => $subject->subject_id,
                    'teacher_id' => $teacherId,
                    'shift' => OfferingShift::Morning->value,
                ], [$program->id]);
                $created++;
            }

            return ['created' => $created, 'updated' => $updated];
        });
    }
}
