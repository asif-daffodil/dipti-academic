<?php

namespace App\Http\Requests;

use App\Domain\Sheets\SheetModule;
use App\Domain\Sheets\SheetModuleRegistry;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;

class ImportSheetRequest extends FormRequest
{
    private ?SheetModule $sheetModule = null;

    public function sheetModule(): SheetModule
    {
        return $this->sheetModule ??= app(SheetModuleRegistry::class)->find((string) $this->route('module'));
    }

    public function authorize(): bool
    {
        $user = $this->user();

        return $user instanceof User && $this->sheetModule()->canImport($user);
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'file' => ['required', 'file', 'mimes:xlsx', 'max:15360'],
            ...$this->sheetModule()->optionRules(),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['file.mimes' => 'Please choose an Excel (.xlsx) file.'];
    }
}
