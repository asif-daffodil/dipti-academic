<?php

namespace App\Http\Requests;

use App\Models\Track;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreTrackRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', Track::class) ?? false;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $programId = (int) $this->input('program_id');

        return [
            'program_id' => ['required', 'integer', 'exists:programs,id'],
            'code' => [
                'required',
                'string',
                'max:32',
                Rule::unique('tracks', 'code')->where(fn ($q) => $q->where('program_id', $programId)),
            ],
            'name' => ['required', 'string', 'max:120'],
            'is_active' => ['boolean'],
        ];
    }
}
