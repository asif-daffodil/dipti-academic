<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\Offering;
use App\Models\User;

class OfferingPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Offering $offering): bool
    {
        if ($user->role === UserRole::Teacher) {
            return $offering->teacher_id === $user->id;
        }

        return $user->hasRole(
            UserRole::SuperAdmin,
            UserRole::AcademicSection,
            UserRole::CourseCoordinator,
            UserRole::FollowUpTeam,
            UserRole::Accounts,
        );
    }

    public function create(User $user): bool
    {
        return $user->hasRole(UserRole::SuperAdmin, UserRole::AcademicSection, UserRole::CourseCoordinator);
    }

    public function update(User $user, Offering $offering): bool
    {
        return $user->hasRole(UserRole::SuperAdmin, UserRole::AcademicSection, UserRole::CourseCoordinator);
    }

    public function delete(User $user, Offering $offering): bool
    {
        return $user->hasRole(UserRole::SuperAdmin, UserRole::AcademicSection);
    }

    public function enterMarks(User $user, Offering $offering): bool
    {
        if ($user->role === UserRole::Teacher) {
            return $offering->teacher_id === $user->id;
        }

        return $user->hasRole(UserRole::SuperAdmin, UserRole::AcademicSection, UserRole::CourseCoordinator);
    }

    public function submitMarks(User $user, Offering $offering): bool
    {
        if ($user->role === UserRole::Teacher) {
            return $offering->teacher_id === $user->id;
        }

        return $user->hasRole(UserRole::SuperAdmin, UserRole::AcademicSection, UserRole::CourseCoordinator);
    }

    public function verifyMarks(User $user, Offering $offering): bool
    {
        return $user->hasRole(UserRole::SuperAdmin, UserRole::CourseCoordinator);
    }

    public function approveMarks(User $user, Offering $offering): bool
    {
        return $user->hasRole(UserRole::SuperAdmin, UserRole::AcademicSection);
    }

    public function acceptMarks(User $user, Offering $offering): bool
    {
        return $user->hasRole(UserRole::SuperAdmin, UserRole::AcademicSection, UserRole::CourseCoordinator);
    }

    public function lockMarks(User $user, Offering $offering): bool
    {
        return $user->hasRole(UserRole::SuperAdmin, UserRole::AcademicSection);
    }

    public function returnMarks(User $user, Offering $offering): bool
    {
        return $user->hasRole(UserRole::SuperAdmin, UserRole::CourseCoordinator, UserRole::AcademicSection);
    }

    public function unlock(User $user, Offering $offering): bool
    {
        // Strictly Academic Section only per domain rule
        return $user->role === UserRole::AcademicSection;
    }

    public function exportTabulation(User $user, Offering $offering): bool
    {
        return $this->view($user, $offering);
    }
}
