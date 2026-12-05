<?php

namespace App\Http\Requests;

use App\Models\AttendanceMonthlySubmission;
use App\Models\Offering;
use Illuminate\Foundation\Http\FormRequest;

class SubmitMonthlyAttendanceRequest extends FormRequest
{
    public function authorize(): bool
    {
        $offering = $this->route('offering');

        return $offering instanceof Offering
            && ($this->user()?->can('submit', [AttendanceMonthlySubmission::class, $offering]) ?? false);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'year_month' => ['required', 'regex:/^\d{4}-\d{2}$/'],
            'notes' => ['nullable', 'string', 'max:500'],
        ];
    }
}
