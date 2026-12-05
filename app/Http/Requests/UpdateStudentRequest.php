<?php

namespace App\Http\Requests;

use App\Enums\StudentStatus;
use App\Models\Student;
use App\Support\PhoneNormalizer;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateStudentRequest extends FormRequest
{
    public function authorize(): bool
    {
        $student = $this->route('student');

        return $student instanceof Student && ($this->user()?->can('update', $student) ?? false);
    }

    protected function prepareForValidation(): void
    {
        $updates = [];
        foreach (['phone', 'secondary_phone'] as $field) {
            if ($this->has($field) && $this->input($field) !== null && $this->input($field) !== '') {
                $res = PhoneNormalizer::normalize($this->input($field));
                if ($res['valid'] && $res['normalized'] !== null) {
                    $updates[$field] = $res['normalized'];
                }
            }
        }
        if ($updates !== []) {
            $this->merge($updates);
        }
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $student = $this->route('student');
        $id = $student instanceof Student ? $student->id : 0;

        return [
            'student_code' => ['required', 'string', 'max:40', Rule::unique('students', 'student_code')->ignore($id)],
            'name' => ['required', 'string', 'max:150'],
            'phone' => ['nullable', 'string', 'max:32'],
            'secondary_phone' => ['nullable', 'string', 'max:32'],
            'email' => ['nullable', 'email', 'max:150'],
            'status' => ['required', Rule::enum(StudentStatus::class)],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            foreach (['phone', 'secondary_phone'] as $field) {
                $val = $this->input($field);
                if ($val !== null && $val !== '') {
                    $res = PhoneNormalizer::normalize($val);
                    if (! $res['valid']) {
                        $validator->errors()->add($field, (string) $res['error']);
                    }
                }
            }
        });
    }
}
