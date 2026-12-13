<?php

namespace App\Domain\Sheets;

use App\Enums\ProgramCredentialType;
use App\Models\Program;
use App\Models\User;
use Illuminate\Validation\Rule;

final class ProgramsSheet extends SheetModule
{
    public function title(): string
    {
        return 'Programs';
    }

    public function columns(): array
    {
        return [
            ['key' => 'code', 'label' => 'Program Code', 'required' => true],
            ['key' => 'name', 'label' => 'Program Name', 'required' => true],
            ['key' => 'credential_type', 'label' => 'Type'],
            ['key' => 'duration_months', 'label' => 'Duration (Months)', 'align' => 'center'],
        ];
    }

    public function examples(): array
    {
        return [
            ['code' => 'DSEP', 'name' => 'Diploma in Software Engineering (PHP)', 'credential_type' => 'Diploma', 'duration_months' => 12],
            ['code' => 'CWD', 'name' => 'Certificate in Web Development', 'credential_type' => 'Certificate', 'duration_months' => 6],
        ];
    }

    public function records(User $user, array $filters): array
    {
        return array_values(Program::query()->orderBy('code')->get()->map(static fn (Program $program): array => [
            'code' => $program->code,
            'name' => $program->name,
            'credential_type' => $program->credential_type->label(),
            'duration_months' => $program->duration_months,
        ])->all());
    }

    public function canView(User $user): bool
    {
        return $user->can('viewAny', Program::class);
    }

    public function canImport(User $user): bool
    {
        return $user->can('create', Program::class);
    }

    protected function rules(): array
    {
        return [
            'code' => ['required', 'string', 'max:32'],
            'name' => ['required', 'string', 'max:150'],
            'credential_type' => ['nullable', Rule::in(array_keys($this->credentialTypes()))],
            'duration_months' => ['nullable', 'integer', 'min:1', 'max:60'],
        ];
    }

    protected function save(array $row, array $options): bool
    {
        $program = $this->findOrNew(Program::class, ['code' => strtoupper((string) $row['code'])]);
        $isNew = ! $program->exists;

        $program->fill([
            ...($isNew ? ['credential_type' => ProgramCredentialType::Diploma] : []),
            ...$this->filled([
                'name' => $row['name'],
                'credential_type' => $row['credential_type'] !== null ? $this->credentialTypes()[$row['credential_type']] : null,
                'duration_months' => $row['duration_months'],
            ]),
        ])->save();

        return $isNew;
    }

    /**
     * @return array<string, ProgramCredentialType>
     */
    private function credentialTypes(): array
    {
        $types = [];
        foreach (ProgramCredentialType::cases() as $type) {
            $types[$type->label()] = $type;
        }

        return $types;
    }
}
