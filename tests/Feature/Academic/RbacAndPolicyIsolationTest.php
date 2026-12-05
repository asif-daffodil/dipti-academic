<?php

use App\Enums\EnrollmentStatus;
use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\Batch;
use App\Models\Enrollment;
use App\Models\Offering;
use App\Models\Program;
use App\Models\Student;
use App\Models\User;
use App\Support\AuditContext;
use Database\Seeders\AssessmentSchemeSeeder;
use Database\Seeders\InstituteSettingSeeder;

beforeEach(function () {
    $this->seed([
        AssessmentSchemeSeeder::class,
        InstituteSettingSeeder::class,
    ]);
});

test('teacher can view own offering and enrolled student but receives 403 on another teachers offering and unrelated students', function () {
    $teacherOne = User::factory()->withRole(UserRole::Teacher)->create();
    $teacherTwo = User::factory()->withRole(UserRole::Teacher)->create();

    $batchOne = Batch::factory()->create(['batch_number' => 101, 'label' => 'Batch 101']);
    $batchTwo = Batch::factory()->create(['batch_number' => 102, 'label' => 'Batch 102']);
    $program = Program::factory()->create(['code' => 'DSETEST']);

    $offeringOne = Offering::factory()->create([
        'batch_id' => $batchOne->id,
        'teacher_id' => $teacherOne->id,
    ]);
    $offeringTwo = Offering::factory()->create([
        'batch_id' => $batchTwo->id,
        'teacher_id' => $teacherTwo->id,
    ]);

    $ownStudent = Student::factory()->create(['student_code' => 'DSE-260101-01']);
    $otherStudent = Student::factory()->create(['student_code' => 'DSE-260102-01']);

    $ownEnrollment = Enrollment::factory()->create([
        'student_id' => $ownStudent->id,
        'batch_id' => $batchOne->id,
        'program_id' => $program->id,
    ]);
    Enrollment::factory()->create([
        'student_id' => $otherStudent->id,
        'batch_id' => $batchTwo->id,
        'program_id' => $program->id,
    ]);

    $this->actingAs($teacherOne);

    $this->get(route('offerings.show', $offeringOne))->assertOk();
    $this->get(route('marks.edit', $offeringOne))->assertOk();
    $this->get(route('tabulations.show', $offeringOne))->assertOk();
    $this->get(route('students.show', $ownStudent))->assertOk();

    // Another teacher's offering and student are forbidden
    $this->get(route('offerings.show', $offeringTwo))->assertForbidden();
    $this->get(route('marks.edit', $offeringTwo))->assertForbidden();
    $this->get(route('tabulations.show', $offeringTwo))->assertForbidden();
    $this->postJson(route('marks.save', $offeringTwo), [
        'entries' => [['enrollment_id' => $ownEnrollment->id]],
    ])->assertForbidden();
    $this->get(route('students.show', $otherStudent))->assertForbidden();
});

test('accounts role has strictly read-only access across modules', function () {
    $accounts = User::factory()->withRole(UserRole::Accounts)->create();
    $program = Program::factory()->create();

    $this->actingAs($accounts);

    $this->get(route('programs.index'))->assertOk();
    $this->get(route('students.index'))->assertOk();
    $this->get(route('enrollments.index'))->assertOk();
    $this->get(route('results.index'))->assertOk();
    $this->get(route('transcripts.index'))->assertOk();

    $this->post(route('programs.store'), [
        'code' => 'NEWP',
        'name' => 'Unauthorized',
        'credential_type' => 'diploma',
    ])->assertForbidden();

    $this->delete(route('programs.destroy', $program))->assertForbidden();

    $this->post(route('results.generate'), [
        'batch_id' => Batch::factory()->create()->id,
        'semester_id' => 1,
        'assessment_type' => 'final',
    ])->assertForbidden();

    $this->get(route('institute.edit'))->assertForbidden();
});

test('auditable trait logs who, when, old, new, and reason across mutations', function () {
    $academic = User::factory()->withRole(UserRole::AcademicSection)->create();
    $this->actingAs($academic);

    $student = AuditContext::run('Manual admission correction', function () {
        return Student::factory()->create([
            'student_code' => 'AUD-260101-01',
            'name' => 'Initial Synthetic Name',
        ]);
    });

    AuditContext::run('Typo fixed by academic officer', function () use ($student): void {
        $student->update(['name' => 'Corrected Synthetic Name']);
    });

    $createdLog = AuditLog::query()
        ->where('auditable_type', Student::class)
        ->where('auditable_id', $student->id)
        ->where('event', 'created')
        ->firstOrFail();

    $updatedLog = AuditLog::query()
        ->where('auditable_type', Student::class)
        ->where('auditable_id', $student->id)
        ->where('event', 'updated')
        ->firstOrFail();

    expect($createdLog->user_id)->toBe($academic->id)
        ->and($createdLog->reason)->toBe('Manual admission correction')
        ->and($updatedLog->user_id)->toBe($academic->id)
        ->and($updatedLog->old_values)->toMatchArray(['name' => 'Initial Synthetic Name'])
        ->and($updatedLog->new_values)->toMatchArray(['name' => 'Corrected Synthetic Name'])
        ->and($updatedLog->reason)->toBe('Typo fixed by academic officer');
});

test('enrollment transfer atomically links source BT and new Active enrollment with audit log', function () {
    $academic = User::factory()->withRole(UserRole::AcademicSection)->create();
    $this->actingAs($academic);

    $batchFrom = Batch::factory()->create(['batch_number' => 201, 'label' => 'Batch 201']);
    $batchTo = Batch::factory()->create(['batch_number' => 202, 'label' => 'Batch 202']);
    $program = Program::factory()->create(['code' => 'TRPROG']);
    $student = Student::factory()->create(['student_code' => 'TRPROG-260201-01']);

    $source = Enrollment::factory()->create([
        'student_id' => $student->id,
        'batch_id' => $batchFrom->id,
        'program_id' => $program->id,
        'status' => EnrollmentStatus::Active,
    ]);

    $this->post(route('enrollments.transfer', $source), [
        'target_batch_id' => $batchTo->id,
        'reason' => 'Shift preference adjustment',
    ])->assertRedirect();

    $source->refresh();
    $target = Enrollment::query()->findOrFail($source->transferred_to_enrollment_id);

    expect($source->status)->toBe(EnrollmentStatus::Bt)
        ->and($source->transferred_to_batch_id)->toBe($batchTo->id)
        ->and($target->status)->toBe(EnrollmentStatus::Active)
        ->and($target->transferred_from_enrollment_id)->toBe($source->id)
        ->and($target->transferred_from_batch_id)->toBe($batchFrom->id);

    $audit = AuditLog::query()
        ->where('auditable_type', Enrollment::class)
        ->where('auditable_id', $source->id)
        ->where('event', 'updated')
        ->latest('id')
        ->firstOrFail();

    expect($audit->reason)->toBe('Shift preference adjustment');
});
