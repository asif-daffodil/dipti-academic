<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\AttendanceMonthlySubmission;
use App\Models\Offering;
use App\Models\User;

class AttendanceMonthlySubmissionPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function submit(User $user, ?Offering $offering = null): bool
    {
        if ($user->role === UserRole::Teacher) {
            return $offering instanceof Offering && $offering->teacher_id === $user->id;
        }

        return $user->hasRole(
            UserRole::SuperAdmin,
            UserRole::AcademicSection,
            UserRole::CourseCoordinator,
        );
    }

    public function unlock(User $user, AttendanceMonthlySubmission $submission): bool
    {
        return $user->hasRole(UserRole::SuperAdmin, UserRole::AcademicSection);
    }
}
