<?php

namespace App\Domain\Offerings;

use App\Models\Batch;
use App\Models\Offering;
use App\Models\Program;
use Illuminate\Database\Eloquent\Collection;

/**
 * The courses of a batch: those added to it by the office, and any course its students or classes
 * brought in, for example through an Excel import.
 */
final class BatchCourseList
{
    public function __construct(
        private readonly ClassPlanBuilder $planBuilder,
    ) {}

    /**
     * @return Collection<int, Program>
     */
    public function programs(Batch $batch): Collection
    {
        return Program::query()
            ->where(fn ($query) => $query
                ->whereHas('batches', fn ($batches) => $batches->whereKey($batch->id))
                ->orWhereHas('enrollments', fn ($enrollments) => $enrollments->where('batch_id', $batch->id)->whereHas('student'))
                ->orWhereHas('offerings', fn ($classes) => $classes->where('batch_id', $batch->id)))
            ->withCount(['enrollments as students_count' => fn ($enrollments) => $enrollments->where('batch_id', $batch->id)->whereHas('student')])
            ->orderBy('code')
            ->get();
    }

    /**
     * @return list<array{id: int, code: string, name: string, students: int, subjects: int, with_teacher: int, can_remove: bool}>
     */
    public function summary(Batch $batch): array
    {
        return array_values($this->programs($batch)->map(function (Program $program) use ($batch): array {
            $plan = $this->planBuilder->build($batch, $program);
            $students = (int) $program->getAttribute('students_count');

            return [
                'id' => $program->id,
                'code' => $program->code,
                'name' => $program->name,
                'students' => $students,
                'subjects' => count($plan),
                'with_teacher' => count(array_filter($plan, static fn (array $row): bool => ($row['class']['teacher_id'] ?? null) !== null)),
                'can_remove' => $students === 0 && ! $this->hasOwnClasses($batch, $program),
            ];
        })->all());
    }

    public function hasOwnClasses(Batch $batch, Program $program): bool
    {
        return Offering::query()
            ->where('batch_id', $batch->id)
            ->whereHas('programs', fn ($programs) => $programs->whereKey($program->id))
            ->exists();
    }
}
