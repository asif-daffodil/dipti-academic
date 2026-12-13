<?php

namespace App\Domain\Offerings;

use App\Models\Batch;
use App\Models\Offering;
use App\Models\Program;
use App\Models\ProgramSubject;
use Illuminate\Database\Eloquent\Collection;

/**
 * Lines up the subjects of a course with the classes a batch already has for them.
 */
final class ClassPlanBuilder
{
    /**
     * Every subject of the course, then any class the students attend that is not on the course's
     * subject list. Those have no program_subject_id.
     *
     * @return list<array{program_subject_id: ?int, semester: string, subject: string, subject_code: string, class: array{id: int, teacher_id: ?int, shift_label: string, shared_with: string}|null}>
     */
    public function build(Batch $batch, Program $program): array
    {
        $classes = $this->classes($batch, $program);
        $listed = [];
        $rows = [];

        foreach ($this->subjects($program) as $item) {
            $matching = $classes->filter(
                static fn (Offering $class): bool => $class->subject_id === $item->subject_id && $class->semester_id === $item->semester_id,
            );
            $listed = [...$listed, ...$matching->modelKeys()];

            foreach ($matching->isEmpty() ? [null] : $matching as $class) {
                $rows[] = [$item->semester->sequence_order, [
                    'program_subject_id' => $item->id,
                    'semester' => $item->semester->name,
                    'subject' => $item->subject->name,
                    'subject_code' => $item->subject->code,
                    'class' => $class instanceof Offering ? $this->classDetails($class, $program) : null,
                ]];
            }
        }

        foreach ($classes->whereNotIn('id', $listed) as $class) {
            $rows[] = [$class->semester->sequence_order, [
                'program_subject_id' => null,
                'semester' => $class->semester->name,
                'subject' => $class->subject->name,
                'subject_code' => $class->subject->code,
                'class' => $this->classDetails($class, $program),
            ]];
        }

        usort($rows, static fn (array $a, array $b): int => $a[0] <=> $b[0]);

        return array_column($rows, 1);
    }

    /**
     * @return array{id: int, teacher_id: ?int, shift_label: string, shared_with: string}
     */
    private function classDetails(Offering $class, Program $program): array
    {
        return [
            'id' => $class->id,
            'teacher_id' => $class->teacher_id,
            'shift_label' => $class->shift->label(),
            'shared_with' => $class->programs->isEmpty()
                ? 'Whole batch'
                : $class->programs->where('id', '!=', $program->id)->pluck('code')->implode(', '),
        ];
    }

    /**
     * @return Collection<int, ProgramSubject>
     */
    public function subjects(Program $program): Collection
    {
        return $program->programSubjects()
            ->with(['subject', 'semester'])
            ->get()
            ->sortBy([
                static fn (ProgramSubject $a, ProgramSubject $b): int => $a->semester->sequence_order <=> $b->semester->sequence_order,
                static fn (ProgramSubject $a, ProgramSubject $b): int => $a->id <=> $b->id,
            ])
            ->values();
    }

    /**
     * Classes of the batch that the students of this course attend.
     *
     * @return Collection<int, Offering>
     */
    public function classes(Batch $batch, Program $program): Collection
    {
        return Offering::query()
            ->main()
            ->forProgram($program)
            ->with(['programs', 'subject', 'semester'])
            ->where('batch_id', $batch->id)
            ->orderBy('id')
            ->get();
    }
}
