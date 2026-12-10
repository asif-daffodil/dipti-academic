<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class UserSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $password = Hash::make('password');

        $users = [
            [
                'name' => 'System Super Admin',
                'email' => 'superadmin@dipti.com.bd',
                'role' => UserRole::SuperAdmin,
                'phone' => '01700000001',
            ],
            [
                'name' => 'Academic Section Officer',
                'email' => 'academic@dipti.com.bd',
                'role' => UserRole::AcademicSection,
                'phone' => '01700000002',
            ],
            [
                'name' => 'Program Course Coordinator',
                'email' => 'coordinator@dipti.com.bd',
                'role' => UserRole::CourseCoordinator,
                'phone' => '01700000003',
            ],
            [
                'name' => 'Faculty Instructor One',
                'email' => 'teacher@dipti.com.bd',
                'role' => UserRole::Teacher,
                'phone' => '01700000004',
            ],
            [
                'name' => 'Faculty Instructor Two',
                'email' => 'teacher2@dipti.com.bd',
                'role' => UserRole::Teacher,
                'phone' => '01700000005',
            ],
            [
                'name' => 'Student Follow-up Coordinator',
                'email' => 'followup@dipti.com.bd',
                'role' => UserRole::FollowUpTeam,
                'phone' => '01700000006',
            ],
            [
                'name' => 'Accounts Viewer',
                'email' => 'accounts@dipti.com.bd',
                'role' => UserRole::Accounts,
                'phone' => '01700000007',
            ],
        ];

        foreach ($users as $userData) {
            User::query()->updateOrCreate(
                ['email' => $userData['email']],
                [
                    'name' => $userData['name'],
                    'role' => $userData['role'],
                    'phone' => $userData['phone'],
                    'is_active' => true,
                    'email_verified_at' => now(),
                    'password' => $password,
                ],
            );
        }
    }
}
