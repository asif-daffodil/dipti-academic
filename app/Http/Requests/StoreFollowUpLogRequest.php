<?php

namespace App\Http\Requests;

use App\Enums\FollowUpCaseStatus;
use App\Enums\FollowUpOutcomeCode;
use App\Models\FollowUpCase;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreFollowUpLogRequest extends FormRequest
{
    public function authorize(): bool
    {
        $case = $this->route('followUpCase');

        return $case instanceof FollowUpCase && ($this->user()?->can('addLog', $case) ?? false);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'logged_at' => ['required', 'date'],
            'outcome_code' => ['required', Rule::enum(FollowUpOutcomeCode::class)],
            'remarks' => ['required', 'string', 'max:2000'],
            'next_action_date' => ['nullable', 'date'],
            'contacted_phone' => ['nullable', 'string', 'max:32'],
            'case_status' => ['nullable', Rule::enum(FollowUpCaseStatus::class)],
        ];
    }
}
