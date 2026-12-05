<?php

namespace App\Http\Requests;

use App\Enums\ActivityType;
use App\Models\ClassActivity;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateClassActivityRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var ClassActivity|null $activity */
        $activity = $this->route('activity');

        return $activity instanceof ClassActivity
            && ($this->user()?->can('update', $activity) ?? false);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'type' => ['required', Rule::enum(ActivityType::class)],
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
            'due_at' => ['nullable', 'date'],
            'max_marks' => ['required', 'numeric', 'min:1', 'max:1000'],
            'is_published' => ['nullable', 'boolean'],
        ];
    }
}
