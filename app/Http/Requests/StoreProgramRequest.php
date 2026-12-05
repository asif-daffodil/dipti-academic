<?php

namespace App\Http\Requests;

use App\Enums\ProgramCredentialType;
use App\Models\Program;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreProgramRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', Program::class) ?? false;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'code' => ['required', 'string', 'max:32', 'unique:programs,code'],
            'name' => ['required', 'string', 'max:150'],
            'credential_type' => ['required', Rule::enum(ProgramCredentialType::class)],
            'duration_months' => ['nullable', 'integer', 'min:1', 'max:60'],
            'has_tracks' => ['boolean'],
            'is_active' => ['boolean'],
        ];
    }
}
