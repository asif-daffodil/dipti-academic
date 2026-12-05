<?php

namespace App\Http\Requests;

use App\Enums\BatchStatus;
use App\Models\Batch;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreBatchRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', Batch::class) ?? false;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'batch_number' => ['required', 'integer', 'min:1', 'unique:batches,batch_number'],
            'label' => ['required', 'string', 'max:64'],
            'intake_year' => ['nullable', 'integer', 'min:2000', 'max:2100'],
            'intake_month' => ['nullable', 'integer', 'min:1', 'max:12'],
            'started_on' => ['nullable', 'date'],
            'status' => ['required', Rule::enum(BatchStatus::class)],
        ];
    }
}
