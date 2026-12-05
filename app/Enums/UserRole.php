<?php

namespace App\Enums;

enum UserRole: string
{
    case SuperAdmin = 'super_admin';
    case AcademicSection = 'academic_section';
    case CourseCoordinator = 'course_coordinator';
    case Teacher = 'teacher';
    case FollowUpTeam = 'follow_up_team';
    case Accounts = 'accounts';

    public function label(): string
    {
        return match ($this) {
            self::SuperAdmin => 'Super Admin',
            self::AcademicSection => 'Academic Section',
            self::CourseCoordinator => 'Course Coordinator',
            self::Teacher => 'Teacher',
            self::FollowUpTeam => 'Follow-up Team',
            self::Accounts => 'Accounts',
        };
    }

    public function isReadOnly(): bool
    {
        return $this === self::Accounts;
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $role): string => $role->value, self::cases());
    }
}
