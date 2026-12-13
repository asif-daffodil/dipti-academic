<?php

namespace App\Enums;

/**
 * The two kinds of class work that are marked during the semester and feed the Final sheet.
 */
enum ClassWorkKind: string
{
    case ClassTests = 'class-tests';
    case Assignments = 'assignments';

    public function label(): string
    {
        return match ($this) {
            self::ClassTests => 'Class tests',
            self::Assignments => 'Assignments',
        };
    }

    public function singular(): string
    {
        return match ($this) {
            self::ClassTests => 'Class test',
            self::Assignments => 'Assignment',
        };
    }

    /**
     * The column of the Final sheet that these marks fill.
     */
    public function componentKey(): string
    {
        return match ($this) {
            self::ClassTests => 'quiz',
            self::Assignments => 'assignment',
        };
    }

    /**
     * Stored activity types shown under this kind; new work is saved as the first one.
     *
     * @return non-empty-list<ActivityType>
     */
    public function types(): array
    {
        return match ($this) {
            self::ClassTests => [ActivityType::Quiz],
            self::Assignments => [ActivityType::Assignment, ActivityType::Homework],
        };
    }
}
