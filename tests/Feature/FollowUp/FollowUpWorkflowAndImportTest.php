<?php

use App\Domain\Notifications\Contracts\EmailAlertChannelInterface;
use App\Domain\Notifications\Contracts\SmsChannelInterface;
use App\Enums\AttendanceStatus;
use App\Enums\ClassSessionStatus;
use App\Enums\FollowUpCaseStatus;
use App\Enums\FollowUpOutcomeCode;
use App\Enums\UserRole;
use App\Models\Batch;
use App\Models\Enrollment;
use App\Models\FollowUpCase;
use App\Models\FollowUpLog;
use App\Models\Offering;
use App\Models\Program;
use App\Models\Semester;
use App\Models\Student;
use App\Models\Subject;
use App\Models\User;
use App\Support\Spreadsheets\XlsxWriter;
use Database\Seeders\InstituteSettingSeeder;
use Illuminate\Http\UploadedFile;

beforeEach(function () {
    $this->seed([InstituteSettingSeeder::class]);
});

test('absent threshold auto-opens follow-up case with in-app notification, keeps SMS/email off by default, and auto-closes on return', function () {
    $smsSpy = new class implements SmsChannelInterface
    {
        /** @var list<array{phone: string, message: string}> */
        public array $sent = [];

        public function send(string $phone, string $message, array $context = []): bool
        {
            $this->sent[] = ['phone' => $phone, 'message' => $message];

            return true;
        }
    };
    $emailSpy = new class implements EmailAlertChannelInterface
    {
        /** @var list<array{email: string, subject: string, body: string}> */
        public array $sent = [];

        public function send(string $email, string $subject, string $body, array $context = []): bool
        {
            $this->sent[] = ['email' => $email, 'subject' => $subject, 'body' => $body];

            return true;
        }
    };

    app()->instance(SmsChannelInterface::class, $smsSpy);
    app()->instance(EmailAlertChannelInterface::class, $emailSpy);

    $teacher = User::factory()->withRole(UserRole::Teacher)->create();
    $followUpUser = User::factory()->withRole(UserRole::FollowUpTeam)->create();
    $academic = User::factory()->withRole(UserRole::AcademicSection)->create();

    $program = Program::factory()->create(['code' => 'DSE']);
    $batch = Batch::factory()->create(['batch_number' => 970]);
    $semester = Semester::factory()->create();
    $subject = Subject::factory()->create();
    $offering = Offering::factory()->create([
        'batch_id' => $batch->id,
        'subject_id' => $subject->id,
        'semester_id' => $semester->id,
        'teacher_id' => $teacher->id,
    ]);

    $student = Student::factory()->create([
        'student_code' => 'DSE-260970-01',
        'name' => 'Threshold Test Learner',
        'phone' => '01755551111',
        'email' => 'learner970@example.invalid',
    ]);
    $enrollment = Enrollment::factory()->create([
        'student_id' => $student->id,
        'batch_id' => $batch->id,
        'program_id' => $program->id,
    ]);

    // Configure threshold = 2, auto_create = true, auto_close = true, sms/email OFF
    $this->actingAs($academic)->post(route('institute.update'), [
        'institute_name' => 'DIPTI Campus',
        'address' => 'Dhaka',
        'signatories' => [['name' => 'Director', 'title' => 'Director', 'order' => 1]],
        'followup_settings' => [
            'low_attendance_percent' => 75,
            'consecutive_absences_threshold' => 2,
            'absent_followup_threshold' => 2,
            'return_present_sessions' => 1,
            'auto_create_from_attendance' => '1',
            'auto_close_on_return' => '1',
            'in_app_notifications_enabled' => '1',
            'sms_enabled' => '0',
            'email_enabled' => '0',
        ],
    ])->assertRedirect();

    // Session 1 (Absent): count = 1 < 2 -> no case yet
    $this->actingAs($teacher)->postJson(route('attendance.sessions.store', $offering), [
        'session_date' => '2026-11-01',
        'session_number' => 1,
        'status' => ClassSessionStatus::Held->value,
    ])->assertCreated();
    $s1 = $offering->classSessions()->where('session_number', 1)->firstOrFail();
    $this->actingAs($teacher)->postJson(route('attendance.sessions.save', $s1), [
        'entries' => [['enrollment_id' => $enrollment->id, 'status' => AttendanceStatus::Absent->value]],
    ])->assertOk();
    expect(FollowUpCase::query()->count())->toBe(0);

    // Session 2 (Absent): count = 2 >= 2 -> auto-opens case + in-app notification + zero SMS/email
    $this->actingAs($teacher)->postJson(route('attendance.sessions.store', $offering), [
        'session_date' => '2026-11-04',
        'session_number' => 2,
        'status' => ClassSessionStatus::Held->value,
    ])->assertCreated();
    $s2 = $offering->classSessions()->where('session_number', 2)->firstOrFail();
    $this->actingAs($teacher)->postJson(route('attendance.sessions.save', $s2), [
        'entries' => [['enrollment_id' => $enrollment->id, 'status' => AttendanceStatus::Absent->value]],
    ])->assertOk();

    $case1 = FollowUpCase::query()->firstOrFail();
    expect($case1->student_id)->toBe($student->id)
        ->and($case1->status)->toBe(FollowUpCaseStatus::Open)
        ->and($case1->trigger_type)->toBe('auto_absent_threshold')
        ->and($case1->absent_count)->toBe(2)
        ->and($followUpUser->fresh()?->unreadNotifications()->count())->toBe(1)
        ->and($smsSpy->sent)->toBeEmpty()
        ->and($emailSpy->sent)->toBeEmpty();

    // Session 3 (Present on 2026-11-08): student returns -> auto-closes Case 1 cleanly
    $this->actingAs($teacher)->postJson(route('attendance.sessions.store', $offering), [
        'session_date' => '2026-11-08',
        'session_number' => 3,
        'status' => ClassSessionStatus::Held->value,
    ])->assertCreated();
    $s3 = $offering->classSessions()->where('session_number', 3)->firstOrFail();
    $this->actingAs($teacher)->postJson(route('attendance.sessions.save', $s3), [
        'entries' => [['enrollment_id' => $enrollment->id, 'status' => AttendanceStatus::Present->value]],
    ])->assertOk();

    expect($case1->fresh()?->status)->toBe(FollowUpCaseStatus::Resolved)
        ->and($case1->fresh()?->auto_closed)->toBeTrue();

    // Turn auto_close_on_return OFF + SMS/Email gateways ON -> next 2 absences open Case 2 and dispatch SMS & Email; returning does NOT auto-close Case 2
    $this->actingAs($academic)->post(route('institute.update'), [
        'institute_name' => 'DIPTI Campus',
        'address' => 'Dhaka',
        'signatories' => [['name' => 'Director', 'title' => 'Director', 'order' => 1]],
        'followup_settings' => [
            'absent_followup_threshold' => 2,
            'auto_create_from_attendance' => '1',
            'auto_close_on_return' => '0',
            'in_app_notifications_enabled' => '1',
            'sms_enabled' => '1',
            'email_enabled' => '1',
        ],
    ])->assertRedirect();

    foreach ([4 => '2026-11-10', 5 => '2026-11-12'] as $num => $date) {
        $this->actingAs($teacher)->postJson(route('attendance.sessions.store', $offering), [
            'session_date' => $date,
            'session_number' => $num,
            'status' => ClassSessionStatus::Held->value,
        ])->assertCreated();
        $sess = $offering->classSessions()->where('session_number', $num)->firstOrFail();
        $this->actingAs($teacher)->postJson(route('attendance.sessions.save', $sess), [
            'entries' => [['enrollment_id' => $enrollment->id, 'status' => AttendanceStatus::Absent->value]],
        ])->assertOk();
    }

    $case2 = FollowUpCase::query()->where('id', '!=', $case1->id)->firstOrFail();
    expect($case2->status)->toBe(FollowUpCaseStatus::Open)
        ->and($smsSpy->sent)->toHaveCount(1)
        ->and($emailSpy->sent)->toHaveCount(1);

    // Session 6 Present while auto_close_on_return is disabled -> stays Open
    $this->actingAs($teacher)->postJson(route('attendance.sessions.store', $offering), [
        'session_date' => '2026-11-15',
        'session_number' => 6,
        'status' => ClassSessionStatus::Held->value,
    ])->assertCreated();

    expect($case2->fresh()?->status)->toBe(FollowUpCaseStatus::Open);

    // Mark notification read via HTTP endpoint
    $notif = $followUpUser->unreadNotifications()->firstOrFail();
    $this->actingAs($followUpUser)->post(route('notifications.read', $notif->id))->assertRedirect();
    expect($notif->fresh()?->read_at)->not->toBeNull();
});

test('follow-up logs accept Bangla/English UTF-8 remarks, enforce RBAC, and import legacy Follow Up sheets idempotently', function () {
    $followUpUser = User::factory()->withRole(UserRole::FollowUpTeam)->create();
    $accounts = User::factory()->withRole(UserRole::Accounts)->create();
    $otherTeacher = User::factory()->withRole(UserRole::Teacher)->create();

    $student1 = Student::factory()->create(['student_code' => 'DSE-260980-01', 'name' => 'Synthetic Legacy One', 'phone' => '01722223333']);
    $student2 = Student::factory()->create(['student_code' => 'DSE-260980-02', 'name' => 'Synthetic Legacy Two', 'phone' => '01744445555']);
    $program = Program::factory()->create(['code' => 'DSE']);
    $batch = Batch::factory()->create(['batch_number' => 980]);
    Enrollment::factory()->create(['student_id' => $student1->id, 'batch_id' => $batch->id, 'program_id' => $program->id]);
    Enrollment::factory()->create(['student_id' => $student2->id, 'batch_id' => $batch->id, 'program_id' => $program->id]);

    // Build anonymized legacy workbook with:
    // - Dedicated Row 2 Follow Up sheet (Banglish + Bangla + English remarks)
    // - Headerless Row 3 Follow Up sheet with swapped Name/ID columns & Excel serial date
    // - Attendance-clone Follow Up sheet (skipped cleanly)
    $row2Sheet = [
        ['SL', null, null, null, 'Date:10-08-2026', 'Date:23/08/2026'],
        ['SL', 'Student ID', 'Students Name', 'Contact Number', 'Remarks', 'Remarks'],
        [1, 'DSE-260980-01', 'Synthetic Legacy One', 1722223333, 'Not Received', 'WAN: Next class থেকে উপস্থিত থাকবে'],
        [2, 'DSE-260980-02', 'Synthetic Legacy Two', 1744445555, 'continue korbe na, drop'],
    ];

    $headerlessSheet = [
        [],
        [],
        [null, null, null, null, '27/9/26', 46122],
        [null, 'Synthetic Legacy One', 'DSE-260980-01', '01722223333', 'guardian er sathe kotha hoiche', 'ACS late fee issue'],
    ];

    $clonedAttendanceFollowUp = array_fill(0, 13, []);
    $clonedAttendanceFollowUp[11] = ['SL', 'Student Name', 'ID', 'Cell no', 'Email', 'Class Status', 'Accounts Status', 1, 2];

    $binary = (new XlsxWriter)->toBinary([
        ['name' => 'Follow UP Django', 'rows' => $row2Sheet],
        ['name' => 'Follow Up Max-E', 'rows' => $headerlessSheet],
        ['name' => 'Follow Up NodeJs', 'rows' => $clonedAttendanceFollowUp],
    ]);

    $tmp = tempnam(sys_get_temp_dir(), 'fu_fixture_');
    file_put_contents((string) $tmp, $binary);
    $file = new UploadedFile((string) $tmp, 'legacy-followup.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);

    // Accounts & Teachers cannot import or mutate follow-ups
    $this->actingAs($accounts)->postJson(route('follow-ups.import.preview'), ['file' => $file])->assertForbidden();
    $this->actingAs($otherTeacher)->postJson(route('follow-ups.import.preview'), ['file' => $file])->assertForbidden();

    // Preview legacy import
    $preview = $this->actingAs($followUpUser)->postJson(route('follow-ups.import.preview'), ['file' => $file])
        ->assertOk()
        ->json();

    expect($preview['follow_up_sheets'])->toHaveCount(3)
        ->and($preview['skipped_sheets'])->toHaveCount(1)
        ->and($preview['matched_count'])->toBe(3)
        ->and($preview['logs_detected'])->toBe(5);

    // Commit legacy import & verify idempotency on repeat import
    $this->actingAs($followUpUser)->postJson(route('follow-ups.import.commit'), ['file' => $file])
        ->assertOk()
        ->assertJsonPath('cases_created', 2)
        ->assertJsonPath('logs_created', 5)
        ->assertJsonPath('logs_skipped_duplicate', 0);

    $this->actingAs($followUpUser)->postJson(route('follow-ups.import.commit'), ['file' => $file])
        ->assertOk()
        ->assertJsonPath('cases_created', 0)
        ->assertJsonPath('logs_created', 0)
        ->assertJsonPath('logs_skipped_duplicate', 5);

    $caseStu1 = FollowUpCase::query()->where('student_id', $student1->id)->firstOrFail();
    $caseStu2 = FollowUpCase::query()->where('student_id', $student2->id)->firstOrFail();

    expect($caseStu1->status)->toBe(FollowUpCaseStatus::InProgress)
        ->and($caseStu2->status)->toBe(FollowUpCaseStatus::DropOutRisk)
        ->and(FollowUpLog::query()->where('follow_up_case_id', $caseStu1->id)->where('outcome_code', FollowUpOutcomeCode::Phr->value)->exists())->toBeTrue()
        ->and(FollowUpLog::query()->where('follow_up_case_id', $caseStu1->id)->where('outcome_code', FollowUpOutcomeCode::Wan->value)->exists())->toBeTrue()
        ->and(FollowUpLog::query()->where('follow_up_case_id', $caseStu1->id)->where('outcome_code', FollowUpOutcomeCode::Crs->value)->exists())->toBeTrue()
        ->and(FollowUpLog::query()->where('follow_up_case_id', $caseStu1->id)->where('outcome_code', FollowUpOutcomeCode::Acs->value)->exists())->toBeTrue();

    // Follow-Up user adds manual Bangla/English dated call log
    $this->actingAs($followUpUser)->postJson(route('follow-ups.logs.store', $caseStu1), [
        'logged_at' => '2026-11-28',
        'outcome_code' => FollowUpOutcomeCode::Wan->value,
        'remarks' => 'শিক্ষার্থী শুক্রবারের ক্লাসে যোগ দেবে (confirmed with guardian).',
        'next_action_date' => '2026-12-01',
    ])->assertCreated();

    expect($caseStu1->fresh()?->logs()->where('remarks', 'like', '%শিক্ষার্থী শুক্রবারের%')->exists())->toBeTrue();

    // Accounts read-only cannot open case or add logs; Teacher cannot open unrelated case
    $this->actingAs($accounts)->get(route('follow-ups.show', $caseStu1))->assertOk();
    $this->actingAs($accounts)->postJson(route('follow-ups.logs.store', $caseStu1), [
        'logged_at' => '2026-11-28',
        'outcome_code' => FollowUpOutcomeCode::Sas->value,
        'remarks' => 'Should forbid',
    ])->assertForbidden();
    $this->actingAs($otherTeacher)->get(route('follow-ups.show', $caseStu1))->assertForbidden();

    @unlink((string) $tmp);
});
