<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Saved institute settings override the config defaults, so move them to the one-week teacher edit window.
     */
    public function up(): void
    {
        $this->updateAttendanceSettings(168, true);
    }

    public function down(): void
    {
        $this->updateAttendanceSettings(48, false);
    }

    private function updateAttendanceSettings(int $editWindowHours, bool $lockTeacher): void
    {
        $rows = DB::table('institute_settings')->whereNotNull('attendance_settings')->get(['id', 'attendance_settings']);

        foreach ($rows as $row) {
            /** @var array<string, mixed> $settings */
            $settings = json_decode((string) $row->attendance_settings, true) ?? [];
            unset($settings['accounts_submission_due_day'], $settings['accounts_deadline_mode']);

            DB::table('institute_settings')->where('id', $row->id)->update([
                'attendance_settings' => json_encode([
                    ...$settings,
                    'edit_window_hours' => $editWindowHours,
                    'lock_teacher_after_edit_window' => $lockTeacher,
                ]),
            ]);
        }
    }
};
