<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateInstituteSettingRequest;
use App\Models\InstituteSetting;
use App\Support\AuditContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class InstituteSettingController extends Controller
{
    public function edit(): Response
    {
        $setting = InstituteSetting::current();
        Gate::authorize('view', $setting);

        return Inertia::render('settings/institute', [
            'setting' => $setting,
            'resolvedEligibility' => $setting->resolvedCertificateEligibility(),
            'resolvedAttendanceSettings' => $setting->resolvedAttendanceSettings(),
            'resolvedFollowupSettings' => $setting->resolvedFollowupSettings(),
            'resolvedActivitySettings' => $setting->resolvedActivitySettings(),
        ]);
    }

    public function update(UpdateInstituteSettingRequest $request): RedirectResponse
    {
        $setting = InstituteSetting::current();
        $data = $request->validated();
        $disk = (string) config('academic.transcripts.storage_disk', 'local');

        $logoPath = $setting->logo_path;
        if ($request->hasFile('logo')) {
            /** @var UploadedFile $logo */
            $logo = $request->file('logo');
            $storedLogo = $logo->store('institute', $disk);
            if (is_string($storedLogo)) {
                $logoPath = $storedLogo;
            }
        }

        $signatories = [];
        foreach ($data['signatories'] as $index => $sig) {
            $sigPath = $sig['signature_path'] ?? null;
            if ($request->hasFile("signature_files.{$index}")) {
                /** @var UploadedFile $sigFile */
                $sigFile = $request->file("signature_files.{$index}");
                $storedSig = $sigFile->store('institute/signatures', $disk);
                if (is_string($storedSig)) {
                    $sigPath = $storedSig;
                }
            }

            $signatories[] = [
                'name' => (string) $sig['name'],
                'title' => (string) $sig['title'],
                'order' => (int) ($sig['order'] ?? ($index + 1)),
                'signature_path' => is_string($sigPath) && $sigPath !== '' ? $sigPath : null,
            ];
        }

        $eligibility = $setting->certificate_eligibility ?? $setting->resolvedCertificateEligibility();
        if (isset($data['certificate_eligibility']) && is_array($data['certificate_eligibility'])) {
            $incoming = $data['certificate_eligibility'];
            $eligibility = [
                'require_program_completed' => (bool) ($incoming['require_program_completed'] ?? $eligibility['require_program_completed'] ?? true),
                'require_final_passed_published' => (bool) ($incoming['require_final_passed_published'] ?? $eligibility['require_final_passed_published'] ?? true),
                'disallow_payment_hold' => (bool) ($incoming['disallow_payment_hold'] ?? $eligibility['disallow_payment_hold'] ?? true),
                'disallow_student_hold' => (bool) ($incoming['disallow_student_hold'] ?? $eligibility['disallow_student_hold'] ?? true),
            ];
        }

        $attendanceSettings = $setting->resolvedAttendanceSettings();
        if (isset($data['attendance_settings']) && is_array($data['attendance_settings'])) {
            $incomingAtt = $data['attendance_settings'];
            $attendanceSettings = [
                ...$attendanceSettings,
                'edit_window_hours' => (int) ($incomingAtt['edit_window_hours'] ?? $attendanceSettings['edit_window_hours']),
                'lock_teacher_after_edit_window' => (bool) ($incomingAtt['lock_teacher_after_edit_window'] ?? $attendanceSettings['lock_teacher_after_edit_window']),
                'accounts_submission_due_day' => (int) ($incomingAtt['accounts_submission_due_day'] ?? $attendanceSettings['accounts_submission_due_day']),
                'default_session_credit' => (float) ($incomingAtt['default_session_credit'] ?? $attendanceSettings['default_session_credit']),
                'round_precision' => (int) ($incomingAtt['round_precision'] ?? $attendanceSettings['round_precision']),
                'round_mode' => (string) ($incomingAtt['round_mode'] ?? $attendanceSettings['round_mode']),
            ];
        }

        $followupSettings = $setting->resolvedFollowupSettings();
        if (isset($data['followup_settings']) && is_array($data['followup_settings'])) {
            $incomingFu = $data['followup_settings'];
            $followupSettings = [
                'low_attendance_percent' => (float) ($incomingFu['low_attendance_percent'] ?? $followupSettings['low_attendance_percent']),
                'consecutive_absences_threshold' => (int) ($incomingFu['consecutive_absences_threshold'] ?? $followupSettings['consecutive_absences_threshold']),
                'absent_followup_threshold' => (int) ($incomingFu['absent_followup_threshold'] ?? $followupSettings['absent_followup_threshold']),
                'auto_create_from_attendance' => (bool) ($incomingFu['auto_create_from_attendance'] ?? $followupSettings['auto_create_from_attendance']),
                'auto_close_on_return' => (bool) ($incomingFu['auto_close_on_return'] ?? $followupSettings['auto_close_on_return']),
                'return_present_sessions' => (int) ($incomingFu['return_present_sessions'] ?? $followupSettings['return_present_sessions']),
                'in_app_notifications_enabled' => (bool) ($incomingFu['in_app_notifications_enabled'] ?? $followupSettings['in_app_notifications_enabled']),
                'sms_enabled' => (bool) ($incomingFu['sms_enabled'] ?? $followupSettings['sms_enabled']),
                'email_enabled' => (bool) ($incomingFu['email_enabled'] ?? $followupSettings['email_enabled']),
            ];
        }

        $activitySettings = $setting->resolvedActivitySettings();
        if (isset($data['activity_settings']) && is_array($data['activity_settings'])) {
            $incomingAct = $data['activity_settings'];
            $activitySettings = [
                'default_max_marks' => (float) ($incomingAct['default_max_marks'] ?? $activitySettings['default_max_marks']),
                'late_grace_minutes' => (int) ($incomingAct['late_grace_minutes'] ?? $activitySettings['late_grace_minutes']),
                'late_penalty_percent' => (float) ($incomingAct['late_penalty_percent'] ?? $activitySettings['late_penalty_percent']),
                'include_homework_in_assignment_mapping' => (bool) ($incomingAct['include_homework_in_assignment_mapping'] ?? $activitySettings['include_homework_in_assignment_mapping']),
                'mapping_round_precision' => (int) ($incomingAct['mapping_round_precision'] ?? $activitySettings['mapping_round_precision']),
                'mapping_round_mode' => (string) ($incomingAct['mapping_round_mode'] ?? $activitySettings['mapping_round_mode']),
                'risk_min_missing_activities' => (int) ($incomingAct['risk_min_missing_activities'] ?? $activitySettings['risk_min_missing_activities']),
                'risk_logic_mode' => (string) ($incomingAct['risk_logic_mode'] ?? $activitySettings['risk_logic_mode']),
                'participation_attendance_weight' => (float) ($incomingAct['participation_attendance_weight'] ?? $activitySettings['participation_attendance_weight']),
                'participation_activity_weight' => (float) ($incomingAct['participation_activity_weight'] ?? $activitySettings['participation_activity_weight']),
                'composite_marks_weight' => (float) ($incomingAct['composite_marks_weight'] ?? $activitySettings['composite_marks_weight']),
                'composite_participation_weight' => (float) ($incomingAct['composite_participation_weight'] ?? $activitySettings['composite_participation_weight']),
                'top_bottom_limit' => (int) ($incomingAct['top_bottom_limit'] ?? $activitySettings['top_bottom_limit']),
            ];
        }

        AuditContext::run('Updated institute profile and signatories', function () use ($setting, $data, $logoPath, $signatories, $eligibility, $attendanceSettings, $followupSettings, $activitySettings): void {
            $setting->update([
                'institute_name' => (string) $data['institute_name'],
                'address' => $data['address'] ?? null,
                'logo_path' => $logoPath,
                'signatories' => $signatories,
                'certificate_eligibility' => $eligibility,
                'attendance_settings' => $attendanceSettings,
                'followup_settings' => $followupSettings,
                'activity_settings' => $activitySettings,
            ]);
        });

        return back()->with('success', 'Institute settings updated successfully.');
    }
}
