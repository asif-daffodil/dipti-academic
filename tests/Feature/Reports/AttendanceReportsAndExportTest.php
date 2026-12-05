<?php

use App\Enums\AttendanceStatus;
use App\Enums\ClassSessionStatus;
use App\Enums\EnrollmentStatus;
use App\Enums\OfferingShift;
use App\Enums\UserRole;
use App\Models\AssessmentScheme;
use App\Models\Batch;
use App\Models\Enrollment;
use App\Models\Offering;
use App\Models\Program;
use App\Models\Semester;
use App\Models\Student;
use App\Models\Subject;
use App\Models\User;
use App\Support\Spreadsheets\XlsxReader;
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

test('attendance reports filter by program, batch, offering, teacher, shift, dates, detect thresholds, and export XLSX/PDF snapshots', function () {
    $teacherA = User::factory()->withRole(UserRole::Teacher)->create(['name' => 'Synthetic Teacher Alpha']);
    $teacherB = User::factory()->withRole(UserRole::Teacher)->create(['name' => 'Synthetic Teacher Beta']);
    $academic = User::factory()->withRole(UserRole::AcademicSection)->create();

    $progDse = Program::factory()->create(['code' => 'DSE', 'name' => 'Diploma in Software Engineering']);
    $progCwec = Program::factory()->create(['code' => 'CWEC', 'name' => 'Certificate in Web E-Commerce']);
    $batch = Batch::factory()->create(['batch_number' => 960, 'label' => 'Batch 960']);
    $semester = Semester::factory()->create(['code' => 'SEM-2', 'name' => '2nd Semester', 'sequence_order' => 2]);
    $subjJs = Subject::factory()->create(['code' => 'JS101', 'name' => 'JavaScript']);
    $subjCss = Subject::factory()->create(['code' => 'CSS101', 'name' => 'Tailwind UI']);
    $scheme = AssessmentScheme::query()->where('code', '2026-component')->firstOrFail();

    $offeringA = Offering::factory()->create([
        'batch_id' => $batch->id,
        'subject_id' => $subjJs->id,
        'semester_id' => $semester->id,
        'teacher_id' => $teacherA->id,
        'assessment_scheme_id' => $scheme->id,
        'shift' => OfferingShift::Afternoon,
    ]);
    $offeringA->programs()->attach($progDse->id);

    $offeringB = Offering::factory()->create([
        'batch_id' => $batch->id,
        'subject_id' => $subjCss->id,
        'semester_id' => $semester->id,
        'teacher_id' => $teacherB->id,
        'assessment_scheme_id' => $scheme->id,
        'shift' => OfferingShift::Evening,
    ]);
    $offeringB->programs()->attach($progCwec->id);

    $stuGood = Student::factory()->create(['student_code' => 'DSE-260960-01', 'name' => 'Regular Attendee']);
    $stuAbsent = Student::factory()->create(['student_code' => 'DSE-260960-02', 'name' => 'Consecutive Absentee']);
    $stuOtherProg = Student::factory()->create(['student_code' => 'CWEC-260960-01', 'name' => 'Other Program Learner']);

    $enrGood = Enrollment::factory()->create(['student_id' => $stuGood->id, 'batch_id' => $batch->id, 'program_id' => $progDse->id, 'status' => EnrollmentStatus::Active]);
    $enrAbsent = Enrollment::factory()->create(['student_id' => $stuAbsent->id, 'batch_id' => $batch->id, 'program_id' => $progDse->id, 'status' => EnrollmentStatus::Active]);
    $enrOther = Enrollment::factory()->create(['student_id' => $stuOtherProg->id, 'batch_id' => $batch->id, 'program_id' => $progCwec->id, 'status' => EnrollmentStatus::Active]);

    $offeringA->enrollments()->attach([$enrGood->id, $enrAbsent->id]);
    $offeringB->enrollments()->attach([$enrOther->id]);

    // Record 4 Held classes in November 2026 (2026-11-02, 04, 06 in Week 45; 2026-11-11 in Week 46)
    $dates = ['2026-11-02', '2026-11-04', '2026-11-06', '2026-11-11'];
    foreach ($dates as $idx => $date) {
        $this->actingAs($teacherA)->postJson(route('attendance.sessions.store', $offeringA), [
            'session_date' => $date,
            'session_number' => $idx + 1,
            'status' => ClassSessionStatus::Held->value,
            'session_credit' => 1.0,
        ])->assertCreated();

        $session = $offeringA->classSessions()->where('session_number', $idx + 1)->firstOrFail();

        $this->actingAs($teacherA)->postJson(route('attendance.sessions.save', $session), [
            'entries' => [
                ['enrollment_id' => $enrGood->id, 'status' => AttendanceStatus::Present->value],
                // Absent on sessions 1, 2, 3 (3 consecutive!) and Present on session 4 (1/4 = 25%)
                ['enrollment_id' => $enrAbsent->id, 'status' => $idx < 3 ? AttendanceStatus::Absent->value : AttendanceStatus::Present->value],
            ],
        ])->assertOk();
    }

    // Teacher B submits November attendance late for compliance variety
    $this->actingAs($teacherB)->postJson(route('attendance.sessions.store', $offeringB), [
        'session_date' => '2026-11-03',
        'status' => ClassSessionStatus::Held->value,
    ])->assertCreated();

    Carbon::setTestNow('2026-12-12 10:00:00');
    $this->actingAs($teacherB)->postJson(route('attendance.monthly.submit', $offeringB), [
        'year_month' => '2026-11',
    ])->assertOk();

    // Teacher A reports are scoped strictly to Teacher A (never includes Teacher B's offering/student)
    $this->actingAs($teacherA)->get(route('reports.attendance.index', [
        'offering_id' => $offeringB->id,
    ]))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
        ->component('reports/index')
        ->where('report.student_summary', [])
    );

    // Academic Section queries filtered report on offeringA with week absent_grouping & consecutive >= 3
    $this->actingAs($academic)->get(route('reports.attendance.index', [
        'program_id' => $progDse->id,
        'batch_id' => $batch->id,
        'offering_id' => $offeringA->id,
        'shift' => OfferingShift::Afternoon->value,
        'date_from' => '2026-11-01',
        'date_to' => '2026-11-30',
        'low_attendance_percent' => 75,
        'consecutive_absences' => 3,
        'absent_min_classes' => 2,
        'absent_grouping' => 'week',
    ]))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
        ->component('reports/index')
        ->where('report.class_sheet.header.teacher_name', 'Synthetic Teacher Alpha')
        ->where('report.class_sheet.header.counters.total', 2)
        ->has('report.class_sheet.sessions', 4)
        ->has('report.low_attendance', 1)
        ->where('report.low_attendance.0.student_code', 'DSE-260960-02')
        ->where('report.low_attendance.0.attendance_percent', 25)
        ->has('report.consecutive_absences', 1)
        ->where('report.consecutive_absences.0.max_consecutive_absences', 3)
        ->has('report.absent_report', 1)
        ->where('report.absent_report.0.absent_count', 3)
        ->where('report.submission_compliance.0.compliance_state', 'Overdue')
    );

    // Compliance snapshot across all offerings includes Teacher B's Submitted Late month
    $allRes = $this->actingAs($academic)->get(route('reports.attendance.index'));
    $allRes->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
        ->has('report.submission_compliance', 2)
    );

    // Export XLSX & parse back with XlsxReader to verify exact snapshot structure
    $xlsxRes = $this->actingAs($academic)->get(route('reports.attendance.xlsx', [
        'offering_id' => $offeringA->id,
        'low_attendance_percent' => 75,
        'consecutive_absences' => 3,
        'absent_min_classes' => 2,
        'absent_grouping' => 'week',
    ]));
    $xlsxRes->assertOk();

    $tmpXlsx = tempnam(sys_get_temp_dir(), 'att_rep_');
    file_put_contents((string) $tmpXlsx, (string) $xlsxRes->getContent());
    $reader = new XlsxReader((string) $tmpXlsx);

    expect($reader->sheetNames())->toBe([
        'Class Attendance',
        'Student Summary',
        'Low Attendance',
        'Consecutive Absences',
        'Submission Compliance',
        'Absent Report',
    ]);

    $classGrid = $reader->readSheet('Class Attendance');
    expect(implode(' ', $classGrid[2] ?? []))->toContain('Synthetic Teacher Alpha')
        ->and(implode(' ', $classGrid[3] ?? []))->toContain('Total Stu.')
        ->and($classGrid[9]['B'] ?? null)->toBe('DSE-260960-01')
        ->and($classGrid[10]['B'] ?? null)->toBe('DSE-260960-02')
        ->and((float) ($classGrid[9]['J'] ?? 0))->toBe(4.0)
        ->and((float) ($classGrid[10]['J'] ?? 0))->toBe(1.0);
    @unlink((string) $tmpXlsx);

    // Export PDF snapshot
    $pdfRes = $this->actingAs($academic)->get(route('reports.attendance.pdf', [
        'offering_id' => $offeringA->id,
    ]));
    $pdfRes->assertOk()->assertHeader('content-type', 'application/pdf');
    expect((string) $pdfRes->getContent())
        ->toStartWith('%PDF-1.')
        ->toContain('DSE-260960-01')
        ->toContain('DSE-260960-02');
});
