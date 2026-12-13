<?php

namespace App\Domain\Sheets;

use App\Models\Subject;
use App\Models\User;
use Illuminate\Validation\Rule;

final class SubjectsSheet extends SheetModule
{
    public function title(): string
    {
        return 'Subjects';
    }

    public function columns(): array
    {
        return [
            ['key' => 'code', 'label' => 'Subject Code', 'required' => true],
            ['key' => 'name', 'label' => 'Subject Name', 'required' => true],
            ['key' => 'is_project', 'label' => 'Project (Yes/No)', 'align' => 'center'],
        ];
    }

    public function examples(): array
    {
        return [
            ['code' => 'PHP101', 'name' => 'PHP & MySQL', 'is_project' => 'No'],
            ['code' => 'PROJ201', 'name' => 'Final Project', 'is_project' => 'Yes'],
        ];
    }

    public function records(User $user, array $filters): array
    {
        return array_values(Subject::query()->orderBy('code')->get()->map(static fn (Subject $subject): array => [
            'code' => $subject->code,
            'name' => $subject->name,
            'is_project' => $subject->is_project ? 'Yes' : 'No',
        ])->all());
    }

    public function canView(User $user): bool
    {
        return $user->can('viewAny', Subject::class);
    }

    public function canImport(User $user): bool
    {
        return $user->can('create', Subject::class);
    }

    protected function rules(): array
    {
        return [
            'code' => ['required', 'string', 'max:32'],
            'name' => ['required', 'string', 'max:150'],
            'is_project' => ['nullable', Rule::in(['Yes', 'No', 'yes', 'no', 'YES', 'NO'])],
        ];
    }

    protected function save(array $row, array $options): bool
    {
        $subject = $this->findOrNew(Subject::class, ['code' => $row['code']]);
        $subject->fill($this->filled([
            'name' => $row['name'],
            'is_project' => $row['is_project'] !== null ? strtolower($row['is_project']) === 'yes' : null,
        ]))->save();

        return $subject->wasRecentlyCreated;
    }
}
