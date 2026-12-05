<?php

namespace App\Http\Requests;

use App\Enums\ActivitySubmissionStatus;
use App\Models\ClassActivity;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveActivitySubmissionsRequest extends FormRequest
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
            'entries' => ['required', 'array', 'min:1'],
            'entries.*.enrollment_id' => ['required', 'integer', 'exists:enrollments,id'],
            'entries.*.status' => ['nullable', Rule::enum(ActivitySubmissionStatus::class)],
            'entries.*.submitted_at' => ['nullable', 'date'],
            'entries.*.marks_obtained' => ['nullable'],
            'entries.*.is_ans' => ['nullable', 'boolean'],
            'entries.*.is_late' => ['nullable', 'boolean'],
            'entries.*.feedback' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
