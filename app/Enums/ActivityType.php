<?php

namespace App\Enums;

enum ActivityType: string
{
    case Homework = 'homework';
    case Assignment = 'assignment';
    case Project = 'project';
    case Presentation = 'presentation';
    case Quiz = 'quiz';
    case LabTask = 'lab_task';

    public function label(): string
    {
        return match ($this) {
            self::Homework => 'Homework',
            self::Assignment => 'Assignment',
            self::Project => 'Project',
            self::Presentation => 'Presentation',
            self::Quiz => 'Quiz',
            self::LabTask => 'Lab Task',
        };
    }

    /**
     * Resolve default 2026 assessment scheme component key mapped to this activity type.
     */
    public function mappedComponentKey(bool $includeHomeworkInAssignment = true): ?string
    {
        return match ($this) {
            self::Assignment => 'assignment',
            self::Homework => $includeHomeworkInAssignment ? 'assignment' : null,
            self::Presentation => 'presentation',
            self::Quiz => 'quiz',
            self::LabTask, self::Project => 'practical',
        };
    }
}
