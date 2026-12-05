<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\PublishedResultSnapshot;
use App\Models\User;

class PublishedResultSnapshotPolicy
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

    public function view(User $user, PublishedResultSnapshot $snapshot): bool
    {
        return $this->viewAny($user);
    }
}
