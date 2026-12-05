<?php

namespace App\Http\Requests;

use App\Enums\OfferingAssessmentType;
use App\Models\ResultRun;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class GenerateResultRunRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('generate', ResultRun::class) ?? false;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'batch_id' => ['required', 'integer', 'exists:batches,id'],
            'semester_id' => ['required', 'integer', 'exists:semesters,id'],
            'program_id' => ['nullable', 'integer', 'exists:programs,id'],
            'assessment_type' => ['required', Rule::enum(OfferingAssessmentType::class)],
            'assessment_scheme_id' => ['nullable', 'integer', 'exists:assessment_schemes,id'],
        ];
    }
}
