<?php

namespace App\Http\Requests;

use App\Models\Offering;
use Illuminate\Foundation\Http\FormRequest;

class SaveOfferingMarksRequest extends FormRequest
{
    public function authorize(): bool
    {
        $offering = $this->route('offering');

        return $offering instanceof Offering && ($this->user()?->can('enterMarks', $offering) ?? false);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'entries' => ['required', 'array', 'min:1'],
            'entries.*.enrollment_id' => ['required', 'integer'],
            'entries.*.component_scores' => ['nullable', 'array'],
            'entries.*.status_code' => ['nullable', 'string', 'max:16'],
            'entries.*.attendance_override_reason' => ['nullable', 'string', 'max:500'],
            'audit_reason' => ['nullable', 'string', 'max:255'],
        ];
    }
}
