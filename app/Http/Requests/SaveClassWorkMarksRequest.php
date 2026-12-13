<?php

namespace App\Http\Requests;

use App\Models\ClassActivity;
use App\Models\Offering;
use Illuminate\Foundation\Http\FormRequest;

class SaveClassWorkMarksRequest extends FormRequest
{
    public function authorize(): bool
    {
        $class = $this->route('offering');

        return $class instanceof Offering
            && $class->main_offering_id === null
            && ($this->user()?->can('create', [ClassActivity::class, $class]) ?? false);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'marks' => ['required', 'array'],
            'marks.*' => ['array'],
            'marks.*.*' => ['nullable', 'max:20'],
        ];
    }
}
