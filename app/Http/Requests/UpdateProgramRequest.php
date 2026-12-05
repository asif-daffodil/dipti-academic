<?php

namespace App\Http\Requests;

use App\Enums\ProgramCredentialType;
use App\Models\Program;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateProgramRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var Program $program */
        $program = $this->route('program');

        return $this->user()?->can('update', $program) ?? false;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        /** @var Program $program */
        $program = $this->route('program');

        return [
            'code' => ['required', 'string', 'max:32', Rule::unique('programs', 'code')->ignore($program->id)],
            'name' => ['required', 'string', 'max:150'],
            'credential_type' => ['required', Rule::enum(ProgramCredentialType::class)],
            'duration_months' => ['nullable', 'integer', 'min:1', 'max:60'],
            'has_tracks' => ['boolean'],
            'is_active' => ['boolean'],
        ];
    }
}
