<?php

namespace App\Http\Requests;

use App\Enums\AttendanceStatus;
use App\Enums\ClassSessionStatus;
use App\Models\ClassSession;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveSessionAttendanceRequest extends FormRequest
{
    public function authorize(): bool
    {
        $session = $this->route('session');

        return $session instanceof ClassSession
            && ($this->user()?->can('update', $session) ?? false);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'entries' => ['required', 'array', 'min:1'],
            'entries.*.enrollment_id' => ['required', 'integer', 'exists:enrollments,id'],
            'entries.*.status' => ['required', Rule::enum(AttendanceStatus::class)],
            'entries.*.credit' => ['nullable', 'numeric', 'min:0', 'max:4'],
            'entries.*.remarks' => ['nullable', 'string', 'max:255'],
            'edit_reason' => ['nullable', 'string', 'max:500'],
            'session' => ['nullable', 'array'],
            'session.session_date' => ['nullable', 'date'],
            'session.duration_minutes' => ['nullable', 'integer', 'min:15', 'max:600'],
            'session.topic' => ['nullable', 'string', 'max:255'],
            'session.status' => ['nullable', Rule::enum(ClassSessionStatus::class)],
            'session.session_credit' => ['nullable', 'numeric', 'min:0', 'max:4'],
        ];
    }
}
