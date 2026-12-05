<?php

namespace App\Http\Requests;

use App\Models\Student;
use Illuminate\Foundation\Http\FormRequest;

class RosterImportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('import', Student::class) ?? false;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'file' => ['required', 'file', 'mimes:xlsx,csv,txt', 'max:10240'],
            'fallback_batch_id' => ['nullable', 'integer', 'exists:batches,id'],
            'fallback_program_id' => ['nullable', 'integer', 'exists:programs,id'],
            'offering_id' => ['nullable', 'integer', 'exists:offerings,id'],
            'update_existing' => ['nullable', 'boolean'],
        ];
    }
}
