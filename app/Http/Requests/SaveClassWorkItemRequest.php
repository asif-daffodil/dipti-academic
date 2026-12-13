<?php

namespace App\Http\Requests;

use App\Models\ClassActivity;
use App\Models\Offering;
use Illuminate\Foundation\Http\FormRequest;

class SaveClassWorkItemRequest extends FormRequest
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
            'title' => ['required', 'string', 'max:100'],
            'date' => ['nullable', 'date_format:Y-m-d'],
            'max' => ['required', 'numeric', 'min:1', 'max:1000'],
        ];
    }

    /**
     * @return array{title: string, date: ?string, max: float}
     */
    public function item(): array
    {
        return [
            'title' => $this->string('title')->trim()->toString(),
            'date' => $this->filled('date') ? $this->string('date')->toString() : null,
            'max' => $this->float('max'),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['title' => 'name', 'max' => 'full marks'];
    }
}
