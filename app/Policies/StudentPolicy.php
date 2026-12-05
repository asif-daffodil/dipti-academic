<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\Student;
use App\Models\User;

class StudentPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Student $student): bool
    {
        if ($user->hasRole(
            UserRole::SuperAdmin,
            UserRole::AcademicSection,
            UserRole::CourseCoordinator,
            UserRole::FollowUpTeam,
            UserRole::Accounts,
        )) {
            return true;
        }

        if ($user->role === UserRole::Teacher) {
            return $student->enrollments()
                ->where(function ($query) use ($user): void {
                    $query->whereHas('offerings', fn ($oq) => $oq->where('offerings.teacher_id', $user->id))
                        ->orWhereHas('batch.offerings', fn ($bq) => $bq->where('offerings.teacher_id', $user->id));
                })
                ->exists();
        }

        return false;
    }

    public function create(User $user): bool
    {
        return $user->hasRole(UserRole::SuperAdmin, UserRole::AcademicSection);
    }

    public function import(User $user): bool
    {
        return $user->hasRole(UserRole::SuperAdmin, UserRole::AcademicSection);
    }

    public function update(User $user, Student $student): bool
    {
        return $user->hasRole(
            UserRole::SuperAdmin,
            UserRole::AcademicSection,
            UserRole::CourseCoordinator,
            UserRole::FollowUpTeam,
        );
    }

    public function delete(User $user, Student $student): bool
    {
        return $user->hasRole(UserRole::SuperAdmin, UserRole::AcademicSection);
    }
}
