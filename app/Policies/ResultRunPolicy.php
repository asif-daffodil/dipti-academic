<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\ResultRun;
use App\Models\User;

class ResultRunPolicy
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

    public function view(User $user, ResultRun $resultRun): bool
    {
        return $this->viewAny($user);
    }

    public function generate(User $user): bool
    {
        return $user->hasRole(UserRole::SuperAdmin, UserRole::AcademicSection, UserRole::CourseCoordinator);
    }

    public function publish(User $user, ResultRun $resultRun): bool
    {
        return $user->hasRole(UserRole::SuperAdmin, UserRole::AcademicSection);
    }
}
