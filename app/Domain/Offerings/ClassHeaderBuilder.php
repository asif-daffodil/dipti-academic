<?php

namespace App\Domain\Offerings;

use App\Models\Offering;
use App\Models\Program;

final class ClassHeaderBuilder
{
    /**
     * The class name, facts and sheet statuses shown on top of every page of one class.
     *
     * @return array{
     *     id: int,
     *     title: string,
     *     batch_id: int,
     *     batch_label: string,
     *     courses: list<array{id: int, code: string}>,
     *     semester_name: string,
     *     teacher_name: string,
     *     shift_label: string,
     *     schedule: ?string,
     *     mid: array{id: ?int, status: string, label: string}|null,
     *     final: array{id: int, status: string, label: string}
     * }
     */
    public function build(Offering $offering): array
    {
        $class = $offering->mainOffering ?? $offering;
        $class->loadMissing(['batch', 'subject', 'semester', 'teacher', 'assessmentScheme', 'midSheet', 'programs']);

        return [
            'id' => $class->id,
            'title' => $class->subject->name,
            'batch_id' => $class->batch_id,
            'batch_label' => $class->batch->label,
            'courses' => array_values($class->programs->map(static fn (Program $program): array => $program->only(['id', 'code']))->all()),
            'semester_name' => $class->semester->name,
            'teacher_name' => $class->teacher->name ?? 'No teacher yet',
            'shift_label' => $class->shift->label(),
            'schedule' => $class->schedule,
            'mid' => $class->hasMidExam() ? [
                'id' => $class->midSheet?->id,
                'status' => $class->midSheet?->marks_workflow_status->value ?? 'draft',
                'label' => $class->midSheet?->marks_workflow_status->simpleLabel() ?? 'Open',
            ] : null,
            'final' => [
                'id' => $class->id,
                'status' => $class->marks_workflow_status->value,
                'label' => $class->marks_workflow_status->simpleLabel(),
            ],
        ];
    }
}
