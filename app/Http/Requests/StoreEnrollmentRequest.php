<?php

namespace App\Http\Requests;

use App\Enums\AccountsStatus;
use App\Enums\EnrollmentStatus;
use App\Enums\StudyMode;
use App\Models\Enrollment;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreEnrollmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', Enrollment::class) ?? false;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'student_id' => ['required', 'integer', 'exists:students,id'],
            'batch_id' => ['required', 'integer', 'exists:batches,id'],
            'program_id' => [
                'required',
                'integer',
                'exists:programs,id',
                Rule::unique('enrollments', 'program_id')->where(fn ($q) => $q
                    ->where('student_id', (int) $this->input('student_id'))
                    ->where('batch_id', (int) $this->input('batch_id'))
                    ->whereNull('deleted_at')),
            ],
            'track_id' => ['nullable', 'integer', 'exists:tracks,id'],
            'status' => ['required', Rule::enum(EnrollmentStatus::class)],
            'study_mode' => ['required', Rule::enum(StudyMode::class)],
            'accounts_status' => ['required', Rule::enum(AccountsStatus::class)],
            'enrolled_at' => ['nullable', 'date'],
            'status_reason' => ['nullable', 'string', 'max:255'],
        ];
    }
}
