<?php

namespace App\Http\Requests;

use App\Models\AttendanceMonthlySubmission;
use Illuminate\Foundation\Http\FormRequest;

class UnlockMonthlyAttendanceRequest extends FormRequest
{
    public function authorize(): bool
    {
        $submission = $this->route('submission');

        return $submission instanceof AttendanceMonthlySubmission
            && ($this->user()?->can('unlock', $submission) ?? false);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'unlock_reason' => ['required', 'string', 'min:3', 'max:500'],
        ];
    }
}
