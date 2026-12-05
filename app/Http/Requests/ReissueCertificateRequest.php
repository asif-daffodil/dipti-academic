<?php

namespace App\Http\Requests;

use App\Models\Certificate;
use Illuminate\Foundation\Http\FormRequest;

class ReissueCertificateRequest extends FormRequest
{
    public function authorize(): bool
    {
        $certificate = $this->route('certificate');

        return $certificate instanceof Certificate && ($this->user()?->can('reissue', $certificate) ?? false);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'reissue_reason' => ['required', 'string', 'min:3', 'max:500'],
        ];
    }
}
