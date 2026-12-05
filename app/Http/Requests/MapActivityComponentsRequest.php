<?php

namespace App\Http\Requests;

use App\Enums\ActivityType;
use App\Models\ClassActivity;
use App\Models\Offering;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class MapActivityComponentsRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var Offering|null $offering */
        $offering = $this->route('offering');

        return $offering instanceof Offering
            && ($this->user()?->can('mapComponents', [ClassActivity::class, $offering]) ?? false);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $isApply = $this->routeIs('activities.mappings.apply');

        return [
            'component_key' => ['required', 'string', 'in:assignment,presentation,quiz,practical'],
            'activity_types' => ['nullable', 'array'],
            'activity_types.*' => [Rule::enum(ActivityType::class)],
            'include_homework' => ['nullable', 'boolean'],
            'notes' => ['nullable', 'string', 'max:500'],
            'confirm' => $isApply ? ['required', 'accepted'] : ['nullable', 'boolean'],
        ];
    }
}
