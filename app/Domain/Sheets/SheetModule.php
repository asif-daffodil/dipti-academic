<?php

namespace App\Domain\Sheets;

use App\Models\InstituteSetting;
use App\Models\User;
use App\Support\AuditContext;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * A simple list (subjects, batches, teachers, …) that can be exported, printed, and imported with
 * one shared column layout, so the demo sheet, the export and the import always match.
 */
abstract class SheetModule
{
    public function __construct(
        protected readonly SheetRowReader $rowReader,
    ) {}

    abstract public function title(): string;

    /**
     * @return list<array{key: string, label: string, required?: bool, align?: 'left'|'center'}>
     */
    abstract public function columns(): array;

    /**
     * @return list<array<string, string|int|float|null>>
     */
    abstract public function examples(): array;

    /**
     * @param  array<string, mixed>  $filters
     * @return list<array<string, string|int|float|null>>
     */
    abstract public function records(User $user, array $filters): array;

    abstract public function canView(User $user): bool;

    abstract public function canImport(User $user): bool;

    /**
     * @return array<string, list<mixed>>
     */
    abstract protected function rules(): array;

    /**
     * Store one valid row and report whether it was new.
     *
     * @param  array<string, string|null>  $row
     * @param  array<string, mixed>  $options
     */
    abstract protected function save(array $row, array $options): bool;

    /**
     * Rules for anything the import form asks for besides the file.
     *
     * @return array<string, list<mixed>>
     */
    public function optionRules(): array
    {
        return [];
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    public function document(User $user, array $filters): SheetDocument
    {
        return $this->toDocument($this->title(), $this->records($user, $filters));
    }

    public function demo(): SheetDocument
    {
        return $this->toDocument("{$this->title()} - Demo", $this->examples());
    }

    /**
     * Import every row or none: any problem is reported with its Excel row number and nothing is saved.
     *
     * @param  array<string, mixed>  $options
     */
    public function import(string $path, string $filename, array $options): string
    {
        $records = $this->rowReader->read($path, $this->columns());
        $labels = array_column($this->columns(), 'label', 'key');
        $errors = $records === [] ? ['The sheet has no rows under the heading.'] : [];

        foreach ($records as $rowNumber => $record) {
            foreach (Validator::make($record, $this->rules(), [], $labels)->errors()->all() as $message) {
                $errors[] = "Row {$rowNumber}: {$message}";
            }
        }
        $this->failWith($errors);

        $created = 0;
        $updated = 0;
        AuditContext::run("{$this->title()} Excel import", function () use ($records, $options, &$created, &$updated): void {
            DB::transaction(function () use ($records, $options, &$created, &$updated): void {
                foreach ($records as $rowNumber => $record) {
                    try {
                        $this->save($record, $options) ? $created++ : $updated++;
                    } catch (ValidationException $exception) {
                        $this->failWith(["Row {$rowNumber}: {$exception->getMessage()}"]);
                    }
                }
            });
        });

        return "{$this->title()}: {$created} added, {$updated} updated.";
    }

    /**
     * @param  list<string>  $errors
     */
    protected function failWith(array $errors): void
    {
        if ($errors === []) {
            return;
        }

        $shown = array_slice($errors, 0, 12);
        if (count($errors) > count($shown)) {
            $shown[] = '… and '.(count($errors) - count($shown)).' more.';
        }

        throw ValidationException::withMessages(['file' => implode("\n", $shown)]);
    }

    /**
     * Keep the stored value where the sheet leaves a cell blank.
     *
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    protected function filled(array $values): array
    {
        return array_filter($values, static fn (mixed $value): bool => $value !== null);
    }

    /**
     * Find a record by its identifying columns, bringing back one that was deleted earlier.
     *
     * @template TModel of Model
     *
     * @param  class-string<TModel>  $model
     * @param  array<string, mixed>  $identity
     * @return TModel
     */
    protected function findOrNew(string $model, array $identity): Model
    {
        $record = $model::query()->withoutGlobalScope(SoftDeletingScope::class)->firstOrNew($identity);
        if ($record->getAttribute('deleted_at') !== null) {
            $record->setAttribute('deleted_at', null);
        }

        return $record;
    }

    /**
     * @param  list<array<string, string|int|float|null>>  $records
     */
    private function toDocument(string $title, array $records): SheetDocument
    {
        $columns = $this->columns();

        return new SheetDocument(
            name: $title,
            titles: [InstituteSetting::current()->institute_name, $title],
            columns: array_map(
                static fn (array $column): array => ['label' => $column['label'], 'align' => $column['align'] ?? 'left'],
                $columns,
            ),
            rows: array_map(
                static fn (array $record): array => array_map(
                    static fn (array $column): string|int|float|null => $record[$column['key']] ?? null,
                    $columns,
                ),
                $records,
            ),
            landscape: count($columns) > 6,
        );
    }
}
