<?php

namespace App\Domain\Sheets;

use App\Enums\BatchStatus;
use App\Models\Batch;
use App\Models\User;
use Illuminate\Validation\Rule;

final class BatchesSheet extends SheetModule
{
    public function title(): string
    {
        return 'Batches';
    }

    public function columns(): array
    {
        return [
            ['key' => 'batch_number', 'label' => 'Batch Number', 'required' => true, 'align' => 'center'],
            ['key' => 'intake_year', 'label' => 'Intake Year', 'align' => 'center'],
            ['key' => 'status', 'label' => 'Status', 'align' => 'center'],
        ];
    }

    public function examples(): array
    {
        return [
            ['batch_number' => 92, 'intake_year' => 2026, 'status' => 'Ongoing'],
            ['batch_number' => 93, 'intake_year' => 2027, 'status' => 'Upcoming'],
        ];
    }

    public function records(User $user, array $filters): array
    {
        return array_values(Batch::query()->orderByDesc('batch_number')->get()->map(static fn (Batch $batch): array => [
            'batch_number' => $batch->batch_number,
            'intake_year' => $batch->intake_year,
            'status' => $batch->status->label(),
        ])->all());
    }

    public function canView(User $user): bool
    {
        return $user->can('viewAny', Batch::class);
    }

    public function canImport(User $user): bool
    {
        return $user->can('create', Batch::class);
    }

    protected function rules(): array
    {
        return [
            'batch_number' => ['required', 'integer', 'min:1'],
            'intake_year' => ['nullable', 'integer', 'min:2000', 'max:2100'],
            'status' => ['nullable', Rule::in(array_map(static fn (BatchStatus $status): string => $status->label(), BatchStatus::cases()))],
        ];
    }

    protected function save(array $row, array $options): bool
    {
        $batch = $this->findOrNew(Batch::class, ['batch_number' => (int) $row['batch_number']]);
        $isNew = ! $batch->exists;

        $batch->fill([
            ...($isNew ? ['label' => "Batch {$row['batch_number']}", 'status' => BatchStatus::Ongoing] : []),
            ...$this->filled([
                'intake_year' => $row['intake_year'],
                'status' => $row['status'] !== null ? BatchStatus::from(strtolower($row['status'])) : null,
            ]),
        ])->save();

        return $isNew;
    }
}
