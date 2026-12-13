<?php

namespace App\Http\Requests;

use App\Models\Offering;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class TransitionOfferingMarksRequest extends FormRequest
{
    public function authorize(): bool
    {
        $offering = $this->route('offering');
        $user = $this->user();

        if (! $offering instanceof Offering || $user === null) {
            return false;
        }

        $action = (string) $this->input('action');

        return match ($action) {
            'submit' => $user->can('submitMarks', $offering),
            'verify' => $user->can('verifyMarks', $offering),
            'approve' => $user->can('approveMarks', $offering),
            'accept' => $user->can('acceptMarks', $offering),
            'lock' => $user->can('lockMarks', $offering),
            'return' => $user->can('returnMarks', $offering),
            'unlock' => $user->can('unlock', $offering),
            default => $user->can('view', $offering),
        };
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'action' => ['required', 'string', Rule::in(['submit', 'verify', 'approve', 'accept', 'lock', 'return', 'unlock'])],
            'comment' => ['nullable', 'string', 'max:500'],
        ];
    }
}
