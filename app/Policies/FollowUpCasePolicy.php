<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\FollowUpCase;
use App\Models\User;

class FollowUpCasePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasRole(
            UserRole::SuperAdmin,
            UserRole::AcademicSection,
            UserRole::CourseCoordinator,
            UserRole::FollowUpTeam,
            UserRole::Accounts,
            UserRole::Teacher,
        );
    }

    public function view(User $user, FollowUpCase $case): bool
    {
        if ($user->role === UserRole::Teacher) {
            return $case->offering !== null && $case->offering->teacher_id === $user->id;
        }

        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $user->hasRole(
            UserRole::SuperAdmin,
            UserRole::AcademicSection,
            UserRole::CourseCoordinator,
            UserRole::FollowUpTeam,
        );
    }

    public function update(User $user, FollowUpCase $case): bool
    {
        return $user->hasRole(
            UserRole::SuperAdmin,
            UserRole::AcademicSection,
            UserRole::CourseCoordinator,
            UserRole::FollowUpTeam,
        );
    }

    public function addLog(User $user, FollowUpCase $case): bool
    {
        return $this->update($user, $case);
    }

    public function import(User $user): bool
    {
        return $this->create($user);
    }
}
