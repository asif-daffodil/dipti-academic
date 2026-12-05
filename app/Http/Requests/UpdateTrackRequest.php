<?php

namespace App\Http\Requests;

use App\Models\Track;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateTrackRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var Track $track */
        $track = $this->route('track');

        return $this->user()?->can('update', $track) ?? false;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        /** @var Track $track */
        $track = $this->route('track');

        return [
            'program_id' => ['required', 'integer', 'exists:programs,id'],
            'code' => [
                'required',
                'string',
                'max:32',
                Rule::unique('tracks', 'code')
                    ->where(fn ($q) => $q->where('program_id', (int) $this->input('program_id')))
                    ->ignore($track->id),
            ],
            'name' => ['required', 'string', 'max:120'],
            'is_active' => ['boolean'],
        ];
    }
}
