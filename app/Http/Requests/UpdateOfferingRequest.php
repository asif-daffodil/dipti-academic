<?php

namespace App\Http\Requests;

use App\Enums\OfferingAssessmentType;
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
            'teacher_id' => ['nullable', 'integer', 'exists:users,id'],
            'track_id' => ['nullable', 'integer', 'exists:tracks,id'],
            'assessment_scheme_id' => ['nullable', 'integer', 'exists:assessment_schemes,id'],
            'scheme_variant' => ['nullable', 'string', 'max:64'],
            'assessment_type' => ['required', Rule::enum(OfferingAssessmentType::class)],
            'shift' => ['required', Rule::enum(OfferingShift::class)],
            'schedule' => ['nullable', 'string', 'max:150'],
            'room' => ['nullable', 'string', 'max:64'],
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            'course_duration' => ['nullable', 'string', 'max:64'],
            'class_duration' => ['nullable', 'string', 'max:64'],
            'status' => ['required', Rule::enum(OfferingStatus::class)],
            'program_ids' => ['nullable', 'array'],
            'program_ids.*' => ['integer', 'exists:programs,id'],
        ];
    }
}
