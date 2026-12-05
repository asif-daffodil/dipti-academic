<?php

use App\Domain\Activities\ActivityComponentMapperService;
use App\Domain\Activities\ActivityLatenessEvaluator;
use App\Enums\ActivitySubmissionStatus;
use App\Enums\ActivityType;
use App\Enums\AttendanceStatus;
use App\Enums\ClassSessionStatus;
use App\Enums\EnrollmentStatus;
use App\Enums\MarksWorkflowStatus;
use App\Enums\OfferingAssessmentType;
use App\Enums\UserRole;
use App\Models\ActivityComponentMapping;
use App\Models\ActivitySubmission;
use App\Models\AssessmentMark;
use App\Models\AssessmentScheme;
use App\Models\AttendanceRecord;
use App\Models\AuditLog;
use App\Models\Batch;
use App\Models\ClassActivity;
use App\Models\ClassSession;
use App\Models\Enrollment;
use App\Models\InstituteSetting;
use App\Models\Offering;
use App\Models\Program;
use App\Models\Semester;
use App\Models\Student;
use App\Models\Subject;
use App\Models\User;
use App\Support\Spreadsheets\XlsxReader;
use Database\Seeders\AcademicCatalogSeeder;
use Database\Seeders\AssessmentSchemeSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

beforeEach(function (): void {
    $this->seed(AssessmentSchemeSeeder::class);
    $this->seed(AcademicCatalogSeeder::class);
});

it('evaluates submission lateness with grace period, late penalty, and preserves is_late after grading', function (): void {
    $teacher = User::factory()->teacher()->create();
    $otherTeacher = User::factory()->teacher()->create();
    $scheme = AssessmentScheme::query()->where('code', '2026-component')->firstOrFail();

    $offering = Offering::factory()->create([
        'teacher_id' => $teacher->id,
        'assessment_scheme_id' => $scheme->id,
        'assessment_type' => OfferingAssessmentType::Final,
    ]);

    $s1 = Student::factory()->create(['student_code' => 'DSE-260001-01', 'name' => 'On Time Learner']);
    $s2 = Student::factory()->create(['student_code' => 'DSE-260001-02', 'name' => 'Late Learner']);
    $s3 = Student::factory()->create(['student_code' => 'DSE-260001-03', 'name' => 'Absent ANS Learner']);
    $s4 = Student::factory()->create(['student_code' => 'DSE-260001-04', 'name' => 'Drop Out Learner']);

    $e1 = Enrollment::factory()->create(['student_id' => $s1->id, 'batch_id' => $offering->batch_id]);
    $e2 = Enrollment::factory()->create(['student_id' => $s2->id, 'batch_id' => $offering->batch_id]);
    $e3 = Enrollment::factory()->create(['student_id' => $s3->id, 'batch_id' => $offering->batch_id]);
    $e4 = Enrollment::factory()->create([
        'student_id' => $s4->id,
        'batch_id' => $offering->batch_id,
        'status' => EnrollmentStatus::Do,
    ]);

    // Configure 30 min grace and 10% late penalty via DB settings
    InstituteSetting::current()->update([
        'activity_settings' => [
            ...config('academic.activities'),
            'late_grace_minutes' => 30,
            'late_penalty_percent' => 10.0,
        ],
    ]);

    $this->actingAs($otherTeacher)
        ->post(route('activities.store', $offering), [
            'type' => ActivityType::Assignment->value,
            'title' => 'Unauthorized',
            'max_marks' => 20,
        ])
        ->assertForbidden();

    $this->actingAs($teacher)
        ->post(route('activities.store', $offering), [
            'type' => ActivityType::Assignment->value,
            'title' => 'REST API Assignment',
            'due_at' => '2026-11-10 12:00:00',
            'max_marks' => 20,
        ])
        ->assertRedirect();

    $activity = ClassActivity::query()->firstOrFail();

    // Verify pure lateness evaluator
    $evaluator = app(ActivityLatenessEvaluator::class);
    $settings = InstituteSetting::current()->resolvedActivitySettings();
    expect($evaluator->isLate($activity, Carbon::parse('2026-11-10 12:20:00'), $settings))->toBeFalse()
        ->and($evaluator->isLate($activity, Carbon::parse('2026-11-10 12:45:00'), $settings))->toBeTrue();

    // Grade s1 (within grace -> no penalty) and s2 (past grace -> 10% late penalty applied, is_late preserved when graded)
    $this->actingAs($teacher)
        ->post(route('activities.submissions.save', $activity), [
            'entries' => [
                [
                    'enrollment_id' => $e1->id,
                    'submitted_at' => '2026-11-10 12:20:00',
                    'marks_obtained' => 20,
                    'feedback' => 'Submitted cleanly within grace.',
                ],
                [
                    'enrollment_id' => $e2->id,
                    'submitted_at' => '2026-11-10 12:45:00',
                    'marks_obtained' => 20,
                    'feedback' => 'Late submission penalized 10%.',
                ],
            ],
        ])
        ->assertRedirect();

    $sub1 = ActivitySubmission::query()->where('enrollment_id', $e1->id)->firstOrFail();
    $sub2 = ActivitySubmission::query()->where('enrollment_id', $e2->id)->firstOrFail();

    expect($sub1->status)->toBe(ActivitySubmissionStatus::Graded)
        ->and($sub1->is_late)->toBeFalse()
        ->and($sub1->marks_obtained)->toBe(20.0)
        ->and($sub2->status)->toBe(ActivitySubmissionStatus::Graded)
        ->and($sub2->is_late)->toBeTrue()
        ->and($sub2->marks_obtained)->toBe(18.0);

    // Bulk mark remaining active unsubmitted students as Not Submitted (ANS); DO student is skipped automatically
    $this->actingAs($teacher)
        ->post(route('activities.submissions.bulk-not-submitted', $activity), [
            'overwrite_existing' => false,
        ])
        ->assertRedirect();

    $sub3 = ActivitySubmission::query()->where('enrollment_id', $e3->id)->firstOrFail();
    $sub4 = ActivitySubmission::query()->where('enrollment_id', $e4->id)->first();

    expect($sub3->status)->toBe(ActivitySubmissionStatus::Missing)
        ->and($sub3->is_ans)->toBeTrue()
        ->and($sub3->marks_obtained)->toBeNull()
        ->and($sub4)->toBeNull();

    expect(AuditLog::query()->where('reason', 'like', '%Bulk marked Not Submitted%')->exists())->toBeTrue();
});

it('never silently modifies marks when grading activities, requires explicit confirmation to map 2026 components, and exports activity reports', function (): void {
    $teacher = User::factory()->teacher()->create();
    $academic = User::factory()->create(['role' => UserRole::AcademicSection]);
    $scheme = AssessmentScheme::query()->where('code', '2026-component')->firstOrFail();
    $batch = Batch::query()->firstOrFail();
    $program = Program::query()->where('code', 'DSE')->firstOrFail();
    $subject = Subject::query()->firstOrFail();
    $semester = Semester::query()->firstOrFail();

    $offering = Offering::factory()->create([
        'batch_id' => $batch->id,
        'subject_id' => $subject->id,
        'semester_id' => $semester->id,
        'teacher_id' => $teacher->id,
        'assessment_scheme_id' => $scheme->id,
        'assessment_type' => OfferingAssessmentType::Final,
        'marks_workflow_status' => MarksWorkflowStatus::Draft,
    ]);
    $offering->programs()->sync([$program->id]);

    $s1 = Student::factory()->create(['student_code' => 'DSE-260002-01', 'name' => 'Alpha Student']);
    $s2 = Student::factory()->create(['student_code' => 'DSE-260002-02', 'name' => 'Beta Student']);

    $e1 = Enrollment::factory()->create(['student_id' => $s1->id, 'batch_id' => $batch->id, 'program_id' => $program->id]);
    $e2 = Enrollment::factory()->create(['student_id' => $s2->id, 'batch_id' => $batch->id, 'program_id' => $program->id]);
    $offering->enrollments()->sync([$e1->id => ['status' => 'enrolled'], $e2->id => ['status' => 'enrolled']]);

    // Seed existing attendance & mid mark to verify component mapping preserves them
    AssessmentMark::query()->create([
        'offering_id' => $offering->id,
        'enrollment_id' => $e1->id,
        'component_scores' => ['attendance' => 7, 'mid' => 18],
        'total_score' => 25,
        'grade' => 'Fail',
        'passed' => false,
    ]);

    // Seed 2 attendance sessions (s1 = 100%, s2 = 50% -> s2 low attendance)
    $cs1 = ClassSession::factory()->create(['offering_id' => $offering->id, 'session_number' => 1, 'session_date' => '2026-11-01', 'status' => ClassSessionStatus::Held]);
    $cs2 = ClassSession::factory()->create(['offering_id' => $offering->id, 'session_number' => 2, 'session_date' => '2026-11-03', 'status' => ClassSessionStatus::Held]);
    AttendanceRecord::query()->create(['class_session_id' => $cs1->id, 'enrollment_id' => $e1->id, 'status' => AttendanceStatus::Present, 'credit' => 1]);
    AttendanceRecord::query()->create(['class_session_id' => $cs2->id, 'enrollment_id' => $e1->id, 'status' => AttendanceStatus::Present, 'credit' => 1]);
    AttendanceRecord::query()->create(['class_session_id' => $cs1->id, 'enrollment_id' => $e2->id, 'status' => AttendanceStatus::Present, 'credit' => 1]);
    AttendanceRecord::query()->create(['class_session_id' => $cs2->id, 'enrollment_id' => $e2->id, 'status' => AttendanceStatus::Absent, 'credit' => 0]);

    // Create Homework (10) + Assignment (10) + Quiz (20)
    $hw = ClassActivity::factory()->create(['offering_id' => $offering->id, 'type' => ActivityType::Homework, 'title' => 'HW 1', 'due_at' => '2026-11-05 23:59:59', 'max_marks' => 10]);
    $asg = ClassActivity::factory()->create(['offering_id' => $offering->id, 'type' => ActivityType::Assignment, 'title' => 'Asg 1', 'due_at' => '2026-11-08 23:59:59', 'max_marks' => 10]);
    $quiz = ClassActivity::factory()->create(['offering_id' => $offering->id, 'type' => ActivityType::Quiz, 'title' => 'Quiz 1', 'due_at' => '2026-11-09 23:59:59', 'max_marks' => 20]);

    // Grade s1: HW 8/10 + Asg 10/10 = 18/20 -> 90% -> scaled to Assignment max 8 = 7.2 -> rounds to 7; Quiz 15/20 -> 75% -> scaled to Quiz max 10 = 7.5 -> 8
    // Grade s2: HW missing (ANS), Asg late graded 6/10 -> 6/20 = 30% -> 2.4 -> 2; Quiz 10/20 -> 5
    ActivitySubmission::query()->create(['class_activity_id' => $hw->id, 'enrollment_id' => $e1->id, 'status' => ActivitySubmissionStatus::Graded, 'marks_obtained' => 8, 'submitted_at' => '2026-11-05 10:00:00']);
    ActivitySubmission::query()->create(['class_activity_id' => $asg->id, 'enrollment_id' => $e1->id, 'status' => ActivitySubmissionStatus::Graded, 'marks_obtained' => 10, 'submitted_at' => '2026-11-07 10:00:00']);
    ActivitySubmission::query()->create(['class_activity_id' => $quiz->id, 'enrollment_id' => $e1->id, 'status' => ActivitySubmissionStatus::Graded, 'marks_obtained' => 15, 'submitted_at' => '2026-11-09 10:00:00']);

    ActivitySubmission::query()->create(['class_activity_id' => $hw->id, 'enrollment_id' => $e2->id, 'status' => ActivitySubmissionStatus::Missing, 'is_ans' => true]);
    ActivitySubmission::query()->create(['class_activity_id' => $asg->id, 'enrollment_id' => $e2->id, 'status' => ActivitySubmissionStatus::Graded, 'is_late' => true, 'marks_obtained' => 6, 'submitted_at' => '2026-11-09 09:00:00']);
    ActivitySubmission::query()->create(['class_activity_id' => $quiz->id, 'enrollment_id' => $e2->id, 'status' => ActivitySubmissionStatus::Graded, 'marks_obtained' => 10, 'submitted_at' => '2026-11-09 10:00:00']);

    // Assert AssessmentMark was NOT touched silently
    $markE1Before = AssessmentMark::query()->where('offering_id', $offering->id)->where('enrollment_id', $e1->id)->firstOrFail();
    expect($markE1Before->component_scores)->not->toHaveKey('assignment')
        ->and(AssessmentMark::query()->where('offering_id', $offering->id)->where('enrollment_id', $e2->id)->exists())->toBeFalse();

    // Preview does not mutate DB
    $previewResponse = $this->actingAs($teacher)
        ->postJson(route('activities.mappings.preview', $offering), [
            'component_key' => 'assignment',
            'include_homework' => true,
        ])
        ->assertOk()
        ->json();

    expect($previewResponse['component_max'])->toEqual(8)
        ->and($previewResponse['rows'][0]['proposed_score'])->toEqual(7)
        ->and($previewResponse['rows'][1]['proposed_score'])->toEqual(2);

    expect(AssessmentMark::query()->where('offering_id', $offering->id)->where('enrollment_id', $e1->id)->firstOrFail()->component_scores)
        ->not->toHaveKey('assignment');

    // Apply without confirm must fail validation
    $this->actingAs($teacher)
        ->post(route('activities.mappings.apply', $offering), [
            'component_key' => 'assignment',
            'include_homework' => true,
        ])
        ->assertSessionHasErrors('confirm');

    // Apply with explicit confirm: true updates Assignment component while keeping attendance=7, mid=18 intact
    $this->actingAs($teacher)
        ->post(route('activities.mappings.apply', $offering), [
            'component_key' => 'assignment',
            'include_homework' => true,
            'notes' => 'Confirmed assignment + homework scores',
            'confirm' => true,
        ])
        ->assertRedirect();

    $markE1After = AssessmentMark::query()->where('offering_id', $offering->id)->where('enrollment_id', $e1->id)->firstOrFail();
    expect($markE1After->component_scores['attendance'])->toEqual(7)
        ->and($markE1After->component_scores['mid'])->toEqual(18)
        ->and($markE1After->component_scores['assignment'])->toEqual(7);

    // Confirm Quiz mapping directly (without homework)
    app(ActivityComponentMapperService::class)->apply($offering, $teacher, 'quiz');
    $markE1AfterQuiz = $markE1After->refresh();
    expect($markE1AfterQuiz->component_scores['quiz'])->toEqual(8)
        ->and(ActivityComponentMapping::query()->where('offering_id', $offering->id)->count())->toBe(2);

    // Check class activity report + XLSX & PDF exports
    $this->actingAs($academic)
        ->get(route('reports.activities.index', ['offering_id' => $offering->id]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('reports/activities')
            ->where('report.summary.activities_count', 3)
            ->where('report.summary.late_count', 1)
            ->where('report.summary.missing_ans_count', 1)
            ->where('report.summary.risk_flagged_count', 1),
        );

    $xlsxRes = $this->actingAs($academic)
        ->get(route('reports.activities.xlsx', ['offering_id' => $offering->id]))
        ->assertOk();

    $tmpXlsx = tempnam(sys_get_temp_dir(), 'act_rep_');
    file_put_contents((string) $tmpXlsx, (string) $xlsxRes->getContent());
    $reader = new XlsxReader((string) $tmpXlsx);
    expect($reader->sheetNames())
        ->toBe(['Activities Summary', 'Student Participation', 'Late & Missing List']);
    unset($reader);
    @unlink((string) $tmpXlsx);

    $pdfRes = $this->actingAs($academic)
        ->get(route('reports.activities.pdf', ['offering_id' => $offering->id]))
        ->assertOk();
    expect(str_starts_with((string) $pdfRes->getContent(), '%PDF-1.'))->toBeTrue();
});
