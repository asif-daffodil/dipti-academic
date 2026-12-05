<?php

return [
    'pdf' => [
        /*
         * Supported drivers: "auto", "dompdf", "pure_php".
         * "auto" uses Dompdf when barryvdh/laravel-dompdf is installed, otherwise PurePhpPdfRenderer.
         */
        'driver' => env('ACADEMIC_PDF_DRIVER', 'auto'),
        'font_family' => env('ACADEMIC_PDF_FONT', 'DejaVu Sans'),
    ],

    'transcripts' => [
        'prefix' => env('ACADEMIC_TRANSCRIPT_PREFIX', 'TR'),
        'storage_disk' => env('ACADEMIC_TRANSCRIPTS_DISK', 'local'),
        'storage_directory' => 'transcripts',
    ],

    'certificates' => [
        'prefix' => env('ACADEMIC_CERTIFICATE_PREFIX', 'CERT'),
        'storage_disk' => env('ACADEMIC_CERTIFICATES_DISK', 'local'),
        'storage_directory' => 'certificates',
        'code_length' => 16,
        'hmac_secret' => env('CERTIFICATE_HMAC_SECRET'),
        'verify_rate_limit_per_minute' => (int) env('CERTIFICATE_VERIFY_RATE_LIMIT', 15),
        'eligibility' => [
            'require_program_completed' => true,
            'require_final_passed_published' => true,
            'disallow_payment_hold' => true,
            'disallow_student_hold' => true,
        ],
    ],

    'attendance' => [
        'edit_window_hours' => (int) env('ACADEMIC_ATTENDANCE_EDIT_WINDOW_HOURS', 48),
        'lock_teacher_after_edit_window' => (bool) env('ACADEMIC_ATTENDANCE_LOCK_TEACHER_AFTER_WINDOW', false),
        'accounts_submission_due_day' => (int) env('ACADEMIC_ATTENDANCE_DUE_DAY', 10),
        'accounts_deadline_mode' => 'following_month',
        'default_session_credit' => 1.0,
        'default_duration_minutes' => 120,
        'late_credit_factor' => 1.0,
        'excused_credit_factor' => 1.0,
        'formula' => 'credit_ratio',
        'round_precision' => 0,
        'round_mode' => 'half_up',
    ],

    'results' => [
        'pass_statuses' => ['PASS', 'FAIL', 'ENA', 'DO', 'BT', 'ANS'],
    ],

    'reports' => [
        'low_attendance_percent' => (float) env('ACADEMIC_LOW_ATTENDANCE_PERCENT', 75.0),
        'consecutive_absences_threshold' => (int) env('ACADEMIC_CONSECUTIVE_ABSENCES', 3),
        'absent_followup_threshold' => (int) env('ACADEMIC_ABSENT_FOLLOWUP_THRESHOLD', 2),
    ],

    'followup' => [
        'auto_create_from_attendance' => true,
        'auto_close_on_return' => true,
        'return_present_sessions' => 1,
        'in_app_notifications_enabled' => true,
        'sms_enabled' => (bool) env('ACADEMIC_FOLLOWUP_SMS_ENABLED', false),
        'email_enabled' => (bool) env('ACADEMIC_FOLLOWUP_EMAIL_ENABLED', false),
    ],

    'activities' => [
        'default_max_marks' => 10.0,
        'late_grace_minutes' => (int) env('ACADEMIC_ACTIVITY_LATE_GRACE_MINUTES', 0),
        'late_penalty_percent' => (float) env('ACADEMIC_ACTIVITY_LATE_PENALTY_PERCENT', 0.0),
        'include_homework_in_assignment_mapping' => true,
        'mapping_round_precision' => 0,
        'mapping_round_mode' => 'half_up',
        'risk_min_missing_activities' => (int) env('ACADEMIC_RISK_MIN_MISSING_ACTIVITIES', 1),
        'risk_logic_mode' => env('ACADEMIC_RISK_LOGIC_MODE', 'and'),
        'participation_attendance_weight' => 0.5,
        'participation_activity_weight' => 0.5,
        'composite_marks_weight' => 0.6,
        'composite_participation_weight' => 0.4,
        'top_bottom_limit' => 5,
    ],
];
