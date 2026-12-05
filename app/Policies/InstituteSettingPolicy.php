<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\InstituteSetting;
use App\Models\User;

class InstituteSettingPolicy
{
    public function view(User $user, InstituteSetting $setting): bool
    {
        return $user->hasRole(UserRole::SuperAdmin, UserRole::AcademicSection, UserRole::CourseCoordinator);
    }

    public function update(User $user, InstituteSetting $setting): bool
    {
        return $user->hasRole(UserRole::SuperAdmin, UserRole::AcademicSection);
    }
}
