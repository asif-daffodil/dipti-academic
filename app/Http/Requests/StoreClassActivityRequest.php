<?php

namespace App\Http\Requests;

use App\Enums\ActivityType;
use App\Models\ClassActivity;
use App\Models\Offering;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreClassActivityRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var Offering|null $offering */
        $offering = $this->route('offering');

        return $offering instanceof Offering
            && ($this->user()?->can('create', [ClassActivity::class, $offering]) ?? false);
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
