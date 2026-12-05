<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\ClassSession;
use App\Models\Offering;
use App\Models\User;

class ClassSessionPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, ClassSession $session): bool
    {
        if ($user->role === UserRole::Teacher) {
            return $session->offering->teacher_id === $user->id;
        }

        return $user->hasRole(
            UserRole::SuperAdmin,
            UserRole::AcademicSection,
            UserRole::CourseCoordinator,
            UserRole::FollowUpTeam,
            UserRole::Accounts,
        );
    }

    public function create(User $user, ?Offering $offering = null): bool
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

    public function update(User $user, ClassSession $session): bool
    {
        if ($user->role === UserRole::Teacher) {
            return $session->offering->teacher_id === $user->id;
        }

        return $user->hasRole(
            UserRole::SuperAdmin,
            UserRole::AcademicSection,
            UserRole::CourseCoordinator,
        );
    }
}
