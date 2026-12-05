<?php

namespace App\Http\Requests;

use App\Models\Enrollment;
use Illuminate\Foundation\Http\FormRequest;

class TransferEnrollmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        $enrollment = $this->route('enrollment');

        return $enrollment instanceof Enrollment && ($this->user()?->can('transfer', $enrollment) ?? false);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'target_batch_id' => ['required', 'integer', 'exists:batches,id'],
            'target_program_id' => ['nullable', 'integer', 'exists:programs,id'],
            'target_track_id' => ['nullable', 'integer', 'exists:tracks,id'],
            'reason' => ['required', 'string', 'max:500'],
        ];
    }
}
