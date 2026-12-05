<?php

namespace App\Http\Requests;

use App\Models\ClassSession;
use App\Models\Offering;
use Illuminate\Foundation\Http\FormRequest;

class AttendanceImportRequest extends FormRequest
{
    public function authorize(): bool
    {
        $offeringId = $this->integer('offering_id');
        if ($offeringId <= 0) {
            return false;
        }

        $offering = Offering::query()->find($offeringId);
        if (! $offering instanceof Offering) {
            return false;
        }

        return $this->user()?->can('create', [ClassSession::class, $offering]) ?? false;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'file' => ['required', 'file', 'mimes:xlsx', 'max:15360'],
            'offering_id' => ['required', 'integer', 'exists:offerings,id'],
            'credit_mode' => ['nullable', 'in:cell_value,fixed_1,fixed_2'],
            'sheet_name' => ['nullable', 'string', 'max:120'],
        ];
    }
}
