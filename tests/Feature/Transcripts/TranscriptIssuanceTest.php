<?php

use App\Enums\MarksWorkflowStatus;
use App\Enums\OfferingAssessmentType;
use App\Enums\ResultRunStatus;
use App\Enums\UserRole;
use App\Models\AssessmentMark;
use App\Models\AssessmentScheme;
use App\Models\Batch;
use App\Models\BulkTranscriptExport;
use App\Models\Enrollment;
use App\Models\Offering;
use App\Models\Program;
use App\Models\PublishedResultSnapshot;
use App\Models\ResultRun;
use App\Models\Semester;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Transcript;
use App\Models\User;
use Database\Seeders\AssessmentSchemeSeeder;
use Database\Seeders\InstituteSettingSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('local');
    $this->seed([
        AssessmentSchemeSeeder::class,
        InstituteSettingSeeder::class,
    ]);
});

test('official transcript PDF is generated from published snapshot only with verified SHA-256, QR verification URL without PII, reissue reason, and bulk ZIP', function () {
    $academic = User::factory()->withRole(UserRole::AcademicSection)->create();
    $batch = Batch::factory()->create(['batch_number' => 99, 'label' => 'Batch 99']);
    $program = Program::factory()->create(['code' => 'DSE', 'name' => 'Diploma in Software Engineering']);
    $semester = Semester::factory()->create(['code' => 'SEM-1', 'name' => '1st Semester', 'sequence_order' => 1]);
    $subject = Subject::factory()->create(['code' => 'JS101', 'name' => 'JavaScript']);
    $scheme = AssessmentScheme::query()->where('code', '2026-component')->firstOrFail();

    $offering = Offering::factory()->create([
        'batch_id' => $batch->id,
        'subject_id' => $subject->id,
        'semester_id' => $semester->id,
        'assessment_scheme_id' => $scheme->id,
        'assessment_type' => OfferingAssessmentType::Final,
        'marks_workflow_status' => MarksWorkflowStatus::Approved,
    ]);

    $student1 = Student::factory()->create([
        'student_code' => 'DSE-260099-01',
        'name' => 'Synthetic Transcript Scholar',
        'phone' => '01788887777',
        'email' => 'private.scholar@example.invalid',
    ]);
    $student2 = Student::factory()->create([
        'student_code' => 'DSE-260099-02',
        'name' => 'Synthetic Second Scholar',
    ]);
    $outsider = Student::factory()->create([
        'student_code' => 'DSE-260099-99',
        'name' => 'Synthetic Unpublished Learner',
    ]);

    $enr1 = Enrollment::factory()->create(['student_id' => $student1->id, 'batch_id' => $batch->id, 'program_id' => $program->id]);
    $enr2 = Enrollment::factory()->create(['student_id' => $student2->id, 'batch_id' => $batch->id, 'program_id' => $program->id]);

    AssessmentMark::factory()->create([
        'offering_id' => $offering->id,
        'enrollment_id' => $enr1->id,
        'component_scores' => ['attendance' => 7, 'mid' => 18, 'viva' => 5, 'assignment' => 7, 'presentation' => 9, 'quiz' => 8, 'final_exam' => 22, 'practical' => 14],
    ]);
    AssessmentMark::factory()->create([
        'offering_id' => $offering->id,
        'enrollment_id' => $enr2->id,
        'component_scores' => ['attendance' => 6, 'mid' => 15, 'viva' => 4, 'assignment' => 6, 'presentation' => 7, 'quiz' => 7, 'final_exam' => 18, 'practical' => 11],
    ]);

    $this->actingAs($academic);

    // Update institute settings with uploaded logo & signature image
    $logo = UploadedFile::fake()->image('institute-logo.png', 160, 60);
    $sig1 = UploadedFile::fake()->image('coord-sig.png', 140, 45);
    $this->post(route('institute.update'), [
        'institute_name' => 'DIPTI Synthetic Campus',
        'address' => 'Test Road, Dhaka',
        'logo' => $logo,
        'signatories' => [
            ['name' => 'Academic Director', 'title' => 'Academic Director', 'order' => 1],
        ],
        'signature_files' => [0 => $sig1],
    ])->assertRedirect();

    $this->post(route('results.generate'), [
        'batch_id' => $batch->id,
        'semester_id' => $semester->id,
        'program_id' => $program->id,
        'assessment_type' => OfferingAssessmentType::Final->value,
    ])->assertRedirect();

    $run = ResultRun::query()->latest('id')->firstOrFail();
    $this->post(route('results.publish', $run), [])->assertRedirect();
    $snapshot = PublishedResultSnapshot::query()->where('result_run_id', $run->id)->firstOrFail();

    // Issuing for an unpublished student not in snapshot must fail validation
    $this->post(route('transcripts.issue'), [
        'student_id' => $outsider->id,
        'published_result_snapshot_id' => $snapshot->id,
    ])->assertSessionHasErrors('student_id');

    // Issue official transcript for student 1
    $this->post(route('transcripts.issue'), [
        'student_id' => $student1->id,
        'published_result_snapshot_id' => $snapshot->id,
    ])->assertRedirect();

    $year = now()->format('Y');
    $tr1 = Transcript::query()->where('student_id', $student1->id)->firstOrFail();
    expect($tr1->transcript_number)->toBe("TR-{$year}-000001")
        ->and($tr1->version)->toBe(1)
        ->and($tr1->is_current)->toBeTrue()
        ->and($tr1->issued_by)->toBe($academic->id);

    Storage::disk('local')->assertExists($tr1->file_path);
    $pdfBytes = (string) Storage::disk('local')->get($tr1->file_path);
    expect($pdfBytes)->toStartWith('%PDF-1.')
        ->and(hash('sha256', $pdfBytes))->toBe($tr1->sha256_hash)
        ->and($pdfBytes)->toContain('Synthetic Transcript Scholar')
        ->and($pdfBytes)->toContain("TR-{$year}-000001")
        ->and($pdfBytes)->not->toContain('01788887777')
        ->and($pdfBytes)->not->toContain('private.scholar@example.invalid');

    // Public verification endpoint without login: verified & zero PII!
    auth()->logout();
    $verifyRes = $this->get(route('transcripts.verify', $tr1->verification_token));
    $verifyRes->assertOk();
    $verifyBody = (string) $verifyRes->getContent();
    expect($verifyBody)
        ->toContain("TR-{$year}-000001")
        ->toContain('Synthetic Transcript Scholar')
        ->not->toContain('01788887777')
        ->not->toContain('private.scholar@example.invalid');

    // Reissue without reason fails; reissue with reason supersedes v1
    $this->actingAs($academic);
    $this->post(route('transcripts.issue'), [
        'student_id' => $student1->id,
        'published_result_snapshot_id' => $snapshot->id,
        'reissue_reason' => '',
    ])->assertSessionHasErrors('reissue_reason');

    $this->post(route('transcripts.issue'), [
        'student_id' => $student1->id,
        'published_result_snapshot_id' => $snapshot->id,
        'reissue_reason' => 'Name spelling verified',
    ])->assertRedirect();

    $tr2 = Transcript::query()->where('student_id', $student1->id)->where('is_current', true)->firstOrFail();
    expect($tr1->fresh()->is_current)->toBeFalse()
        ->and($tr2->version)->toBe(2)
        ->and($tr2->supersedes_transcript_id)->toBe($tr1->id)
        ->and($tr2->transcript_number)->toBe("TR-{$year}-000002")
        ->and($tr2->reissue_reason)->toBe('Name spelling verified');

    // Bulk ZIP export across batch
    $this->post(route('transcripts.bulk-export'), [
        'published_result_snapshot_id' => $snapshot->id,
    ])->assertRedirect();

    $bulk = BulkTranscriptExport::query()->latest('id')->firstOrFail();
    expect($bulk->status)->toBe(ResultRunStatus::Completed)
        ->and($bulk->transcript_count)->toBe(2)
        ->and($bulk->zip_path)->not->toBeNull();

    Storage::disk('local')->assertExists((string) $bulk->zip_path);

    $this->get(route('transcripts.bulk-download', $bulk))
        ->assertOk()
        ->assertHeader('content-type', 'application/zip');
});
