<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\Transcript;
use App\Models\User;

class TranscriptPolicy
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

    public function view(User $user, Transcript $transcript): bool
    {
        return $this->viewAny($user);
    }

    public function issue(User $user): bool
    {
        return $user->hasRole(UserRole::SuperAdmin, UserRole::AcademicSection);
    }
}
