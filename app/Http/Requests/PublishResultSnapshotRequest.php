<?php

namespace App\Http\Requests;

use App\Models\ResultRun;
use Illuminate\Foundation\Http\FormRequest;

class PublishResultSnapshotRequest extends FormRequest
{
    public function authorize(): bool
    {
        $run = $this->route('resultRun');

        return $run instanceof ResultRun && ($this->user()?->can('publish', $run) ?? false);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'republish_reason' => ['nullable', 'string', 'max:500'],
        ];
    }
}
