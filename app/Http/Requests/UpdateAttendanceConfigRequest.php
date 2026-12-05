<?php

namespace App\Http\Requests;

use App\Models\ClassSession;
use App\Models\Offering;
use Illuminate\Foundation\Http\FormRequest;

class UpdateAttendanceConfigRequest extends FormRequest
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
            'formula' => ['required', 'in:credit_ratio,fixed_target_credit'],
            'target_held_credit' => ['nullable', 'numeric', 'min:0.25', 'max:500'],
            'round_precision' => ['required', 'integer', 'min:0', 'max:4'],
            'round_mode' => ['required', 'in:none,half_up,half_down,half_even,ceil,floor'],
            'default_session_credit' => ['required', 'numeric', 'min:0.25', 'max:4'],
            'default_duration_minutes' => ['required', 'integer', 'min:15', 'max:600'],
            'late_credit_factor' => ['required', 'numeric', 'min:0', 'max:1'],
            'excused_credit_factor' => ['required', 'numeric', 'min:0', 'max:1'],
        ];
    }
}
