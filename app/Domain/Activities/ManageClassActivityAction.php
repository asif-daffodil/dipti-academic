<?php

namespace App\Domain\Activities;

use App\Enums\ActivityType;
use App\Models\ClassActivity;
use App\Models\Offering;
use App\Models\User;
use App\Support\AuditContext;

final class ManageClassActivityAction
{
    public function __construct(
        private readonly ActivityLatenessEvaluator $latenessEvaluator,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(Offering $offering, User $actor, array $data): ClassActivity
    {
        $maxMarks = isset($data['max_marks']) && is_numeric($data['max_marks'])
            ? max(1.0, (float) $data['max_marks'])
            : (float) config('academic.activities.default_max_marks', 10.0);

        $type = ActivityType::from((string) $data['type']);
        $title = trim((string) $data['title']);
        $dueAt = $this->latenessEvaluator->parseDueAt($data['due_at'] ?? null);

        return AuditContext::run(
            "Created {$type->label()} activity [{$title}] for offering #{$offering->id}",
            fn (): ClassActivity => ClassActivity::query()->create([
                'offering_id' => $offering->id,
                'type' => $type,
                'title' => $title,
                'description' => isset($data['description']) && trim((string) $data['description']) !== ''
                    ? trim((string) $data['description'])
                    : null,
                'due_at' => $dueAt,
                'max_marks' => $maxMarks,
                'is_published' => (bool) ($data['is_published'] ?? true),
                'created_by' => $actor->id,
                'updated_by' => $actor->id,
            ]),
        );
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(ClassActivity $activity, User $actor, array $data): ClassActivity
    {
        $type = isset($data['type']) ? ActivityType::from((string) $data['type']) : $activity->type;
        $title = isset($data['title']) ? trim((string) $data['title']) : $activity->title;
        $dueAt = array_key_exists('due_at', $data)
            ? $this->latenessEvaluator->parseDueAt($data['due_at'])
            : $activity->due_at;
        $maxMarks = isset($data['max_marks']) && is_numeric($data['max_marks'])
            ? max(1.0, (float) $data['max_marks'])
            : $activity->max_marks;

        AuditContext::run(
            "Updated activity [{$activity->title}] (#{$activity->id})",
            function () use ($activity, $actor, $type, $title, $data, $dueAt, $maxMarks): void {
                $activity->update([
                    'type' => $type,
                    'title' => $title,
                    'description' => array_key_exists('description', $data)
                        ? (trim((string) ($data['description'] ?? '')) !== '' ? trim((string) $data['description']) : null)
                        : $activity->description,
                    'due_at' => $dueAt,
                    'max_marks' => $maxMarks,
                    'is_published' => (bool) ($data['is_published'] ?? $activity->is_published),
                    'updated_by' => $actor->id,
                ]);
            },
        );

        return $activity->refresh();
    }

    public function delete(ClassActivity $activity): void
    {
        AuditContext::run(
            "Archived activity [{$activity->title}] (#{$activity->id})",
            function () use ($activity): void {
                $activity->delete();
            },
        );
    }
}
