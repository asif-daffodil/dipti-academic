<?php

namespace App\Http\Requests;

use App\Models\Offering;
use Illuminate\Foundation\Http\FormRequest;

class ImportMarksSheetRequest extends FormRequest
{
    public function authorize(): bool
    {
        $offering = $this->route('offering');

        return $offering instanceof Offering && ($this->user()?->can('enterMarks', $offering) ?? false);
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return ['file' => ['required', 'file', 'mimes:xlsx', 'max:15360']];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['file.mimes' => 'Please choose an Excel (.xlsx) file.'];
    }
}
