<?php

namespace App\Domain\Sheets;

use App\Models\Semester;
use App\Models\User;

final class SemestersSheet extends SheetModule
{
    public function title(): string
    {
        return 'Semesters';
    }

    public function columns(): array
    {
        return [
            ['key' => 'sequence_order', 'label' => 'Order', 'required' => true, 'align' => 'center'],
            ['key' => 'code', 'label' => 'Semester Code', 'required' => true],
            ['key' => 'name', 'label' => 'Semester Name', 'required' => true],
        ];
    }

    public function examples(): array
    {
        return [
            ['sequence_order' => 1, 'code' => 'SEM-1', 'name' => '1st Semester'],
            ['sequence_order' => 2, 'code' => 'SEM-2', 'name' => '2nd Semester'],
        ];
    }

    public function records(User $user, array $filters): array
    {
        return array_values(Semester::query()->orderBy('sequence_order')->get()->map(static fn (Semester $semester): array => [
            'sequence_order' => $semester->sequence_order,
            'code' => $semester->code,
            'name' => $semester->name,
        ])->all());
    }

    public function canView(User $user): bool
    {
        return $user->can('viewAny', Semester::class);
    }

    public function canImport(User $user): bool
    {
        return $user->can('create', Semester::class);
    }

    protected function rules(): array
    {
        return [
            'sequence_order' => ['required', 'integer', 'min:1', 'max:20'],
            'code' => ['required', 'string', 'max:32'],
            'name' => ['required', 'string', 'max:100'],
        ];
    }

    protected function save(array $row, array $options): bool
    {
        $semester = $this->findOrNew(Semester::class, ['code' => $row['code']]);
        $semester->fill(['name' => $row['name'], 'sequence_order' => (int) $row['sequence_order']])->save();

        return $semester->wasRecentlyCreated;
    }
}
