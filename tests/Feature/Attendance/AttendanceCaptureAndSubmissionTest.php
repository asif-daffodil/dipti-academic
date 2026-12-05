<?php

use App\Enums\AttendanceStatus;
use App\Enums\ClassSessionStatus;
use App\Enums\EnrollmentStatus;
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

    // Teacher A opens index & creates session -> defaults Active students Present (1.0), DO/BT Absent (0.0)
    $this->actingAs($teacherA)->get(route('attendance.index'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('attendance/index')
            ->has('offerings', 1)
            ->where('offerings.0.counters.total', 5)
            ->where('offerings.0.counters.bt', 1)
            ->where('offerings.0.counters.bt_from', 1)
            ->where('offerings.0.counters.dout', 1)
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

test('configurable 48h edit window requires audit reason afterwards and honors strict lock setting', function () {
    Carbon::setTestNow('2026-11-10 10:00:00');

    $admin = User::factory()->withRole(UserRole::AcademicSection)->create();
    $teacher = User::factory()->withRole(UserRole::Teacher)->create();
    $program = Program::factory()->create(['code' => 'DSE']);
    $batch = Batch::factory()->create(['batch_number' => 942]);
    $offering = Offering::factory()->create([
        'batch_id' => $batch->id,
        'teacher_id' => $teacher->id,
    ]);
    $enrollment = Enrollment::factory()->create([
        'batch_id' => $batch->id,
        'program_id' => $program->id,
    ]);

    $this->actingAs($teacher)->postJson(route('attendance.sessions.store', $offering), [
        'session_date' => '2026-11-10',
        'status' => ClassSessionStatus::Held->value,
        'session_credit' => 1.0,
    ])->assertCreated();

    $session = ClassSession::query()->where('offering_id', $offering->id)->firstOrFail();

    // Within 48h window (24h later): edits succeed without edit_reason
    Carbon::setTestNow('2026-11-11 10:00:00');
    $this->actingAs($teacher)->postJson(route('attendance.sessions.save', $session), [
        'entries' => [['enrollment_id' => $enrollment->id, 'status' => AttendanceStatus::Late->value]],
    ])->assertOk();

    // Past 48h window (49h later): missing edit_reason returns 422
    Carbon::setTestNow('2026-11-12 11:00:01');
    $this->actingAs($teacher)->postJson(route('attendance.sessions.save', $session), [
        'entries' => [['enrollment_id' => $enrollment->id, 'status' => AttendanceStatus::Absent->value]],
    ])->assertUnprocessable()->assertJsonValidationErrors('edit_reason');

    // Past 48h window WITH edit_reason succeeds and logs audited post-window reason
    $this->actingAs($teacher)->postJson(route('attendance.sessions.save', $session), [
        'entries' => [['enrollment_id' => $enrollment->id, 'status' => AttendanceStatus::Absent->value]],
        'edit_reason' => 'Corrected scan sheet entry',
    ])->assertOk();

    expect(
        AuditLog::query()
            ->where('auditable_type', AttendanceRecord::class)
            ->where('reason', '[Post-window edit] Corrected scan sheet entry')
            ->exists(),
    )->toBeTrue();

    // Admin enables strict lock_teacher_after_edit_window + 12h window -> Teacher blocked (403) while Admin can edit with reason
    $this->actingAs($admin)->post(route('institute.update'), [
        'institute_name' => 'DIPTI Campus',
        'address' => 'Dhaka',
        'signatories' => [['name' => 'Director', 'title' => 'Director', 'order' => 1]],
        'attendance_settings' => [
            'edit_window_hours' => 12,
            'lock_teacher_after_edit_window' => '1',
            'accounts_submission_due_day' => 10,
            'default_session_credit' => 1,
            'round_precision' => 0,
            'round_mode' => 'half_up',
        ],
    ])->assertRedirect();

    $this->actingAs($teacher)->postJson(route('attendance.sessions.save', $session), [
        'entries' => [['enrollment_id' => $enrollment->id, 'status' => AttendanceStatus::Present->value]],
        'edit_reason' => 'Late fix attempt',
    ])->assertForbidden();

    $this->actingAs($admin)->postJson(route('attendance.sessions.save', $session), [
        'entries' => [['enrollment_id' => $enrollment->id, 'status' => AttendanceStatus::Present->value]],
        'edit_reason' => 'Academic office override',
    ])->assertOk();
});

test('monthly accounts submission due on the 10th locks month, flags lateness, and only Academic/SuperAdmin unlock with reason', function () {
    $academic = User::factory()->withRole(UserRole::AcademicSection)->create();
    $coordinator = User::factory()->withRole(UserRole::CourseCoordinator)->create();
    $teacherOnTime = User::factory()->withRole(UserRole::Teacher)->create();
    $teacherLate = User::factory()->withRole(UserRole::Teacher)->create();

    $program = Program::factory()->create(['code' => 'DSE']);
    $batch = Batch::factory()->create(['batch_number' => 943]);

    $offeringOnTime = Offering::factory()->create(['batch_id' => $batch->id, 'teacher_id' => $teacherOnTime->id]);
    $offeringLate = Offering::factory()->create(['batch_id' => $batch->id, 'teacher_id' => $teacherLate->id]);
    $enrollment = Enrollment::factory()->create(['batch_id' => $batch->id, 'program_id' => $program->id]);

    Carbon::setTestNow('2026-11-20 12:00:00');
    $this->actingAs($teacherOnTime)->postJson(route('attendance.sessions.store', $offeringOnTime), [
        'session_date' => '2026-11-20',
        'status' => ClassSessionStatus::Held->value,
    ])->assertCreated();
    $this->actingAs($teacherLate)->postJson(route('attendance.sessions.store', $offeringLate), [
        'session_date' => '2026-11-20',
        'status' => ClassSessionStatus::Held->value,
    ])->assertCreated();

    // Submit November 2026 on December 10th (due date) -> On Time & Locked
    Carbon::setTestNow('2026-12-10 17:00:00');
    $this->actingAs($teacherOnTime)->postJson(route('attendance.monthly.submit', $offeringOnTime), [
        'year_month' => '2026-11',
    ])->assertOk()
        ->assertJsonPath('is_locked', true)
        ->assertJsonPath('is_late', false)
        ->assertJsonPath('days_late', 0);

    // Locked month blocks adding new session or editing existing session in 2026-11
    $this->actingAs($teacherOnTime)->postJson(route('attendance.sessions.store', $offeringOnTime), [
        'session_date' => '2026-11-25',
        'status' => ClassSessionStatus::Held->value,
    ])->assertUnprocessable();

    $sessionOnTime = ClassSession::query()->where('offering_id', $offeringOnTime->id)->firstOrFail();
    $this->actingAs($teacherOnTime)->postJson(route('attendance.sessions.save', $sessionOnTime), [
        'entries' => [['enrollment_id' => $enrollment->id, 'status' => AttendanceStatus::Absent->value]],
        'edit_reason' => 'Locked edit attempt',
    ])->assertUnprocessable();

    // Submit November 2026 on December 14th -> Locked & Flagged LATE (4 days)
    Carbon::setTestNow('2026-12-14 11:00:00');
    $this->actingAs($teacherLate)->postJson(route('attendance.monthly.submit', $offeringLate), [
        'year_month' => '2026-11',
    ])->assertOk()
        ->assertJsonPath('is_locked', true)
        ->assertJsonPath('is_late', true)
        ->assertJsonPath('days_late', 4);

    $submission = AttendanceMonthlySubmission::query()->where('offering_id', $offeringOnTime->id)->firstOrFail();

    // Teacher & Coordinator cannot unlock; Academic Section requires reason to unlock
    $this->actingAs($teacherOnTime)->post(route('attendance.monthly.unlock', $submission), ['unlock_reason' => 'Please unlock'])->assertForbidden();
    $this->actingAs($coordinator)->post(route('attendance.monthly.unlock', $submission), ['unlock_reason' => 'Please unlock'])->assertForbidden();

    $this->actingAs($academic)->post(route('attendance.monthly.unlock', $submission), ['unlock_reason' => ''])
        ->assertSessionHasErrors('unlock_reason');

    $this->actingAs($academic)->post(route('attendance.monthly.unlock', $submission), ['unlock_reason' => 'Late transfer adjustment approved'])
        ->assertRedirect();

    expect($submission->fresh()->is_locked)->toBeFalse()
        ->and($submission->fresh()->unlock_reason)->toBe('Late transfer adjustment approved');

    // Now teacher can edit November 2026 again cleanly (with post-48h audit reason)
    $this->actingAs($teacherOnTime)->postJson(route('attendance.sessions.save', $sessionOnTime), [
        'entries' => [['enrollment_id' => $enrollment->id, 'status' => AttendanceStatus::Absent->value]],
        'edit_reason' => 'Adjusted after official unlock',
    ])->assertOk();
});
