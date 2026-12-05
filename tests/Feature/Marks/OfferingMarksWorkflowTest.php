<?php

use App\Domain\Attendance\Contracts\AttendanceMarksProvider;
use App\Enums\MarksWorkflowStatus;
use App\Enums\OfferingAssessmentType;
use App\Enums\UserRole;
use App\Models\AssessmentMark;
use App\Models\AssessmentScheme;
use App\Models\AuditLog;
use App\Models\Batch;
use App\Models\Enrollment;
use App\Models\Offering;
use App\Models\Program;
use App\Models\Semester;
use App\Models\Student;
use App\Models\User;
use Database\Seeders\AssessmentSchemeSeeder;
use Database\Seeders\InstituteSettingSeeder;

beforeEach(function () {
    $this->seed([
        AssessmentSchemeSeeder::class,
        InstituteSettingSeeder::class,
    ]);
});

test('mid-term offerings expose only mid component while final offerings use full 2026 scheme', function () {
    $teacher = User::factory()->withRole(UserRole::Teacher)->create();
    $schemeFull = AssessmentScheme::query()->where('code', '2026-component')->firstOrFail();

    $midOffering = Offering::factory()->create([
        'teacher_id' => $teacher->id,
        'assessment_scheme_id' => $schemeFull->id,
        'assessment_type' => OfferingAssessmentType::MidTerm,
    ]);

    $finalOffering = Offering::factory()->create([
        'teacher_id' => $teacher->id,
        'assessment_scheme_id' => $schemeFull->id,
        'assessment_type' => OfferingAssessmentType::Final,
    ]);

    expect(array_keys($midOffering->resolveEffectiveScheme()?->definition['components'] ?? []))->toBe(['mid'])
        ->and(array_keys($finalOffering->resolveEffectiveScheme()?->definition['components'] ?? []))
        ->toBe(['attendance', 'mid', 'viva', 'assignment', 'presentation', 'quiz', 'final_exam', 'practical']);
});

test('complete marks workflow transitions, role guards, return comments, and AcademicSection-only unlock', function () {
    $teacher = User::factory()->withRole(UserRole::Teacher)->create();
    $otherTeacher = User::factory()->withRole(UserRole::Teacher)->create();
    $coordinator = User::factory()->withRole(UserRole::CourseCoordinator)->create();
    $academic = User::factory()->withRole(UserRole::AcademicSection)->create();
    $superAdmin = User::factory()->withRole(UserRole::SuperAdmin)->create();
    $accounts = User::factory()->withRole(UserRole::Accounts)->create();

    $batch = Batch::factory()->create();
    $program = Program::factory()->create();
    $semester = Semester::factory()->create();
    $scheme = AssessmentScheme::query()->where('code', '2026-component')->firstOrFail();

    $offering = Offering::factory()->create([
        'batch_id' => $batch->id,
        'semester_id' => $semester->id,
        'teacher_id' => $teacher->id,
        'assessment_scheme_id' => $scheme->id,
        'assessment_type' => OfferingAssessmentType::Final,
        'marks_workflow_status' => MarksWorkflowStatus::Draft,
    ]);

    $student = Student::factory()->create(['student_code' => 'DSE-260300-01']);
    $enrollment = Enrollment::factory()->create([
        'student_id' => $student->id,
        'batch_id' => $batch->id,
        'program_id' => $program->id,
    ]);

    // Other teacher & accounts are rejected on save
    $this->actingAs($otherTeacher)->postJson(route('marks.save', $offering), [
        'entries' => [['enrollment_id' => $enrollment->id, 'component_scores' => ['attendance' => 5]]],
    ])->assertForbidden();

    $this->actingAs($accounts)->postJson(route('marks.save', $offering), [
        'entries' => [['enrollment_id' => $enrollment->id, 'component_scores' => ['attendance' => 5]]],
    ])->assertForbidden();

    // Validation rejects out-of-range marks (> max)
    $this->actingAs($teacher)->postJson(route('marks.save', $offering), [
        'entries' => [['enrollment_id' => $enrollment->id, 'component_scores' => ['attendance' => 99]]],
    ])->assertUnprocessable();

    // Valid save by teacher computes authoritative server total and grade
    $saveRes = $this->actingAs($teacher)->postJson(route('marks.save', $offering), [
        'entries' => [[
            'enrollment_id' => $enrollment->id,
            'component_scores' => [
                'attendance' => 6,
                'mid' => 18,
                'viva' => 5,
                'assignment' => 7,
                'presentation' => 9,
                'quiz' => 9,
                'final_exam' => 23,
                'practical' => 14,
            ],
        ]],
    ]);
    $saveRes->assertOk()
        ->assertJsonPath('marks.0.total_score', 91)
        ->assertJsonPath('marks.0.grade', 'A+')
        ->assertJsonPath('marks.0.passed', true);

    // Non-submitted cannot verify
    $this->actingAs($coordinator)
        ->post(route('marks.transition', $offering), ['action' => 'verify'])
        ->assertSessionHasErrors('workflow');

    // Teacher submits (Draft -> Submitted)
    $this->actingAs($teacher)
        ->post(route('marks.transition', $offering), ['action' => 'submit'])
        ->assertRedirect();
    expect($offering->fresh()->marks_workflow_status)->toBe(MarksWorkflowStatus::Submitted);

    // Editing blocked after submission
    $this->actingAs($teacher)->postJson(route('marks.save', $offering), [
        'entries' => [['enrollment_id' => $enrollment->id, 'component_scores' => ['attendance' => 7]]],
    ])->assertUnprocessable();

    // Teacher cannot verify
    $this->actingAs($teacher)
        ->post(route('marks.transition', $offering), ['action' => 'verify'])
        ->assertForbidden();

    // Coordinator return requires comment
    $this->actingAs($coordinator)
        ->post(route('marks.transition', $offering), ['action' => 'return', 'comment' => ''])
        ->assertSessionHasErrors('comment');

    // Coordinator returns to Draft with comment -> Teacher re-submits -> Coordinator verifies
    $this->actingAs($coordinator)
        ->post(route('marks.transition', $offering), ['action' => 'return', 'comment' => 'Check viva entry'])
        ->assertRedirect();
    expect($offering->fresh()->marks_workflow_status)->toBe(MarksWorkflowStatus::Draft);

    $this->actingAs($teacher)
        ->post(route('marks.transition', $offering), ['action' => 'submit'])
        ->assertRedirect();

    $this->actingAs($coordinator)
        ->post(route('marks.transition', $offering), ['action' => 'verify'])
        ->assertRedirect();
    expect($offering->fresh()->marks_workflow_status)->toBe(MarksWorkflowStatus::Verified);

    // Coordinator cannot approve
    $this->actingAs($coordinator)
        ->post(route('marks.transition', $offering), ['action' => 'approve'])
        ->assertForbidden();

    // Academic Section approves & locks
    $this->actingAs($academic)
        ->post(route('marks.transition', $offering), ['action' => 'approve'])
        ->assertRedirect();
    $this->actingAs($academic)
        ->post(route('marks.transition', $offering), ['action' => 'lock'])
        ->assertRedirect();
    expect($offering->fresh()->marks_workflow_status)->toBe(MarksWorkflowStatus::Locked);

    // Unlock is strictly Academic Section only (even SuperAdmin/Coordinator/Teacher receive 403)
    $this->actingAs($coordinator)
        ->post(route('marks.transition', $offering), ['action' => 'unlock', 'comment' => 'Need edit'])
        ->assertForbidden();
    $this->actingAs($superAdmin)
        ->post(route('marks.transition', $offering), ['action' => 'unlock', 'comment' => 'Need edit'])
        ->assertForbidden();

    // Academic Section unlock requires reason
    $this->actingAs($academic)
        ->post(route('marks.transition', $offering), ['action' => 'unlock', 'comment' => ''])
        ->assertSessionHasErrors('comment');

    $this->actingAs($academic)
        ->post(route('marks.transition', $offering), ['action' => 'unlock', 'comment' => 'Re-check practical mark'])
        ->assertRedirect();
    expect($offering->fresh()->marks_workflow_status)->toBe(MarksWorkflowStatus::Draft);

    expect(AuditLog::query()->where('auditable_type', AssessmentMark::class)->count())->toBeGreaterThanOrEqual(1);
    expect(AuditLog::query()->where('auditable_type', Offering::class)->where('reason', '[unlock] Re-check practical mark')->exists())->toBeTrue();
});

test('attendance auto-fill and manual override require an explicit reason', function () {
    $teacher = User::factory()->withRole(UserRole::Teacher)->create();
    $batch = Batch::factory()->create();
    $program = Program::factory()->create();
    $scheme = AssessmentScheme::query()->where('code', '2026-component')->firstOrFail();

    $offering = Offering::factory()->create([
        'batch_id' => $batch->id,
        'teacher_id' => $teacher->id,
        'assessment_scheme_id' => $scheme->id,
        'assessment_type' => OfferingAssessmentType::Final,
    ]);

    $enrollment = Enrollment::factory()->create([
        'batch_id' => $batch->id,
        'program_id' => $program->id,
    ]);

    // Bind fake attendance provider returning score 5
    app()->bind(AttendanceMarksProvider::class, fn () => new class implements AttendanceMarksProvider
    {
        public function scoresForOffering(Offering $offering): array
        {
            $eId = Enrollment::query()->where('batch_id', $offering->batch_id)->value('id');

            return [(int) $eId => 5.0];
        }
    });

    $this->actingAs($teacher)
        ->post(route('marks.sync-attendance', $offering))
        ->assertRedirect();

    $mark = AssessmentMark::query()
        ->where('offering_id', $offering->id)
        ->where('enrollment_id', $enrollment->id)
        ->firstOrFail();

    expect($mark->attendance_auto_score)->toBe(5.0)
        ->and((float) $mark->component_scores['attendance'])->toBe(5.0);

    // Changing attendance without override reason must fail validation
    $this->actingAs($teacher)->postJson(route('marks.save', $offering), [
        'entries' => [[
            'enrollment_id' => $enrollment->id,
            'component_scores' => ['attendance' => 7.0, 'mid' => 15.0],
        ]],
    ])->assertUnprocessable();

    // Changing attendance WITH override reason succeeds and audits reason
    $this->actingAs($teacher)->postJson(route('marks.save', $offering), [
        'entries' => [[
            'enrollment_id' => $enrollment->id,
            'component_scores' => ['attendance' => 7.0, 'mid' => 15.0],
            'attendance_override_reason' => 'Medical leave approved',
        ]],
    ])->assertOk();

    expect($mark->fresh()->attendance_override_reason)->toBe('Medical leave approved');
});
