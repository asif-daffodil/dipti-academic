<?php

namespace App\Http\Requests;

use App\Models\Transcript;
use Illuminate\Foundation\Http\FormRequest;

class IssueTranscriptRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('issue', Transcript::class) ?? false;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'student_id' => ['required', 'integer', 'exists:students,id'],
            'published_result_snapshot_id' => ['required', 'integer', 'exists:published_result_snapshots,id'],
            'reissue_reason' => ['nullable', 'string', 'max:500'],
        ];
    }
}
