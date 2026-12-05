<?php

namespace App\Http\Requests;

use App\Enums\FollowUpCaseStatus;
use App\Models\FollowUpCase;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateFollowUpCaseRequest extends FormRequest
{
    public function authorize(): bool
    {
        $case = $this->route('followUpCase');

        return $case instanceof FollowUpCase && ($this->user()?->can('update', $case) ?? false);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'status' => ['nullable', Rule::enum(FollowUpCaseStatus::class)],
            'assigned_to' => ['nullable', 'integer', 'exists:users,id'],
            'next_action_date' => ['nullable', 'date'],
            'summary_note' => ['nullable', 'string', 'max:500'],
            'resolution_reason' => ['nullable', 'string', 'max:255'],
        ];
    }
}
