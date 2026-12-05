<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\ClassActivity;
use App\Models\Offering;
use App\Models\User;

class ClassActivityPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, ClassActivity $activity): bool
    {
        if ($user->role === UserRole::Teacher) {
            return $activity->offering->teacher_id === $user->id;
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

    public function update(User $user, ClassActivity $activity): bool
    {
        return $this->create($user, $activity->offering);
    }

    public function delete(User $user, ClassActivity $activity): bool
    {
        return $this->create($user, $activity->offering);
    }

    public function grade(User $user, ClassActivity $activity): bool
    {
        return $this->create($user, $activity->offering);
    }

    public function mapComponents(User $user, Offering $offering): bool
    {
        return $this->create($user, $offering);
    }
}
