<?php

use App\Enums\AttendanceStatus;
use App\Enums\ClassSessionStatus;
use App\Enums\EnrollmentStatus;
use App\Enums\MonthlySubmissionStatus;
use App\Enums\UserRole;
use App\Models\AssessmentMark;
use App\Models\AssessmentScheme;
use App\Models\AttendanceMonthlySubmission;
use App\Models\AttendanceRecord;
use App\Models\AuditLog;
use App\Models\Batch;
use App\Models\ClassSession;
use App\Models\Enrollment;
use App\Models\Offering;
use App\Models\Program;
use App\Models\Semester;
use App\Models\Subject;
use App\Models\User;
use Database\Seeders\AssessmentSchemeSeeder;
use Database\Seeders\InstituteSettingSeeder;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia;

beforeEach(function () {
    $this->seed([
        AssessmentSchemeSeeder::class,
        InstituteSettingSeeder::class,
    ]);
});

afterEach(function () {
    Carbon::setTestNow();
});

test('teacher can capture default-present sessions, bulk update, remarks, and derive Total/BT/Dout counters with RBAC isolation', function () {
    $teacherA = User::factory()->withRole(UserRole::Teacher)->create();
    $teacherB = User::factory()->withRole(UserRole::Teacher)->create();
    $accounts = User::factory()->withRole(UserRole::Accounts)->create();
    $followUp = User::factory()->withRole(UserRole::FollowUpTeam)->create();

    $program = Program::factory()->create(['code' => 'DSE']);
    $batch = Batch::factory()->create(['batch_number' => 941, 'label' => 'Batch 941']);
    $priorBatch = Batch::factory()->create(['batch_number' => 940, 'label' => 'Batch 940']);
    $semester = Semester::factory()->create(['code' => 'SEM-2', 'name' => '2nd Semester', 'sequence_order' => 2]);
    $subject = Subject::factory()->create(['code' => 'ATT101', 'name' => 'Node Architecture']);
    $scheme = AssessmentScheme::query()->where('code', '2026-component')->firstOrFail();

    $offeringA = Offering::factory()->create([
        'batch_id' => $batch->id,
        'subject_id' => $subject->id,
        'semester_id' => $semester->id,
        'teacher_id' => $teacherA->id,
        'assessment_scheme_id' => $scheme->id,
    ]);

    $enrActive1 = Enrollment::factory()->create(['batch_id' => $batch->id, 'program_id' => $program->id, 'status' => EnrollmentStatus::Active]);
    $enrActive2 = Enrollment::factory()->create(['batch_id' => $batch->id, 'program_id' => $program->id, 'status' => EnrollmentStatus::Active]);

    $priorTransfer = Enrollment::factory()->create(['batch_id' => $priorBatch->id, 'program_id' => $program->id, 'status' => EnrollmentStatus::Bt]);
    $enrTransferredIn = Enrollment::factory()->create([
        'student_id' => $priorTransfer->student_id,
        'batch_id' => $batch->id,
        'program_id' => $program->id,
        'status' => EnrollmentStatus::Active,
        'transferred_from_enrollment_id' => $priorTransfer->id,
    ]);

    $enrBtOut = Enrollment::factory()->create(['batch_id' => $batch->id, 'program_id' => $program->id, 'status' => EnrollmentStatus::Bt]);
    $enrDout = Enrollment::factory()->create(['batch_id' => $batch->id, 'program_id' => $program->id, 'status' => EnrollmentStatus::Do]);

    // Teacher B cannot access or mutate Teacher A's offering
    $this->actingAs($teacherB)->get(route('attendance.show', $offeringA))->assertForbidden();
    $this->actingAs($teacherB)->postJson(route('attendance.sessions.store', $offeringA), [
        'session_date' => '2026-11-05',
        'status' => ClassSessionStatus::Held->value,
    ])->assertForbidden();

    // Accounts & FollowUpTeam can inspect offering attendance, but cannot mutate
    $this->actingAs($accounts)->get(route('attendance.show', $offeringA))->assertOk();
    $this->actingAs($accounts)->postJson(route('attendance.sessions.store', $offeringA), [
        'session_date' => '2026-11-05',
        'status' => ClassSessionStatus::Held->value,
    ])->assertForbidden();
    $this->actingAs($followUp)->postJson(route('attendance.sessions.store', $offeringA), [
        'session_date' => '2026-11-05',
        'status' => ClassSessionStatus::Held->value,
    ])->assertForbidden();

    // Teacher A opens the class attendance page & creates session -> defaults Active students Present (1.0), DO/BT Absent (0.0)
    $this->actingAs($teacherA)->get(route('attendance.show', $offeringA))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('attendance/show')
            ->has('register.rows', 5)
            ->where('counters.total', 5)
            ->where('counters.bt', 1)
            ->where('counters.bt_from', 1)
            ->where('counters.dout', 1)
        );

    $this->actingAs($teacherA)->postJson(route('attendance.sessions.store', $offeringA), [
        'session_date' => '2026-11-05',
        'status' => ClassSessionStatus::Held->value,
        'session_credit' => 1.0,
        'topic' => 'Async Streams & Buffers',
    ])->assertCreated();

    $session = ClassSession::query()->where('offering_id', $offeringA->id)->firstOrFail();
    expect($session->session_number)->toBe(1)
        ->and(AttendanceRecord::query()->where('class_session_id', $session->id)->where('enrollment_id', $enrActive1->id)->firstOrFail()->status)->toBe(AttendanceStatus::Present)
        ->and(AttendanceRecord::query()->where('class_session_id', $session->id)->where('enrollment_id', $enrBtOut->id)->firstOrFail()->status)->toBe(AttendanceStatus::Absent)
        ->and(AttendanceRecord::query()->where('class_session_id', $session->id)->where('enrollment_id', $enrDout->id)->firstOrFail()->status)->toBe(AttendanceStatus::Absent);

    // Save attendance statuses, credits, and remarks
    $this->actingAs($teacherA)->postJson(route('attendance.sessions.save', $session), [
        'entries' => [
            ['enrollment_id' => $enrActive1->id, 'status' => AttendanceStatus::Present->value, 'remarks' => 'On time'],
            ['enrollment_id' => $enrActive2->id, 'status' => AttendanceStatus::Late->value, 'credit' => 0.5, 'remarks' => 'Traffic delay'],
            ['enrollment_id' => $enrTransferredIn->id, 'status' => AttendanceStatus::Excused->value, 'remarks' => 'Official transfer orientation'],
            ['enrollment_id' => $enrBtOut->id, 'status' => AttendanceStatus::Absent->value],
            ['enrollment_id' => $enrDout->id, 'status' => AttendanceStatus::Absent->value],
        ],
    ])->assertOk();

    // Cancelled session counts 0 held credit, Makeup counts towards held credit
    $this->actingAs($teacherA)->postJson(route('attendance.sessions.store', $offeringA), [
        'session_date' => '2026-11-06',
        'status' => ClassSessionStatus::Cancelled->value,
        'session_credit' => 1.0,
    ])->assertCreated();

    $this->actingAs($teacherA)->postJson(route('attendance.sessions.store', $offeringA), [
        'session_date' => '2026-11-07',
        'status' => ClassSessionStatus::Makeup->value,
        'session_credit' => 2.0,
    ])->assertCreated();

    // Verify attendance view & marks sync integration (held credit = 1.0 + 0 + 2.0 = 3.0)
    $this->actingAs($teacherA)->get(route('attendance.show', $offeringA))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('attendance/show')
            ->where('counters.total', 5)
            ->where('counters.bt', 1)
            ->where('counters.bt_from', 1)
            ->where('counters.dout', 1)
        );

    $this->actingAs($teacherA)->post(route('marks.sync-attendance', $offeringA))->assertRedirect();

    $mark1 = AssessmentMark::query()->where('offering_id', $offeringA->id)->where('enrollment_id', $enrActive1->id)->firstOrFail();
    $mark2 = AssessmentMark::query()->where('offering_id', $offeringA->id)->where('enrollment_id', $enrActive2->id)->firstOrFail();

    // Active1: (1.0 + 2.0) / 3.0 * 7 = 7.0; Active2: (0.5 + 2.0) / 3.0 * 7 = 5.833 -> 6.0
    expect($mark1->attendance_auto_score)->toBe(7.0)
        ->and((float) $mark1->component_scores['attendance'])->toBe(7.0)
        ->and($mark2->attendance_auto_score)->toBe(6.0)
        ->and((float) $mark2->component_scores['attendance'])->toBe(6.0);

    // Changing synced attendance requires override reason
    $this->actingAs($teacherA)->postJson(route('marks.save', $offeringA), [
        'entries' => [[
            'enrollment_id' => $enrActive2->id,
            'component_scores' => ['attendance' => 7.0],
        ]],
    ])->assertUnprocessable();

    $this->actingAs($teacherA)->postJson(route('marks.save', $offeringA), [
        'entries' => [[
            'enrollment_id' => $enrActive2->id,
            'component_scores' => ['attendance' => 7.0],
            'attendance_override_reason' => 'Approved lab makeup waiver',
        ]],
    ])->assertOk();

    expect($mark2->fresh()->attendance_override_reason)->toBe('Approved lab makeup waiver');
});

test('teacher can edit a session for one week, after which only office roles can correct it with an audited reason', function () {
    Carbon::setTestNow('2026-11-10 10:00:00');

    $teacher = User::factory()->withRole(UserRole::Teacher)->create();
    $batch = Batch::factory()->create(['batch_number' => 942]);
    $offering = Offering::factory()->create(['batch_id' => $batch->id, 'teacher_id' => $teacher->id]);
    $enrollment = Enrollment::factory()->create(['batch_id' => $batch->id]);

    $this->actingAs($teacher)->postJson(route('attendance.sessions.store', $offering), [
        'session_date' => '2026-11-10',
        'status' => ClassSessionStatus::Held->value,
        'session_credit' => 1.0,
    ])->assertCreated();

    $session = ClassSession::query()->where('offering_id', $offering->id)->firstOrFail();
    $payload = fn (AttendanceStatus $status, ?string $reason = null): array => [
        'entries' => [['enrollment_id' => $enrollment->id, 'status' => $status->value]],
        'edit_reason' => $reason,
    ];
    $savedStatus = fn (): AttendanceStatus => AttendanceRecord::query()
        ->where('class_session_id', $session->id)
        ->where('enrollment_id', $enrollment->id)
        ->firstOrFail()
        ->status;

    // Exactly one week later the teacher can still edit, without a reason
    Carbon::setTestNow('2026-11-17 10:00:00');
    $this->actingAs($teacher)->postJson(route('attendance.sessions.save', $session), $payload(AttendanceStatus::Late))->assertOk();
    expect($savedStatus())->toBe(AttendanceStatus::Late);

    // One second past the week the teacher is blocked, even with a reason, and that earlier edit did not extend the window
    Carbon::setTestNow('2026-11-17 10:00:01');
    $this->actingAs($teacher)->postJson(route('attendance.sessions.save', $session), $payload(AttendanceStatus::Absent, 'Late fix attempt'))->assertForbidden();
    expect($savedStatus())->toBe(AttendanceStatus::Late);

    $this->actingAs($teacher)->get(route('attendance.show', ['offering' => $offering, 'session' => $session]))->assertInertia(fn (AssertableInertia $page) => $page
        ->where('selectedSession.edit_locked', true)
    );

    foreach ([UserRole::CourseCoordinator, UserRole::AcademicSection] as $role) {
        $officeUser = User::factory()->withRole($role)->create();

        $this->actingAs($officeUser)->get(route('attendance.show', ['offering' => $offering, 'session' => $session]))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('selectedSession.edit_locked', false)
        );
        $this->actingAs($officeUser)->postJson(route('attendance.sessions.save', $session), $payload(AttendanceStatus::Absent))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('edit_reason');
        $this->actingAs($officeUser)->postJson(route('attendance.sessions.save', $session), $payload(AttendanceStatus::Absent, "Corrected by {$role->value}"))
            ->assertOk();
    }

    expect($savedStatus())->toBe(AttendanceStatus::Absent)
        ->and(AuditLog::query()
            ->where('auditable_type', AttendanceRecord::class)
            ->where('reason', '[Post-window edit] Corrected by course_coordinator')
            ->exists())->toBeTrue();
});

test('the teacher edit window stays configurable from institute settings', function () {
    Carbon::setTestNow('2026-11-10 10:00:00');

    $admin = User::factory()->withRole(UserRole::AcademicSection)->create();
    $teacher = User::factory()->withRole(UserRole::Teacher)->create();
    $batch = Batch::factory()->create(['batch_number' => 944]);
    $offering = Offering::factory()->create(['batch_id' => $batch->id, 'teacher_id' => $teacher->id]);
    $enrollment = Enrollment::factory()->create(['batch_id' => $batch->id]);

    $this->actingAs($teacher)->postJson(route('attendance.sessions.store', $offering), [
        'session_date' => '2026-11-10',
        'status' => ClassSessionStatus::Held->value,
    ])->assertCreated();
    $session = ClassSession::query()->where('offering_id', $offering->id)->firstOrFail();

    $this->actingAs($admin)->post(route('institute.update'), [
        'institute_name' => 'DIPTI Campus',
        'address' => 'Dhaka',
        'signatories' => [['name' => 'Director', 'title' => 'Director', 'order' => 1]],
        'attendance_settings' => [
            'edit_window_hours' => 12,
            'lock_teacher_after_edit_window' => '1',
            'default_session_credit' => 1,
            'round_precision' => 0,
            'round_mode' => 'half_up',
        ],
    ])->assertRedirect();

    Carbon::setTestNow('2026-11-10 23:00:00');
    $this->actingAs($teacher)->postJson(route('attendance.sessions.save', $session), [
        'entries' => [['enrollment_id' => $enrollment->id, 'status' => AttendanceStatus::Absent->value]],
    ])->assertForbidden();
});

test('a month submitted to Accounts under the old rule no longer blocks attendance and its record is kept', function () {
    Carbon::setTestNow('2026-12-15 10:00:00');

    $teacher = User::factory()->withRole(UserRole::Teacher)->create();
    $offering = Offering::factory()->create(['teacher_id' => $teacher->id]);
    $submission = AttendanceMonthlySubmission::query()->create([
        'offering_id' => $offering->id,
        'year_month' => '2026-11',
        'due_date' => '2026-12-10',
        'status' => MonthlySubmissionStatus::Submitted,
        'is_locked' => true,
        'is_late' => false,
        'days_late' => 0,
    ]);

    $this->actingAs($teacher)->postJson(route('attendance.sessions.store', $offering), [
        'session_date' => '2026-11-25',
        'status' => ClassSessionStatus::Held->value,
    ])->assertCreated();

    $this->assertModelExists($submission);
});
