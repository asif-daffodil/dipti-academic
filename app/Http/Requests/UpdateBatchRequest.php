<?php

namespace App\Http\Requests;

use App\Enums\BatchStatus;
use App\Models\Batch;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateBatchRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var Batch $batch */
        $batch = $this->route('batch');

        return $this->user()?->can('update', $batch) ?? false;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        /** @var Batch $batch */
        $batch = $this->route('batch');

        return [
            'batch_number' => ['required', 'integer', 'min:1', Rule::unique('batches', 'batch_number')->ignore($batch->id)],
            'label' => ['required', 'string', 'max:64'],
            'intake_year' => ['nullable', 'integer', 'min:2000', 'max:2100'],
            'intake_month' => ['nullable', 'integer', 'min:1', 'max:12'],
            'started_on' => ['nullable', 'date'],
            'status' => ['required', Rule::enum(BatchStatus::class)],
        ];
    }
}
