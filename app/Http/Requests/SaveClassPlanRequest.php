<?php

namespace App\Http\Requests;

use App\Enums\UserRole;
use App\Models\Offering;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveClassPlanRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', Offering::class) ?? false;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'batch_id' => ['required', 'integer', Rule::exists('batches', 'id')->whereNull('deleted_at')],
            'program_id' => ['required', 'integer', Rule::exists('programs', 'id')->whereNull('deleted_at')],
            'items' => ['required', 'array', 'max:200'],
            'items.*.program_subject_id' => ['required', 'integer'],
            'items.*.offering_id' => ['nullable', 'integer'],
            'items.*.teacher_id' => ['nullable', 'integer', Rule::exists('users', 'id')->where('role', UserRole::Teacher->value)],
        ];
    }
}
