<?php

namespace App\Http\Requests;

use App\Models\InstituteSetting;
use Illuminate\Foundation\Http\FormRequest;

class UpdateInstituteSettingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('update', InstituteSetting::current()) ?? false;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'institute_name' => ['required', 'string', 'max:200'],
            'address' => ['nullable', 'string', 'max:500'],
            'logo' => ['nullable', 'image', 'mimes:png,jpg,jpeg', 'max:2048'],
            'signatories' => ['required', 'array', 'min:1', 'max:6'],
            'signatories.*.name' => ['required', 'string', 'max:120'],
            'signatories.*.title' => ['required', 'string', 'max:120'],
            'signatories.*.order' => ['nullable', 'integer', 'min:1', 'max:10'],
            'signatories.*.signature_path' => ['nullable', 'string', 'max:255'],
            'signature_files' => ['nullable', 'array'],
            'signature_files.*' => ['nullable', 'image', 'mimes:png,jpg,jpeg', 'max:2048'],
            'certificate_eligibility' => ['nullable', 'array'],
            'certificate_eligibility.require_program_completed' => ['nullable', 'boolean'],
            'certificate_eligibility.require_final_passed_published' => ['nullable', 'boolean'],
            'certificate_eligibility.disallow_payment_hold' => ['nullable', 'boolean'],
            'certificate_eligibility.disallow_student_hold' => ['nullable', 'boolean'],
            'attendance_settings' => ['nullable', 'array'],
            'attendance_settings.edit_window_hours' => ['nullable', 'integer', 'min:0', 'max:720'],
            'attendance_settings.lock_teacher_after_edit_window' => ['nullable', 'boolean'],
            'attendance_settings.accounts_submission_due_day' => ['nullable', 'integer', 'min:1', 'max:28'],
            'attendance_settings.default_session_credit' => ['nullable', 'numeric', 'min:0.25', 'max:4'],
            'attendance_settings.round_precision' => ['nullable', 'integer', 'min:0', 'max:4'],
            'attendance_settings.round_mode' => ['nullable', 'in:none,half_up,half_down,half_even,ceil,floor'],
            'followup_settings' => ['nullable', 'array'],
            'followup_settings.low_attendance_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'followup_settings.consecutive_absences_threshold' => ['nullable', 'integer', 'min:1', 'max:30'],
            'followup_settings.absent_followup_threshold' => ['nullable', 'integer', 'min:1', 'max:30'],
            'followup_settings.auto_create_from_attendance' => ['nullable', 'boolean'],
            'followup_settings.auto_close_on_return' => ['nullable', 'boolean'],
            'followup_settings.return_present_sessions' => ['nullable', 'integer', 'min:1', 'max:10'],
            'followup_settings.in_app_notifications_enabled' => ['nullable', 'boolean'],
            'followup_settings.sms_enabled' => ['nullable', 'boolean'],
            'followup_settings.email_enabled' => ['nullable', 'boolean'],
            'activity_settings' => ['nullable', 'array'],
            'activity_settings.default_max_marks' => ['nullable', 'numeric', 'min:1', 'max:1000'],
            'activity_settings.late_grace_minutes' => ['nullable', 'integer', 'min:0', 'max:10080'],
            'activity_settings.late_penalty_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'activity_settings.include_homework_in_assignment_mapping' => ['nullable', 'boolean'],
            'activity_settings.mapping_round_precision' => ['nullable', 'integer', 'min:0', 'max:4'],
            'activity_settings.mapping_round_mode' => ['nullable', 'in:none,half_up,half_down,half_even,ceil,floor'],
            'activity_settings.risk_min_missing_activities' => ['nullable', 'integer', 'min:1', 'max:50'],
            'activity_settings.risk_logic_mode' => ['nullable', 'in:and,or'],
            'activity_settings.participation_attendance_weight' => ['nullable', 'numeric', 'min:0', 'max:1'],
            'activity_settings.participation_activity_weight' => ['nullable', 'numeric', 'min:0', 'max:1'],
            'activity_settings.composite_marks_weight' => ['nullable', 'numeric', 'min:0', 'max:1'],
            'activity_settings.composite_participation_weight' => ['nullable', 'numeric', 'min:0', 'max:1'],
            'activity_settings.top_bottom_limit' => ['nullable', 'integer', 'min:3', 'max:20'],
        ];
    }
}
