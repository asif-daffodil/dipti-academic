<?php

use App\Enums\AttendanceStatus;
use App\Enums\EnrollmentStatus;
use App\Enums\UserRole;
use App\Models\AssessmentMark;
use App\Models\AssessmentScheme;
use App\Models\AttendanceRecord;
use App\Models\Batch;
use App\Models\ClassSession;
use App\Models\Enrollment;
use App\Models\Offering;
use App\Models\Program;
use App\Models\Semester;
use App\Models\Student;
use App\Models\Subject;
use App\Models\User;
use App\Support\Spreadsheets\XlsxWriter;
use Database\Seeders\AssessmentSchemeSeeder;
use Database\Seeders\InstituteSettingSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;

beforeEach(function () {
    $this->seed([
        AssessmentSchemeSeeder::class,
        InstituteSettingSeeder::class,
    ]);
});

afterEach(function () {
    Carbon::setTestNow();
});

/**
 * Build an anonymized multi-sheet attendance XLSX fixture mirroring the DIPTI sample workbook variants:
 * - Two 'Follow Up' sheets (skipped automatically)
 * - Swapped Header Grid ('WebDev - A' where Row 12 says B=Student Name, C=ID while data puts B=ID, C=Student Name)
 * - Trailing summary columns (Total Classes, Attendance Marks, Class Status) and numeric header max row
 * - Excel serial dates, double-credit (2/0) cells, fractional cells, and Student Status counters block
 * - A second grid ('Security - E') at Row 10 with an invalid token cell for reconciliation verification
 */
function buildAnonymizedAttendanceWorkbook(): UploadedFile
{
    // Sheet 1: Follow Up sheet (Row 2 style)
    $followUpRows = [
        ['SL', 'Follow up sheet', '', '', '2026-05-01'],
        ['SL', 'Student ID', 'Students Name', 'Contact Number', 'Remarks'],
        [1, 'DSE-260950-01', 'Synthetic Alpha', '01700000001', 'Called'],
    ];

    // Sheet 2: Cloned Follow Up sheet
    $followUpCloneRows = [
        ['Follow UP'],
        ['', "Teacher's Name", 'Synthetic Instructor'],
        ['SL', 'Student Name', 'ID'],
    ];

    // Sheet 3: Real-style Swapped ID/Name Grid at Row 12 with 2-credit attendance & trailing summaries
    $webDevRows = array_fill(0, 18, []);
    $webDevRows[1] = [null, "Teacher's Name", 'Synthetic Instructor', null, null, null, null, null, 'Shift: Afternoon', null, null, null, null, null, null, 'Student Status'];
    $webDevRows[2] = [null, 'Course', 'DSE', null, null, null, null, null, 'Course Duration', null, null, null, '6 Months', null, null, 'Total Stu.', null, 5];
    $webDevRows[3] = [null, 'Subject', 'Node & API', null, null, null, null, null, 'Class Duration', null, null, null, '3 H', null, null, 'BT To', null, 1];
    $webDevRows[4] = [null, 'Batch', '950th BATCH', null, null, null, null, null, 'Start Date ', null, null, null, 46130, null, null, 'BT From', null, 0];
    $webDevRows[5] = [null, 'Teacher Sign', null, null, null, null, null, null, 'Finish Date ', null, null, null, null, null, null, 'Dout', null, 0];
    $webDevRows[7] = [null, null, null, null, null, null, null, null, 'Regular Class Attendance', null, 'Total Classes', 'Attendance Marks'];
    // Row 9 (index 8): Excel serial 46130 = 2026-04-18, string date 25/04/2026, serial 46144 = 2026-05-02
    $webDevRows[8] = [null, 'CLASS TIME: Saturday 3:00 PM', null, null, null, null, null, 46130, '25/04/2026', 46144];
    // Row 12 (index 11): Swapped header labels + summary columns K/L/M with numbers 6 & 7
    $webDevRows[11] = ['SL', 'Student Name', 'ID', 'Cell no', 'Email', 'Class Status', 'Accounts Status', 1, 2, 3, 'Class Status', 6, 7];
    // Row 14-16: Actual IDs in Col B (1), Names in Col C (2)
    $webDevRows[13] = [1, 'DSE-260950-01', 'Synthetic Learner One', 1700000101, 'one@example.invalid', 'Physical', 'Clear', 2, 2, 2, 'Active', 6, 7];
    $webDevRows[14] = [2, 'DSE-260950-02', 'Synthetic Learner Two', 1700000102, 'two@example.invalid', 'Online', 'Clear', 2, 0, 2, 'Active', 4, 5];
    $webDevRows[15] = [3, 'DSE-260950-99', 'Unmatched File Student', 1700000199, 'missing@example.invalid', 'Physical', 'Clear', 2, 2, 0, 'Active', 4, 5];
    $webDevRows[16] = ['Total Student=', 3];

    // Sheet 4: Row 10 Header Variant with skipped session #17 and one invalid token cell
    $secRows = array_fill(0, 14, []);
    $secRows[1] = [null, "Teacher's Name", 'Synthetic Two'];
    $secRows[8] = [null, null, null, null, null, null, null, '2026-05-01', '2026-05-02', '2026-05-08'];
    $secRows[9] = ['SL', 'Student Name', 'ID', 'Cell no', 'Email', 'Class Status', 'Accounts Status', 1, 2, 4, 'Class Status'];
    $secRows[11] = [1, 'DSE-260950-01', 'Synthetic Learner One', 1700000101, 'one@example.invalid', 'Physical', 'Clear', 1, 'XYZ', 1];

    $binary = (new XlsxWriter)->toBinary([
        ['name' => 'Follow Up WebDev', 'rows' => $followUpRows],
        ['name' => 'Follow UP React', 'rows' => $followUpCloneRows],
        ['name' => 'WebDev - A', 'rows' => $webDevRows],
        ['name' => 'Security - E', 'rows' => $secRows],
    ]);

    $tmp = tempnam(sys_get_temp_dir(), 'att_fixture_');
    file_put_contents($tmp, $binary);

    return new UploadedFile($tmp, 'anonymized-950-attendance.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
}

test('attendance XLSX importer skips Follow Up sheets, reconciles discrepancies, maps per-class credits, and commits cleanly', function () {
    $teacher = User::factory()->withRole(UserRole::Teacher)->create();
    $otherTeacher = User::factory()->withRole(UserRole::Teacher)->create();
    $accounts = User::factory()->withRole(UserRole::Accounts)->create();

    $program = Program::factory()->create(['code' => 'DSE']);
    $batch = Batch::factory()->create(['batch_number' => 950, 'label' => 'Batch 950']);
    $semester = Semester::factory()->create(['code' => 'SEM-2', 'name' => '2nd Semester', 'sequence_order' => 2]);
    $subject = Subject::factory()->create(['code' => 'NODE201', 'name' => 'WebDev']);
    $scheme = AssessmentScheme::query()->where('code', '2026-component')->firstOrFail();

    $offering = Offering::factory()->create([
        'batch_id' => $batch->id,
        'subject_id' => $subject->id,
        'semester_id' => $semester->id,
        'teacher_id' => $teacher->id,
        'assessment_scheme_id' => $scheme->id,
    ]);

    $stu1 = Student::factory()->create(['student_code' => 'DSE-260950-01', 'name' => 'Synthetic Learner One']);
    $stu2 = Student::factory()->create(['student_code' => 'DSE-260950-02', 'name' => 'Synthetic Learner Two']);
    $stuMissingFromSheet = Student::factory()->create(['student_code' => 'DSE-260950-04', 'name' => 'Synthetic Absent From File']);

    $enr1 = Enrollment::factory()->create(['student_id' => $stu1->id, 'batch_id' => $batch->id, 'program_id' => $program->id, 'status' => EnrollmentStatus::Active]);
    $enr2 = Enrollment::factory()->create(['student_id' => $stu2->id, 'batch_id' => $batch->id, 'program_id' => $program->id, 'status' => EnrollmentStatus::Active]);
    Enrollment::factory()->create(['student_id' => $stuMissingFromSheet->id, 'batch_id' => $batch->id, 'program_id' => $program->id, 'status' => EnrollmentStatus::Active]);

    $file = buildAnonymizedAttendanceWorkbook();

    // Authorization guards: Accounts and other teachers forbidden
    $this->actingAs($accounts)->postJson(route('attendance-imports.preview'), [
        'file' => $file,
        'offering_id' => $offering->id,
    ])->assertForbidden();

    $this->actingAs($otherTeacher)->postJson(route('attendance-imports.preview'), [
        'file' => $file,
        'offering_id' => $offering->id,
    ])->assertForbidden();

    // Dry-run preview with cell_value credit mode (reads 2 credits/class from WebDev - A)
    $previewRes = $this->actingAs($teacher)->postJson(route('attendance-imports.preview'), [
        'file' => $file,
        'offering_id' => $offering->id,
        'credit_mode' => 'cell_value',
    ])->assertOk();

    $preview = $previewRes->json();
    expect($preview['skipped_sheets'])->toHaveCount(2)
        ->and($preview['selected_sheet'])->toBe('WebDev - A')
        ->and($preview['available_sheets'])->toBe(['WebDev - A', 'Security - E'])
        ->and($preview['metadata']['duration_minutes'])->toBe(180)
        ->and($preview['metadata']['start_date'])->toBe('2026-04-18')
        ->and($preview['reconciliation']['sessions_detected'])->toBe(3)
        ->and((float) $preview['reconciliation']['held_credit_total'])->toBe(6.0)
        ->and($preview['reconciliation']['students_in_file'])->toBe(3)
        ->and($preview['reconciliation']['matched_students'])->toBe(2)
        ->and($preview['reconciliation']['unmatched_students'])->toHaveCount(1)
        ->and($preview['reconciliation']['unmatched_students'][0]['student_code'])->toBe('DSE-260950-99')
        ->and($preview['reconciliation']['missing_from_file'])->toHaveCount(1)
        ->and($preview['reconciliation']['missing_from_file'][0]['student_code'])->toBe('DSE-260950-04')
        ->and($preview['reconciliation']['counter_mismatches'])->not->toBeEmpty()
        ->and($preview['sessions_preview'][0]['session_date'])->toBe('2026-04-18')
        ->and($preview['sessions_preview'][1]['session_date'])->toBe('2026-04-25')
        ->and($preview['sessions_preview'][2]['session_date'])->toBe('2026-05-02');

    // Switching credit_mode mapping option to fixed_1 rescales all classes to 1 credit/class in preview
    $fixed1Preview = $this->actingAs($teacher)->postJson(route('attendance-imports.preview'), [
        'file' => $file,
        'offering_id' => $offering->id,
        'credit_mode' => 'fixed_1',
        'sheet_name' => 'WebDev - A',
    ])->assertOk()->json();

    expect((float) $fixed1Preview['reconciliation']['held_credit_total'])->toBe(3.0)
        ->and((float) $fixed1Preview['students_preview'][0]['attended_credit'])->toBe(3.0)
        ->and((float) $fixed1Preview['students_preview'][1]['attended_credit'])->toBe(2.0);

    // Invalid token sheet ('Security - E') reports invalid_cells in preview and blocks commit
    $secPreview = $this->actingAs($teacher)->postJson(route('attendance-imports.preview'), [
        'file' => $file,
        'offering_id' => $offering->id,
        'credit_mode' => 'cell_value',
        'sheet_name' => 'Security - E',
    ])->assertOk()->json();

    expect($secPreview['reconciliation']['sessions_detected'])->toBe(3)
        ->and($secPreview['reconciliation']['invalid_cells'])->toHaveCount(1)
        ->and($secPreview['reconciliation']['invalid_cells'][0]['value'])->toBe('XYZ');

    $this->actingAs($teacher)->postJson(route('attendance-imports.commit'), [
        'file' => $file,
        'offering_id' => $offering->id,
        'credit_mode' => 'cell_value',
        'sheet_name' => 'Security - E',
    ])->assertUnprocessable();

    // Commit 'WebDev - A' with cell_value (2 credits per class)
    $this->actingAs($teacher)->postJson(route('attendance-imports.commit'), [
        'file' => $file,
        'offering_id' => $offering->id,
        'credit_mode' => 'cell_value',
        'sheet_name' => 'WebDev - A',
    ])->assertOk()
        ->assertJsonPath('sheet_name', 'WebDev - A')
        ->assertJsonPath('sessions_created', 3)
        ->assertJsonPath('records_saved', 6)
        ->assertJsonPath('skipped_unmatched', 1);

    expect(ClassSession::query()->where('offering_id', $offering->id)->count())->toBe(3)
        ->and(AttendanceRecord::query()->count())->toBe(6);

    // Verify attendance sync into Marks module computes accurate marks from imported sessions
    // Student 1 attended 6/6 credits -> 7/7; Student 2 attended 4/6 credits -> round(4/6 * 7) = 5
    $this->actingAs($teacher)->post(route('marks.sync-attendance', $offering))->assertRedirect();

    $mark1 = AssessmentMark::query()->where('offering_id', $offering->id)->where('enrollment_id', $enr1->id)->firstOrFail();
    $mark2 = AssessmentMark::query()->where('offering_id', $offering->id)->where('enrollment_id', $enr2->id)->firstOrFail();

    expect($mark1->attendance_auto_score)->toBe(7.0)
        ->and($mark2->attendance_auto_score)->toBe(5.0);
});

test('authorized users can download a ready-to-import demo attendance XLSX while unauthorized users receive 403', function () {
    $teacher = User::factory()->withRole(UserRole::Teacher)->create();
    $otherTeacher = User::factory()->withRole(UserRole::Teacher)->create();
    $accounts = User::factory()->withRole(UserRole::Accounts)->create();

    $program = Program::factory()->create(['code' => 'DSE']);
    $batch = Batch::factory()->create(['batch_number' => 951, 'label' => 'Batch 951']);
    $semester = Semester::factory()->create(['code' => 'SEM-2', 'name' => '2nd Semester', 'sequence_order' => 2]);
    $subject = Subject::factory()->create(['code' => 'NODE202', 'name' => 'Node Demo']);
    $scheme = AssessmentScheme::query()->where('code', '2026-component')->firstOrFail();

    $offering = Offering::factory()->create([
        'batch_id' => $batch->id,
        'subject_id' => $subject->id,
        'semester_id' => $semester->id,
        'teacher_id' => $teacher->id,
        'assessment_scheme_id' => $scheme->id,
    ]);

    $s1 = Student::factory()->create(['student_code' => 'DSE-260951-01', 'name' => 'Demo Alpha']);
    $s2 = Student::factory()->create(['student_code' => 'DSE-260951-02', 'name' => 'Demo Beta']);
    Enrollment::factory()->create(['student_id' => $s1->id, 'batch_id' => $batch->id, 'program_id' => $program->id, 'status' => EnrollmentStatus::Active]);
    Enrollment::factory()->create(['student_id' => $s2->id, 'batch_id' => $batch->id, 'program_id' => $program->id, 'status' => EnrollmentStatus::Active]);

    $this->actingAs($accounts)
        ->get(route('attendance-imports.demo', ['offering_id' => $offering->id]))
        ->assertForbidden();

    $this->actingAs($otherTeacher)
        ->get(route('attendance-imports.demo', ['offering_id' => $offering->id]))
        ->assertForbidden();

    $res = $this->actingAs($teacher)
        ->get(route('attendance-imports.demo', ['offering_id' => $offering->id]))
        ->assertOk();

    $res->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');

    $tmp = tempnam(sys_get_temp_dir(), 'demo_att_');
    file_put_contents((string) $tmp, (string) $res->getContent());
    $uploaded = new UploadedFile((string) $tmp, 'demo-attendance.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);

    $previewRes = $this->actingAs($teacher)->postJson(route('attendance-imports.preview'), [
        'file' => $uploaded,
        'offering_id' => $offering->id,
        'credit_mode' => 'cell_value',
    ])->assertOk()->json();

    expect($previewRes['reconciliation']['students_in_file'])->toBe(2)
        ->and($previewRes['reconciliation']['matched_students'])->toBe(2)
        ->and($previewRes['reconciliation']['sessions_detected'])->toBe(6)
        ->and($previewRes['reconciliation']['invalid_cells'])->toBe([])
        ->and($previewRes['skipped_sheets'])->toHaveCount(1);

    @unlink((string) $tmp);
});

test('a teacher cannot overwrite sessions past the edit window by re-importing, while a coordinator can', function () {
    Carbon::setTestNow('2026-05-03 10:00:00');

    $teacher = User::factory()->withRole(UserRole::Teacher)->create();
    $coordinator = User::factory()->withRole(UserRole::CourseCoordinator)->create();
    $batch = Batch::factory()->create(['batch_number' => 950]);
    $offering = Offering::factory()->create(['batch_id' => $batch->id, 'teacher_id' => $teacher->id]);
    $student = Student::factory()->create(['student_code' => 'DSE-260950-01']);
    Enrollment::factory()->create(['student_id' => $student->id, 'batch_id' => $batch->id, 'status' => EnrollmentStatus::Active]);

    $import = fn (): array => [
        'file' => buildAnonymizedAttendanceWorkbook(),
        'offering_id' => $offering->id,
        'sheet_name' => 'WebDev - A',
    ];

    $this->actingAs($teacher)->postJson(route('attendance-imports.commit'), $import())->assertOk();
    AttendanceRecord::query()->update(['status' => AttendanceStatus::Absent, 'credit' => 0]);

    Carbon::setTestNow('2026-05-11 10:00:00');
    $this->actingAs($teacher)->postJson(route('attendance-imports.preview'), $import())
        ->assertOk()
        ->assertJsonPath('reconciliation.locked_sessions_count', 3)
        ->assertJsonPath('sessions_preview.0.edit_locked', true);
    $this->actingAs($teacher)->postJson(route('attendance-imports.commit'), $import())
        ->assertOk()
        ->assertJsonPath('sessions_updated', 0)
        ->assertJsonPath('skipped_locked_sessions', 3);
    expect(AttendanceRecord::query()->where('status', AttendanceStatus::Present)->count())->toBe(0);

    $this->actingAs($coordinator)->postJson(route('attendance-imports.commit'), $import())
        ->assertOk()
        ->assertJsonPath('sessions_updated', 3)
        ->assertJsonPath('skipped_locked_sessions', 0);
    expect(AttendanceRecord::query()->where('status', AttendanceStatus::Present)->count())->toBe(3);
});
