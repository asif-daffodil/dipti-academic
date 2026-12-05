<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $institute_name
 * @property string|null $address
 * @property string|null $logo_path
 * @property list<array{name: string, title: string, signature_path: string|null, order?: int}>|null $signatories
 * @property array{
 *     require_program_completed?: bool,
 *     require_final_passed_published?: bool,
 *     disallow_payment_hold?: bool,
 *     disallow_student_hold?: bool
 * }|null $certificate_eligibility
 * @property array<string, mixed>|null $attendance_settings
 * @property array<string, mixed>|null $followup_settings
 * @property array<string, mixed>|null $activity_settings
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'institute_name',
    'address',
    'logo_path',
    'signatories',
    'certificate_eligibility',
    'attendance_settings',
    'followup_settings',
    'activity_settings',
])]
class InstituteSetting extends Model
{
    use Auditable;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'signatories' => 'array',
            'certificate_eligibility' => 'array',
            'attendance_settings' => 'array',
            'followup_settings' => 'array',
            'activity_settings' => 'array',
        ];
    }

    /**
     * Resolve active certificate eligibility rules merging DB settings with config defaults.
     *
     * @return array{
     *     require_program_completed: bool,
     *     require_final_passed_published: bool,
     *     disallow_payment_hold: bool,
     *     disallow_student_hold: bool
     * }
     */
    public function resolvedCertificateEligibility(): array
    {
        /** @var array<string, mixed> $defaults */
        $defaults = config('academic.certificates.eligibility', []);
        $overrides = $this->certificate_eligibility ?? [];

        return [
            'require_program_completed' => (bool) ($overrides['require_program_completed'] ?? $defaults['require_program_completed'] ?? true),
            'require_final_passed_published' => (bool) ($overrides['require_final_passed_published'] ?? $defaults['require_final_passed_published'] ?? true),
            'disallow_payment_hold' => (bool) ($overrides['disallow_payment_hold'] ?? $defaults['disallow_payment_hold'] ?? true),
            'disallow_student_hold' => (bool) ($overrides['disallow_student_hold'] ?? $defaults['disallow_student_hold'] ?? true),
        ];
    }

    /**
     * Resolve active attendance configuration merging DB settings with config defaults.
     *
     * @return array{
     *     edit_window_hours: int,
     *     lock_teacher_after_edit_window: bool,
     *     accounts_submission_due_day: int,
     *     accounts_deadline_mode: string,
     *     default_session_credit: float,
     *     default_duration_minutes: int,
     *     late_credit_factor: float,
     *     excused_credit_factor: float,
     *     formula: string,
     *     round_precision: int,
     *     round_mode: string
     * }
     */
    public function resolvedAttendanceSettings(): array
    {
        /** @var array<string, mixed> $defaults */
        $defaults = config('academic.attendance', []);
        $overrides = $this->attendance_settings ?? [];

        return [
            'edit_window_hours' => max(0, (int) ($overrides['edit_window_hours'] ?? $defaults['edit_window_hours'] ?? 48)),
            'lock_teacher_after_edit_window' => (bool) ($overrides['lock_teacher_after_edit_window'] ?? $defaults['lock_teacher_after_edit_window'] ?? false),
            'accounts_submission_due_day' => max(1, min(28, (int) ($overrides['accounts_submission_due_day'] ?? $defaults['accounts_submission_due_day'] ?? 10))),
            'accounts_deadline_mode' => (string) ($overrides['accounts_deadline_mode'] ?? $defaults['accounts_deadline_mode'] ?? 'following_month'),
            'default_session_credit' => max(0.25, (float) ($overrides['default_session_credit'] ?? $defaults['default_session_credit'] ?? 1.0)),
            'default_duration_minutes' => max(15, (int) ($overrides['default_duration_minutes'] ?? $defaults['default_duration_minutes'] ?? 120)),
            'late_credit_factor' => max(0.0, min(1.0, (float) ($overrides['late_credit_factor'] ?? $defaults['late_credit_factor'] ?? 1.0))),
            'excused_credit_factor' => max(0.0, min(1.0, (float) ($overrides['excused_credit_factor'] ?? $defaults['excused_credit_factor'] ?? 1.0))),
            'formula' => (string) ($overrides['formula'] ?? $defaults['formula'] ?? 'credit_ratio'),
            'round_precision' => max(0, min(4, (int) ($overrides['round_precision'] ?? $defaults['round_precision'] ?? 0))),
            'round_mode' => (string) ($overrides['round_mode'] ?? $defaults['round_mode'] ?? 'half_up'),
        ];
    }

    /**
     * Resolve configurable report thresholds, auto-close behavior, and notification toggles.
     *
     * @return array{
     *     low_attendance_percent: float,
     *     consecutive_absences_threshold: int,
     *     absent_followup_threshold: int,
     *     auto_create_from_attendance: bool,
     *     auto_close_on_return: bool,
     *     return_present_sessions: int,
     *     in_app_notifications_enabled: bool,
     *     sms_enabled: bool,
     *     email_enabled: bool
     * }
     */
    public function resolvedFollowupSettings(): array
    {
        /** @var array<string, mixed> $reportDefaults */
        $reportDefaults = config('academic.reports', []);
        /** @var array<string, mixed> $followupDefaults */
        $followupDefaults = config('academic.followup', []);
        $overrides = $this->followup_settings ?? [];

        return [
            'low_attendance_percent' => max(0.0, min(100.0, (float) ($overrides['low_attendance_percent'] ?? $reportDefaults['low_attendance_percent'] ?? 75.0))),
            'consecutive_absences_threshold' => max(1, (int) ($overrides['consecutive_absences_threshold'] ?? $reportDefaults['consecutive_absences_threshold'] ?? 3)),
            'absent_followup_threshold' => max(1, (int) ($overrides['absent_followup_threshold'] ?? $reportDefaults['absent_followup_threshold'] ?? 2)),
            'auto_create_from_attendance' => (bool) ($overrides['auto_create_from_attendance'] ?? $followupDefaults['auto_create_from_attendance'] ?? true),
            'auto_close_on_return' => (bool) ($overrides['auto_close_on_return'] ?? $followupDefaults['auto_close_on_return'] ?? true),
            'return_present_sessions' => max(1, (int) ($overrides['return_present_sessions'] ?? $followupDefaults['return_present_sessions'] ?? 1)),
            'in_app_notifications_enabled' => (bool) ($overrides['in_app_notifications_enabled'] ?? $followupDefaults['in_app_notifications_enabled'] ?? true),
            'sms_enabled' => (bool) ($overrides['sms_enabled'] ?? $followupDefaults['sms_enabled'] ?? false),
            'email_enabled' => (bool) ($overrides['email_enabled'] ?? $followupDefaults['email_enabled'] ?? false),
        ];
    }

    /**
     * Resolve configurable class activity, lateness, component-mapping, and risk-flag settings.
     *
     * @return array{
     *     default_max_marks: float,
     *     late_grace_minutes: int,
     *     late_penalty_percent: float,
     *     include_homework_in_assignment_mapping: bool,
     *     mapping_round_precision: int,
     *     mapping_round_mode: string,
     *     risk_min_missing_activities: int,
     *     risk_logic_mode: string,
     *     participation_attendance_weight: float,
     *     participation_activity_weight: float,
     *     composite_marks_weight: float,
     *     composite_participation_weight: float,
     *     top_bottom_limit: int
     * }
     */
    public function resolvedActivitySettings(): array
    {
        /** @var array<string, mixed> $defaults */
        $defaults = config('academic.activities', []);
        $overrides = $this->activity_settings ?? [];
        $logicMode = (string) ($overrides['risk_logic_mode'] ?? $defaults['risk_logic_mode'] ?? 'and');

        return [
            'default_max_marks' => max(1.0, (float) ($overrides['default_max_marks'] ?? $defaults['default_max_marks'] ?? 10.0)),
            'late_grace_minutes' => max(0, (int) ($overrides['late_grace_minutes'] ?? $defaults['late_grace_minutes'] ?? 0)),
            'late_penalty_percent' => max(0.0, min(100.0, (float) ($overrides['late_penalty_percent'] ?? $defaults['late_penalty_percent'] ?? 0.0))),
            'include_homework_in_assignment_mapping' => (bool) ($overrides['include_homework_in_assignment_mapping'] ?? $defaults['include_homework_in_assignment_mapping'] ?? true),
            'mapping_round_precision' => max(0, min(4, (int) ($overrides['mapping_round_precision'] ?? $defaults['mapping_round_precision'] ?? 0))),
            'mapping_round_mode' => (string) ($overrides['mapping_round_mode'] ?? $defaults['mapping_round_mode'] ?? 'half_up'),
            'risk_min_missing_activities' => max(1, (int) ($overrides['risk_min_missing_activities'] ?? $defaults['risk_min_missing_activities'] ?? 1)),
            'risk_logic_mode' => in_array($logicMode, ['and', 'or'], true) ? $logicMode : 'and',
            'participation_attendance_weight' => max(0.0, min(1.0, (float) ($overrides['participation_attendance_weight'] ?? $defaults['participation_attendance_weight'] ?? 0.5))),
            'participation_activity_weight' => max(0.0, min(1.0, (float) ($overrides['participation_activity_weight'] ?? $defaults['participation_activity_weight'] ?? 0.5))),
            'composite_marks_weight' => max(0.0, min(1.0, (float) ($overrides['composite_marks_weight'] ?? $defaults['composite_marks_weight'] ?? 0.6))),
            'composite_participation_weight' => max(0.0, min(1.0, (float) ($overrides['composite_participation_weight'] ?? $defaults['composite_participation_weight'] ?? 0.4))),
            'top_bottom_limit' => max(3, min(20, (int) ($overrides['top_bottom_limit'] ?? $defaults['top_bottom_limit'] ?? 5))),
        ];
    }

    public static function current(): self
    {
        $existing = self::query()->first();
        if ($existing instanceof self) {
            return $existing;
        }

        return self::query()->create([
            'institute_name' => 'Daffodil International Professional Training Institute (DIPTI)',
            'address' => 'Dhaka, Bangladesh',
            'signatories' => [
                ['name' => 'Course Coordinator', 'title' => 'Course Coordinator', 'signature_path' => null, 'order' => 1],
                ['name' => 'Deputy Academic Director', 'title' => 'Deputy Academic Director', 'signature_path' => null, 'order' => 2],
                ['name' => 'Executive Director', 'title' => 'Executive Director', 'signature_path' => null, 'order' => 3],
            ],
            'certificate_eligibility' => config('academic.certificates.eligibility'),
            'attendance_settings' => config('academic.attendance'),
            'followup_settings' => [
                ...config('academic.reports'),
                ...config('academic.followup'),
            ],
            'activity_settings' => config('academic.activities'),
        ]);
    }
}
