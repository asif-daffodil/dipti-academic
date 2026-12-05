<?php

use App\Enums\EnrollmentStatus;
use App\Enums\MarksWorkflowStatus;
use App\Enums\OfferingAssessmentType;
use App\Enums\ResultRunStatus;
use App\Enums\UserRole;
use App\Jobs\GenerateSemesterResultsJob;
use App\Models\AssessmentMark;
use App\Models\AssessmentScheme;
use App\Models\Batch;
use App\Models\Enrollment;
use App\Models\Offering;
use App\Models\Program;
use App\Models\PublishedResultSnapshot;
use App\Models\ResultRun;
use App\Models\Semester;
use App\Models\Student;
use App\Models\StudentSemesterResult;
use App\Models\Subject;
use App\Models\User;
use Database\Seeders\AssessmentSchemeSeeder;
use Database\Seeders\InstituteSettingSeeder;
use Tests\Support\XlsxReader;

beforeEach(function () {
    $this->seed([
        AssessmentSchemeSeeder::class,
        InstituteSettingSeeder::class,
    ]);
});

test('result generation uses only approved offerings, is idempotent, publishes immutable snapshots, and exports result sheet XLSX/PDF', function () {
    $academic = User::factory()->withRole(UserRole::AcademicSection)->create();
    $batch = Batch::factory()->create(['batch_number' => 98, 'label' => 'Batch 98']);
    $program = Program::factory()->create(['code' => 'DSE']);
    $semester = Semester::factory()->create(['code' => 'SEM-2', 'name' => '2nd Semester', 'sequence_order' => 2]);
    $scheme = AssessmentScheme::query()->where('code', '2026-component')->firstOrFail();

    $subjApproved = Subject::factory()->create(['code' => 'JS101', 'name' => 'JavaScript']);
    $subjDraft = Subject::factory()->create(['code' => 'ORA201', 'name' => 'Oracle Database']);

    $approvedOffering = Offering::factory()->create([
        'batch_id' => $batch->id,
        'subject_id' => $subjApproved->id,
        'semester_id' => $semester->id,
        'assessment_scheme_id' => $scheme->id,
        'assessment_type' => OfferingAssessmentType::Final,
        'marks_workflow_status' => MarksWorkflowStatus::Approved,
    ]);

    $unapprovedOffering = Offering::factory()->create([
        'batch_id' => $batch->id,
        'subject_id' => $subjDraft->id,
        'semester_id' => $semester->id,
        'assessment_scheme_id' => $scheme->id,
        'assessment_type' => OfferingAssessmentType::Final,
        'marks_workflow_status' => MarksWorkflowStatus::Draft,
    ]);

    $sPass = Student::factory()->create(['student_code' => 'DSE-260098-01', 'name' => 'Synthetic Pass']);
    $sFail = Student::factory()->create(['student_code' => 'DSE-260098-02', 'name' => 'Synthetic Fail']);
    $sEna = Student::factory()->create(['student_code' => 'DSE-260098-03', 'name' => 'Synthetic ENA']);
    $sDo = Student::factory()->create(['student_code' => 'DSE-260098-04', 'name' => 'Synthetic DO']);

    $ePass = Enrollment::factory()->create(['student_id' => $sPass->id, 'batch_id' => $batch->id, 'program_id' => $program->id]);
    $eFail = Enrollment::factory()->create(['student_id' => $sFail->id, 'batch_id' => $batch->id, 'program_id' => $program->id]);
    $eEna = Enrollment::factory()->create(['student_id' => $sEna->id, 'batch_id' => $batch->id, 'program_id' => $program->id]);
    $eDo = Enrollment::factory()->create(['student_id' => $sDo->id, 'batch_id' => $batch->id, 'program_id' => $program->id, 'status' => EnrollmentStatus::Do]);

    AssessmentMark::factory()->create([
        'offering_id' => $approvedOffering->id,
        'enrollment_id' => $ePass->id,
        'component_scores' => ['attendance' => 7, 'mid' => 19, 'viva' => 5, 'assignment' => 8, 'presentation' => 9, 'quiz' => 9, 'final_exam' => 23, 'practical' => 14],
    ]);
    AssessmentMark::factory()->create([
        'offering_id' => $approvedOffering->id,
        'enrollment_id' => $eFail->id,
        'component_scores' => ['attendance' => 2, 'mid' => 5, 'viva' => 2, 'assignment' => 2, 'presentation' => 2, 'quiz' => 2, 'final_exam' => 6, 'practical' => 3],
    ]);
    AssessmentMark::factory()->create([
        'offering_id' => $approvedOffering->id,
        'enrollment_id' => $eEna->id,
        'status_code' => 'ENA',
        'component_scores' => ['attendance' => 5, 'mid' => 12],
    ]);
    // Marks seeded on unapproved Draft offering must NOT be counted
    AssessmentMark::factory()->create([
        'offering_id' => $unapprovedOffering->id,
        'enrollment_id' => $ePass->id,
        'component_scores' => ['attendance' => 7, 'mid' => 19],
    ]);

    $this->actingAs($academic);

    $this->post(route('results.generate'), [
        'batch_id' => $batch->id,
        'semester_id' => $semester->id,
        'program_id' => $program->id,
        'assessment_type' => OfferingAssessmentType::Final->value,
    ])->assertRedirect();

    $run = ResultRun::query()->latest('id')->firstOrFail();

    // Run job a second time explicitly to verify idempotency
    app()->call([new GenerateSemesterResultsJob($run->id), 'handle']);
    $run->refresh();

    expect($run->status)->toBe(ResultRunStatus::Completed)
        ->and(StudentSemesterResult::query()->where('result_run_id', $run->id)->count())->toBe(4)
        ->and($run->unapproved_offerings)->toHaveCount(1)
        ->and($run->unapproved_offerings[0]['subject_code'])->toBe('ORA201')
        ->and($run->summary_stats['total_students'])->toBe(4)
        ->and($run->summary_stats['do_count'])->toBe(1)
        ->and($run->summary_stats['ena_count'])->toBe(1)
        ->and($run->summary_stats['passed_count'])->toBe(1)
        ->and($run->summary_stats['failed_count'])->toBe(1);

    $passRow = StudentSemesterResult::query()->where('result_run_id', $run->id)->where('student_id', $sPass->id)->firstOrFail();
    expect($passRow->grand_total)->toBe(94.0)
        ->and($passRow->grade)->toBe('A+')
        ->and($passRow->status_code)->toBe('PASS');

    // Publish initial v1 snapshot
    $this->post(route('results.publish', $run), [])->assertRedirect();
    $v1 = PublishedResultSnapshot::query()->where('result_run_id', $run->id)->firstOrFail();
    expect($v1->version)->toBe(1)->and($v1->is_current)->toBeTrue();

    // Export v1 XLSX and verify contents via XlsxReader
    $xlsxRes = $this->get(route('results.snapshot.xlsx', $v1));
    $xlsxRes->assertOk();
    $tmp = sys_get_temp_dir().'/published-v1.xlsx';
    file_put_contents($tmp, (string) $xlsxRes->getContent());
    $reader = new XlsxReader($tmp);
    $sheetRows = $reader->readSheet('Final Result');
    $failSheet = $reader->readSheet('Fail List');
    $enaSheet = $reader->readSheet('ENA List');
    @unlink($tmp);

    expect((string) ($sheetRows[6]['A'] ?? ''))->toBe('DSE-260098-01')
        ->and((string) ($sheetRows[6]['F'] ?? ''))->toBe('94')
        ->and((string) ($sheetRows[6]['H'] ?? ''))->toBe('A+')
        ->and((string) ($failSheet[3]['A'] ?? ''))->toBe('DSE-260098-02')
        ->and((string) ($enaSheet[3]['A'] ?? ''))->toBe('DSE-260098-03');

    // Export PDF and check binary header
    $pdfRes = $this->get(route('results.snapshot.pdf', $v1));
    $pdfRes->assertOk();
    expect((string) $pdfRes->getContent())->toStartWith('%PDF-1.');

    // Per-student result screen
    $this->get(route('results.student', [$run, $sPass]))->assertOk();

    // IMMUTABILITY CHECK: Mutate live AssessmentScheme A+ threshold after publication
    $def = $scheme->definition;
    $def['grade_bands'][0]['min'] = 99;
    $def['overall_rules']['grade_bands'][0]['min'] = 99;
    $scheme->update(['definition' => $def]);

    // Export v1 again -> frozen snapshot STILL outputs A+!
    $v1Fresh = $v1->fresh();
    expect($v1Fresh->payload['students'][0]['grade'])->toBe('A+')
        ->and($v1Fresh->scheme_snapshots['2026-component']['definition']['grade_bands'][0]['min'])->toBe(90);

    // Republish without reason must fail validation; with reason succeeds and creates v2
    $this->post(route('results.publish', $run), ['republish_reason' => ''])
        ->assertSessionHasErrors('republish_reason');

    $this->post(route('results.publish', $run), ['republish_reason' => 'Verified addendum'])
        ->assertRedirect();

    expect($v1->fresh()->is_current)->toBeFalse();
    $v2 = PublishedResultSnapshot::query()->where('is_current', true)->latest('id')->firstOrFail();
    expect($v2->version)->toBe(2)
        ->and($v2->supersedes_snapshot_id)->toBe($v1->id)
        ->and($v2->republish_reason)->toBe('Verified addendum');
});
