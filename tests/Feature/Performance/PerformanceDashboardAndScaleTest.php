<?php

use App\Domain\Performance\PerformanceDashboardService;
use App\Enums\ActivitySubmissionStatus;
use App\Enums\ActivityType;
use App\Enums\AttendanceStatus;
use App\Enums\ClassSessionStatus;
use App\Enums\EnrollmentStatus;
use App\Enums\OfferingAssessmentType;
use App\Enums\UserRole;
use App\Models\AssessmentScheme;
use App\Models\Batch;
use App\Models\ClassActivity;
use App\Models\ClassSession;
use App\Models\Offering;
use App\Models\Program;
use App\Models\Semester;
use App\Models\Subject;
use App\Models\User;
use Database\Seeders\AcademicCatalogSeeder;
use Database\Seeders\AssessmentSchemeSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

beforeEach(function (): void {
    $this->seed(AssessmentSchemeSeeder::class);
    $this->seed(AcademicCatalogSeeder::class);
});

it('evaluates configurable AND / OR risk-flag rules accurately', function (): void {
    $service = app(PerformanceDashboardService::class);

    // Combined AND rule (default): flagged only when BOTH attendance < threshold AND missing work >= min
    $both = $service->evaluateRiskFlag(65.0, 2, 75.0, 1, 'and', true);
    $attOnly = $service->evaluateRiskFlag(65.0, 0, 75.0, 1, 'and', true);
    $missOnly = $service->evaluateRiskFlag(90.0, 2, 75.0, 1, 'and', true);
    $noHeldSessions = $service->evaluateRiskFlag(0.0, 2, 75.0, 1, 'and', false);

    expect($both['is_at_risk'])->toBeTrue()
        ->and($both['reasons'])->toHaveCount(2)
        ->and($attOnly['is_at_risk'])->toBeFalse()
        ->and($missOnly['is_at_risk'])->toBeFalse()
        ->and($noHeldSessions['is_at_risk'])->toBeFalse();

    // Configurable OR mode flags on either condition
    expect($service->evaluateRiskFlag(90.0, 1, 75.0, 1, 'or', true)['is_at_risk'])->toBeTrue()
        ->and($service->evaluateRiskFlag(65.0, 0, 75.0, 1, 'or', true)['is_at_risk'])->toBeTrue();
});

it('serves role-aware dashboards without N+1 queries and uses proper indexes across 3,000 seeded students', function (): void {
    // Confirm key performance indexes exist
    $indexNames = static function (string $table): array {
        return array_map(static fn (array $idx): string => (string) $idx['name'], Schema::getIndexes($table));
    };

    expect($indexNames('class_activities'))->toContain('class_activities_offering_due_idx', 'class_activities_offering_type_idx')
        ->and($indexNames('activity_submissions'))->toContain('activity_submissions_enrollment_status_idx', 'activity_submissions_activity_status_idx')
        ->and($indexNames('enrollments'))->toContain('enrollments_batch_status_idx')
        ->and($indexNames('assessment_marks'))->toContain('assessment_marks_enrollment_offering_idx', 'assessment_marks_offering_score_idx')
        ->and($indexNames('class_sessions'))->toContain('class_sessions_offering_status_date_idx')
        ->and($indexNames('offerings'))->toContain('offerings_teacher_status_idx', 'offerings_batch_semester_idx');

    $teacher = User::factory()->teacher()->create();
    $otherTeacher = User::factory()->teacher()->create();
    $coordinator = User::factory()->create(['role' => UserRole::CourseCoordinator]);
    $academic = User::factory()->create(['role' => UserRole::AcademicSection]);

    $scheme = AssessmentScheme::query()->where('code', '2026-component')->firstOrFail();
    $program = Program::query()->where('code', 'DSE')->firstOrFail();
    $batch = Batch::query()->firstOrFail();
    $semester = Semester::query()->firstOrFail();
    $subject1 = Subject::query()->firstOrFail();
    $subject2 = Subject::query()->skip(1)->firstOrFail();

    $offering1 = Offering::factory()->create([
        'batch_id' => $batch->id,
        'subject_id' => $subject1->id,
        'semester_id' => $semester->id,
        'teacher_id' => $teacher->id,
        'assessment_scheme_id' => $scheme->id,
        'assessment_type' => OfferingAssessmentType::Final,
    ]);
    $offering1->programs()->sync([$program->id]);

    $offering2 = Offering::factory()->create([
        'batch_id' => $batch->id,
        'subject_id' => $subject2->id,
        'semester_id' => $semester->id,
        'teacher_id' => $otherTeacher->id,
        'assessment_scheme_id' => $scheme->id,
        'assessment_type' => OfferingAssessmentType::Final,
    ]);
    $offering2->programs()->sync([$program->id]);

    $now = now()->toDateTimeString();

    // Fast chunked insert of 3,000 anonymized students + enrollments
    $studentRows = [];
    for ($i = 1; $i <= 3000; $i++) {
        $studentRows[] = [
            'student_code' => sprintf('DSE-2691-%04d', $i),
            'name' => sprintf('Scale Test Student %04d', $i),
            'phone' => sprintf('01710%06d', $i),
            'status' => 'active',
            'created_at' => $now,
            'updated_at' => $now,
        ];
    }
    foreach (array_chunk($studentRows, 500) as $chunk) {
        DB::table('students')->insert($chunk);
    }

    $studentIds = DB::table('students')->orderBy('id')->pluck('id')->all();
    $enrollmentRows = [];
    foreach ($studentIds as $sid) {
        $enrollmentRows[] = [
            'student_id' => $sid,
            'batch_id' => $batch->id,
            'program_id' => $program->id,
            'status' => EnrollmentStatus::Active->value,
            'study_mode' => 'physical',
            'accounts_status' => 'clear',
            'created_at' => $now,
            'updated_at' => $now,
        ];
    }
    foreach (array_chunk($enrollmentRows, 500) as $chunk) {
        DB::table('enrollments')->insert($chunk);
    }

    $enrollmentIds = DB::table('enrollments')->where('batch_id', $batch->id)->orderBy('id')->pluck('id')->all();
    expect(count($enrollmentIds))->toBe(3000);

    // 2 held sessions for offering1 (every student 1..20 is low attendance = 50%; students 21..3000 are 100%)
    $cs1 = ClassSession::factory()->create(['offering_id' => $offering1->id, 'session_number' => 1, 'session_date' => '2026-11-01', 'status' => ClassSessionStatus::Held, 'session_credit' => 1.0]);
    $cs2 = ClassSession::factory()->create(['offering_id' => $offering1->id, 'session_number' => 2, 'session_date' => '2026-11-03', 'status' => ClassSessionStatus::Held, 'session_credit' => 1.0]);

    $attRows = [];
    foreach ($enrollmentIds as $idx => $eid) {
        $attRows[] = [
            'class_session_id' => $cs1->id,
            'enrollment_id' => $eid,
            'status' => AttendanceStatus::Present->value,
            'credit' => 1.0,
            'created_at' => $now,
            'updated_at' => $now,
        ];
        $attRows[] = [
            'class_session_id' => $cs2->id,
            'enrollment_id' => $eid,
            'status' => ($idx < 20 ? AttendanceStatus::Absent->value : AttendanceStatus::Present->value),
            'credit' => ($idx < 20 ? 0.0 : 1.0),
            'created_at' => $now,
            'updated_at' => $now,
        ];
    }
    foreach (array_chunk($attRows, 1000) as $chunk) {
        DB::table('attendance_records')->insert($chunk);
    }

    // Create 1 published activity + submissions across all 3,000 students (first 15 students marked ANS -> trigger risk flag = attendance 50% < 75% AND missing >= 1; students 16..20 submitted on time -> NOT flagged)
    $act1 = ClassActivity::factory()->create([
        'offering_id' => $offering1->id,
        'type' => ActivityType::Assignment,
        'title' => '3k Scale Assignment',
        'due_at' => now()->addDays(2),
        'max_marks' => 10,
    ]);

    $subRows = [];
    $markRows = [];
    foreach ($enrollmentIds as $idx => $eid) {
        $isAns = $idx < 15;
        $subRows[] = [
            'class_activity_id' => $act1->id,
            'enrollment_id' => $eid,
            'status' => $isAns ? ActivitySubmissionStatus::Missing->value : ActivitySubmissionStatus::Graded->value,
            'is_late' => false,
            'is_ans' => $isAns,
            'marks_obtained' => $isAns ? null : ($idx < 20 ? 6.0 : ($idx >= 2995 ? 10.0 : 8.0)),
            'created_at' => $now,
            'updated_at' => $now,
        ];
        $markRows[] = [
            'offering_id' => $offering1->id,
            'enrollment_id' => $eid,
            'component_scores' => json_encode(['assignment' => $isAns ? 0 : 8]),
            'total_score' => $isAns ? 32.0 : ($idx >= 2995 ? 96.0 : 75.0),
            'grade' => $isAns ? 'Fail' : ($idx >= 2995 ? 'A+' : 'B+'),
            'passed' => ! $isAns,
            'created_at' => $now,
            'updated_at' => $now,
        ];
    }
    foreach (array_chunk($subRows, 1000) as $chunk) {
        DB::table('activity_submissions')->insert($chunk);
    }
    foreach (array_chunk($markRows, 1000) as $chunk) {
        DB::table('assessment_marks')->insert($chunk);
    }

    // Measure exact query count on GET /reports/performance for Academic Section with 3,000 students in DB
    DB::flushQueryLog();
    DB::enableQueryLog();

    $academicRes = $this->actingAs($academic)->get(route('reports.performance'));
    $queryCountAcademic = count(DB::getQueryLog());
    DB::disableQueryLog();

    $academicRes->assertOk()->assertInertia(fn ($page) => $page
        ->component('reports/performance')
        ->where('stats.students_count', 3000)
        ->where('analytics.role_view', UserRole::AcademicSection->value)
        ->where('analytics.kpis.risk_flagged_count', 15)
        ->has('analytics.charts.offering_performance', 1)
        ->has('analytics.charts.marks_trend', 1)
        ->has('analytics.charts.activity_by_type', 1)
        ->has('analytics.charts.workflow_status', 1)
        ->has('analytics.top_performers', 5)
        ->has('analytics.bottom_performers', 5),
    );

    expect($queryCountAcademic)->toBeLessThanOrEqual(40);

    // Course Coordinator role view
    $this->actingAs($coordinator)
        ->get(route('reports.performance'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('analytics.role_view', UserRole::CourseCoordinator->value)
            ->where('analytics.kpis.risk_flagged_count', 15),
        );

    // Teacher sees ONLY their own offerings (teacher2 has 0 activities/attendance on offering2; teacher1 has offering1 with 15 risk-flagged)
    DB::flushQueryLog();
    DB::enableQueryLog();
    $teacher1Res = $this->actingAs($teacher)->get(route('reports.performance'));
    $queryCountTeacher = count(DB::getQueryLog());
    DB::disableQueryLog();

    $teacher1Res->assertOk()->assertInertia(fn ($page) => $page
        ->where('analytics.role_view', UserRole::Teacher->value)
        ->where('stats.students_count', null)
        ->where('stats.offerings_count', 1)
        ->where('analytics.kpis.risk_flagged_count', 15),
    );

    expect($queryCountTeacher)->toBeLessThanOrEqual(40);

    $this->actingAs($otherTeacher)
        ->get(route('reports.performance'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('stats.offerings_count', 1)
            ->where('analytics.kpis.risk_flagged_count', 0)
            ->where('analytics.kpis.attendance_percent', 0),
        );
});
