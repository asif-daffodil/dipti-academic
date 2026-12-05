<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\Enrollment;
use App\Models\User;

class EnrollmentPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasRole(
            UserRole::SuperAdmin,
            UserRole::AcademicSection,
            UserRole::CourseCoordinator,
            UserRole::FollowUpTeam,
            UserRole::Accounts,
        );
    }

    public function view(User $user, Enrollment $enrollment): bool
    {
        if ($this->viewAny($user)) {
            return true;
        }

        if ($user->role === UserRole::Teacher) {
            return $enrollment->offerings()->where('offerings.teacher_id', $user->id)->exists()
                || $enrollment->batch()->whereHas('offerings', fn ($q) => $q->where('teacher_id', $user->id))->exists();
        }

        return false;
    }

    public function create(User $user): bool
    {
        return $user->hasRole(UserRole::SuperAdmin, UserRole::AcademicSection);
    }

    public function update(User $user, Enrollment $enrollment): bool
    {
        return $user->hasRole(
            UserRole::SuperAdmin,
            UserRole::AcademicSection,
            UserRole::CourseCoordinator,
            UserRole::FollowUpTeam,
        );
    }

    public function transfer(User $user, Enrollment $enrollment): bool
    {
        return $user->hasRole(UserRole::SuperAdmin, UserRole::AcademicSection, UserRole::CourseCoordinator);
    }

    public function delete(User $user, Enrollment $enrollment): bool
    {
        return $user->hasRole(UserRole::SuperAdmin, UserRole::AcademicSection);
    }
}
