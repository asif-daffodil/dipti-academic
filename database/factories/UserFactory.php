<?php

namespace Database\Factories;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'role' => UserRole::Teacher,
            'phone' => '017'.fake()->numerify('########'),
            'is_active' => true,
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
        ];
    }

    /**
     * Indicate that the model's email address should be unverified.
     */
    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }

    public function withRole(UserRole $role): static
    {
        return $this->state(fn (array $attributes) => [
            'role' => $role,
        ]);
    }

    public function superAdmin(): static
    {
        return $this->withRole(UserRole::SuperAdmin);
    }

    public function academicSection(): static
    {
        return $this->withRole(UserRole::AcademicSection);
    }

    public function courseCoordinator(): static
    {
        return $this->withRole(UserRole::CourseCoordinator);
    }

    public function teacher(): static
    {
        return $this->withRole(UserRole::Teacher);
    }

    public function followUpTeam(): static
    {
        return $this->withRole(UserRole::FollowUpTeam);
    }

    public function accounts(): static
    {
        return $this->withRole(UserRole::Accounts);
    }
}
