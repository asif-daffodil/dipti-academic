<?php

namespace App\Http\Requests;

use App\Models\ClassActivity;
use Illuminate\Foundation\Http\FormRequest;

class BulkNotSubmittedRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var ClassActivity|null $activity */
        $activity = $this->route('activity');

        return $activity instanceof ClassActivity
            && ($this->user()?->can('grade', $activity) ?? false);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'enrollment_ids' => ['nullable', 'array'],
            'enrollment_ids.*' => ['integer', 'exists:enrollments,id'],
            'overwrite_existing' => ['nullable', 'boolean'],
        ];
    }
}
