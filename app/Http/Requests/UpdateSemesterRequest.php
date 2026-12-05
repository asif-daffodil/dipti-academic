<?php

namespace App\Http\Requests;

use App\Models\Semester;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateSemesterRequest extends FormRequest
{
    public function authorize(): bool
    {
        $semester = $this->route('semester');

        return $semester instanceof Semester && ($this->user()?->can('update', $semester) ?? false);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $semester = $this->route('semester');
        $id = $semester instanceof Semester ? $semester->id : 0;

        return [
            'code' => ['required', 'string', 'max:32', Rule::unique('semesters', 'code')->ignore($id)],
            'name' => ['required', 'string', 'max:100'],
            'sequence_order' => ['required', 'integer', 'min:1', 'max:20'],
            'is_active' => ['boolean'],
        ];
    }
}
