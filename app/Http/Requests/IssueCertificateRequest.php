<?php

namespace App\Http\Requests;

use App\Models\Certificate;
use Illuminate\Foundation\Http\FormRequest;

class IssueCertificateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('issue', Certificate::class) ?? false;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'enrollment_id' => ['required', 'integer', 'exists:enrollments,id'],
            'published_result_snapshot_id' => ['nullable', 'integer', 'exists:published_result_snapshots,id'],
            'reissue_reason' => ['nullable', 'string', 'max:500'],
        ];
    }
}
