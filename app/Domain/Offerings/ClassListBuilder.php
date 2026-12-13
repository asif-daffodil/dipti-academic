<?php

namespace App\Domain\Offerings;

use App\Enums\ClassSessionStatus;
use App\Models\ClassSession;
use App\Models\Offering;
use Illuminate\Database\Eloquent\Builder;

final class ClassListBuilder
{
    public function __construct(
        private readonly ClassHeaderBuilder $headerBuilder,
    ) {}

    /**
     * Classes with what is done so far: attendance taken today, days held, Mid and Final status.
     *
     * @param  Builder<Offering>  $query
     * @return list<array<string, mixed>>
     */
    public function build(Builder $query): array
    {
        $classes = $query
            ->with(['batch', 'subject', 'semester', 'teacher', 'assessmentScheme', 'midSheet', 'programs'])
            ->withCount(['classSessions' => fn ($sessions) => $sessions->where('status', '!=', ClassSessionStatus::Cancelled->value)])
            ->get();

        $takenToday = ClassSession::query()
            ->whereIn('offering_id', $classes->modelKeys())
            ->whereDate('session_date', now(config('app.institute_timezone'))->toDateString())
            ->where('status', '!=', ClassSessionStatus::Cancelled->value)
            ->whereNotNull('marked_at')
            ->pluck('offering_id')
            ->flip();

        return array_values($classes->map(fn (Offering $class): array => [
            ...$this->headerBuilder->build($class),
            'days_held' => $class->class_sessions_count,
            'attendance_taken_today' => $takenToday->has($class->id),
            'form' => [
                ...$class->only(['batch_id', 'subject_id', 'semester_id', 'teacher_id', 'schedule']),
                'shift' => $class->shift->value,
                'status' => $class->status->value,
                'program_ids' => $class->programs->modelKeys(),
            ],
        ])->all());
    }
}
