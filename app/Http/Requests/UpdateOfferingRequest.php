<?php

namespace App\Http\Requests;

use App\Enums\OfferingShift;
use App\Enums\OfferingStatus;
use App\Models\Offering;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateOfferingRequest extends FormRequest
{
    public function authorize(): bool
    {
        $offering = $this->route('offering');

        return $offering instanceof Offering && ($this->user()?->can('update', $offering) ?? false);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'batch_id' => ['required', 'integer', 'exists:batches,id'],
            'subject_id' => ['required', 'integer', 'exists:subjects,id'],
            'semester_id' => ['required', 'integer', 'exists:semesters,id'],
            'teacher_id' => ['nullable', 'integer', Rule::exists('users', 'id')->where('is_active', true)],
            'shift' => ['required', Rule::enum(OfferingShift::class)],
            'schedule' => ['nullable', 'string', 'max:150'],
            'status' => ['nullable', Rule::enum(OfferingStatus::class)],
            'program_ids' => ['nullable', 'array'],
            'program_ids.*' => ['integer', 'exists:programs,id'],
        ];
    }
}
