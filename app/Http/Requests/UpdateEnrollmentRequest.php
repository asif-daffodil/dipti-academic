<?php

namespace App\Http\Requests;

use App\Enums\AccountsStatus;
use App\Enums\EnrollmentStatus;
use App\Enums\StudyMode;
use App\Models\Enrollment;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateEnrollmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        $enrollment = $this->route('enrollment');

        return $enrollment instanceof Enrollment && ($this->user()?->can('update', $enrollment) ?? false);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'track_id' => ['nullable', 'integer', 'exists:tracks,id'],
            'status' => ['required', Rule::enum(EnrollmentStatus::class)],
            'study_mode' => ['required', Rule::enum(StudyMode::class)],
            'accounts_status' => ['required', Rule::enum(AccountsStatus::class)],
            'enrolled_at' => ['nullable', 'date'],
            'status_reason' => ['nullable', 'string', 'max:255'],
        ];
    }
}
