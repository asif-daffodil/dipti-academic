<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\Semester;
use App\Models\User;

class SemesterPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Semester $semester): bool
    {
        return true;
    }

    public function create(User $user): bool
    {
        return $user->hasRole(UserRole::SuperAdmin, UserRole::AcademicSection);
    }

    public function update(User $user, Semester $semester): bool
    {
        return $user->hasRole(UserRole::SuperAdmin, UserRole::AcademicSection, UserRole::CourseCoordinator);
    }

    public function delete(User $user, Semester $semester): bool
    {
        return $user->hasRole(UserRole::SuperAdmin, UserRole::AcademicSection);
    }
}
