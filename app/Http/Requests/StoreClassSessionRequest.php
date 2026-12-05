<?php

namespace App\Http\Requests;

use App\Enums\ClassSessionStatus;
use App\Models\ClassSession;
use App\Models\Offering;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreClassSessionRequest extends FormRequest
{
    public function authorize(): bool
    {
        $offering = $this->route('offering');

        return $offering instanceof Offering
            && ($this->user()?->can('create', [ClassSession::class, $offering]) ?? false);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'session_date' => ['required', 'date'],
            'session_number' => ['nullable', 'integer', 'min:1', 'max:500'],
            'duration_minutes' => ['nullable', 'integer', 'min:15', 'max:600'],
            'topic' => ['nullable', 'string', 'max:255'],
            'status' => ['required', Rule::enum(ClassSessionStatus::class)],
            'session_credit' => ['nullable', 'numeric', 'min:0', 'max:4'],
        ];
    }
}
