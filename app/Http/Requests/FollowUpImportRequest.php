<?php

namespace App\Http\Requests;

use App\Models\FollowUpCase;
use Illuminate\Foundation\Http\FormRequest;

class FollowUpImportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('import', FollowUpCase::class) ?? false;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'file' => ['required', 'file', 'mimes:xlsx', 'max:15360'],
            'offering_id' => ['nullable', 'integer', 'exists:offerings,id'],
        ];
    }
}
