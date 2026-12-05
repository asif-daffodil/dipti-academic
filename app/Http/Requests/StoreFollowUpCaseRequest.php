<?php

namespace App\Http\Requests;

use App\Enums\FollowUpCaseStatus;
use App\Models\FollowUpCase;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreFollowUpCaseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', FollowUpCase::class) ?? false;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'student_id' => ['required', 'integer', 'exists:students,id'],
            'enrollment_id' => ['nullable', 'integer', 'exists:enrollments,id'],
            'offering_id' => ['nullable', 'integer', 'exists:offerings,id'],
            'assigned_to' => ['nullable', 'integer', 'exists:users,id'],
            'status' => ['nullable', Rule::enum(FollowUpCaseStatus::class)],
            'next_action_date' => ['nullable', 'date'],
            'summary_note' => ['nullable', 'string', 'max:500'],
        ];
    }
}
