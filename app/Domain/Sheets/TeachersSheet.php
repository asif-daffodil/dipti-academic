<?php

namespace App\Domain\Sheets;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

final class TeachersSheet extends SheetModule
{
    public function title(): string
    {
        return 'Teachers';
    }

    public function columns(): array
    {
        return [
            ['key' => 'name', 'label' => 'Teacher Name', 'required' => true],
            ['key' => 'email', 'label' => 'Email', 'required' => true],
            ['key' => 'phone', 'label' => 'Phone'],
        ];
    }

    public function examples(): array
    {
        return [
            ['name' => 'Demo Teacher One', 'email' => 'demo.teacher1@example.com', 'phone' => '01700000001'],
            ['name' => 'Demo Teacher Two', 'email' => 'demo.teacher2@example.com', 'phone' => '01700000002'],
        ];
    }

    public function records(User $user, array $filters): array
    {
        return array_values(User::query()
            ->where('role', UserRole::Teacher->value)
            ->orderBy('name')
            ->get()
            ->map(static fn (User $teacher): array => $teacher->only(['name', 'email', 'phone']))
            ->all());
    }

    public function canView(User $user): bool
    {
        return $user->can('view-teachers');
    }

    public function canImport(User $user): bool
    {
        return $user->can('manage-teachers');
    }

    public function optionRules(): array
    {
        return ['password' => ['required', 'string', Password::defaults()]];
    }

    protected function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:32'],
        ];
    }

    /**
     * New teachers start with the password given on the import form; existing passwords never change here.
     */
    protected function save(array $row, array $options): bool
    {
        $teacher = User::query()->firstOrNew(['email' => strtolower((string) $row['email'])]);
        $isNew = ! $teacher->exists;

        if (! $isNew && $teacher->role !== UserRole::Teacher) {
            throw ValidationException::withMessages([
                'email' => "{$teacher->email} already belongs to a {$teacher->role->label()} account.",
            ]);
        }

        $teacher->fill($this->filled(['name' => $row['name'], 'phone' => $row['phone']]));
        if ($isNew) {
            $teacher->fill(['role' => UserRole::Teacher, 'is_active' => true, 'password' => $options['password']]);
            $teacher->forceFill(['email_verified_at' => now()]);
        }
        $teacher->save();

        return $isNew;
    }
}
