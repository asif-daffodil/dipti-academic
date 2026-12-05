<?php

use App\Domain\Certificates\CertificateHmacSigner;
use App\Enums\AccountsStatus;
use App\Enums\CertificateStatus;
use App\Enums\CertificateTemplateType;
use App\Enums\EnrollmentStatus;
use App\Enums\MarksWorkflowStatus;
use App\Enums\OfferingAssessmentType;
use App\Enums\ProgramCredentialType;
use App\Enums\ResultRunStatus;
use App\Enums\StudentStatus;
use App\Enums\UserRole;
use App\Models\AssessmentMark;
use App\Models\AssessmentScheme;
use App\Models\AuditLog;
use App\Models\Batch;
use App\Models\BulkCertificateExport;
use App\Models\Certificate;
use App\Models\CertificateVerificationLog;
use App\Models\Enrollment;
use App\Models\Offering;
use App\Models\Program;
use App\Models\PublishedResultSnapshot;
use App\Models\ResultRun;
use App\Models\Semester;
use App\Models\Student;
use App\Models\Subject;
use App\Models\User;
use Database\Seeders\AssessmentSchemeSeeder;
use Database\Seeders\InstituteSettingSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use Tests\Support\QrCodeDecoder;

beforeEach(function () {
    Storage::fake('local');
    $this->seed([
        AssessmentSchemeSeeder::class,
        InstituteSettingSeeder::class,
    ]);
});

/**
 * Helper to publish a Final result snapshot via the real Result Generation pipeline.
 *
 * @param  list<array{enrollment: Enrollment, passed: bool}>  $entries
 */
function publishFinalSnapshotForTest(
    User $actor,
    Program $program,
    Batch $batch,
    Semester $semester,
    Subject $subject,
    array $entries,
): PublishedResultSnapshot {
    $scheme = AssessmentScheme::query()->where('code', '2026-component')->firstOrFail();

    $offering = Offering::factory()->create([
        'batch_id' => $batch->id,
        'subject_id' => $subject->id,
        'semester_id' => $semester->id,
        'assessment_scheme_id' => $scheme->id,
        'assessment_type' => OfferingAssessmentType::Final,
        'marks_workflow_status' => MarksWorkflowStatus::Approved,
    ]);

    foreach ($entries as $entry) {
        AssessmentMark::factory()->create([
            'offering_id' => $offering->id,
            'enrollment_id' => $entry['enrollment']->id,
            'component_scores' => $entry['passed']
                ? ['attendance' => 7, 'mid' => 18, 'viva' => 5, 'assignment' => 7, 'presentation' => 9, 'quiz' => 8, 'final_exam' => 22, 'practical' => 14]
                : ['attendance' => 2, 'mid' => 5, 'viva' => 1, 'assignment' => 2, 'presentation' => 2, 'quiz' => 2, 'final_exam' => 5, 'practical' => 4],
        ]);
    }

    test()->actingAs($actor);

    test()->post(route('results.generate'), [
        'batch_id' => $batch->id,
        'semester_id' => $semester->id,
        'program_id' => $program->id,
        'assessment_type' => OfferingAssessmentType::Final->value,
    ])->assertRedirect();

    $run = ResultRun::query()->latest('id')->firstOrFail();
    test()->post(route('results.publish', $run), [])->assertRedirect();

    return PublishedResultSnapshot::query()
        ->where('result_run_id', $run->id)
        ->firstOrFail();
}

test('certificate eligibility rules block ineligible students, honor institute config toggles, and enforce RBAC', function () {
    $academic = User::factory()->withRole(UserRole::AcademicSection)->create();
    $teacher = User::factory()->withRole(UserRole::Teacher)->create();
    $accounts = User::factory()->withRole(UserRole::Accounts)->create();
    $followUp = User::factory()->withRole(UserRole::FollowUpTeam)->create();

    $program = Program::factory()->create([
        'code' => 'DSE',
        'name' => 'Diploma in Software Engineering',
        'credential_type' => ProgramCredentialType::Diploma,
    ]);
    $batch = Batch::factory()->create(['batch_number' => 901, 'label' => 'Batch 901']);
    $semester = Semester::factory()->create(['code' => 'FIN-1', 'name' => 'Final Semester', 'sequence_order' => 1]);
    $subject = Subject::factory()->create(['code' => 'JS101', 'name' => 'JavaScript']);

    $enrCompletedPass = Enrollment::factory()->create([
        'batch_id' => $batch->id,
        'program_id' => $program->id,
        'status' => EnrollmentStatus::Completed,
        'accounts_status' => AccountsStatus::Clear,
    ]);
    $enrActivePass = Enrollment::factory()->create([
        'batch_id' => $batch->id,
        'program_id' => $program->id,
        'status' => EnrollmentStatus::Active,
        'accounts_status' => AccountsStatus::Clear,
    ]);
    $enrPaymentHold = Enrollment::factory()->create([
        'batch_id' => $batch->id,
        'program_id' => $program->id,
        'status' => EnrollmentStatus::Completed,
        'accounts_status' => AccountsStatus::PaymentHold,
    ]);
    $studentHold = Student::factory()->create(['status' => StudentStatus::Hold]);
    $enrStudentHold = Enrollment::factory()->create([
        'student_id' => $studentHold->id,
        'batch_id' => $batch->id,
        'program_id' => $program->id,
        'status' => EnrollmentStatus::Completed,
        'accounts_status' => AccountsStatus::Clear,
    ]);
    $enrFailed = Enrollment::factory()->create([
        'batch_id' => $batch->id,
        'program_id' => $program->id,
        'status' => EnrollmentStatus::Completed,
        'accounts_status' => AccountsStatus::Clear,
    ]);
    $enrUnpublished = Enrollment::factory()->create([
        'batch_id' => $batch->id,
        'program_id' => $program->id,
        'status' => EnrollmentStatus::Completed,
        'accounts_status' => AccountsStatus::Clear,
    ]);

    $snapshot = publishFinalSnapshotForTest($academic, $program, $batch, $semester, $subject, [
        ['enrollment' => $enrCompletedPass, 'passed' => true],
        ['enrollment' => $enrActivePass, 'passed' => true],
        ['enrollment' => $enrPaymentHold, 'passed' => true],
        ['enrollment' => $enrStudentHold, 'passed' => true],
        ['enrollment' => $enrFailed, 'passed' => false],
    ]);

    // Default eligibility blocks active enrollment, payment hold, student hold, fail result, and unpublished record
    $this->actingAs($academic);
    foreach ([$enrActivePass, $enrPaymentHold, $enrStudentHold, $enrFailed, $enrUnpublished] as $blocked) {
        $this->post(route('certificates.issue'), [
            'enrollment_id' => $blocked->id,
            'published_result_snapshot_id' => $snapshot->id,
        ])->assertSessionHasErrors('eligibility');
    }

    // RBAC checks
    $this->actingAs($teacher)->get(route('certificates.index'))->assertForbidden();
    $this->actingAs($teacher)->post(route('certificates.issue'), ['enrollment_id' => $enrCompletedPass->id])->assertForbidden();

    $this->actingAs($accounts)->get(route('certificates.index'))->assertOk();
    $this->actingAs($accounts)->post(route('certificates.issue'), ['enrollment_id' => $enrCompletedPass->id])->assertForbidden();

    $this->actingAs($followUp)->post(route('certificates.issue'), ['enrollment_id' => $enrCompletedPass->id])->assertForbidden();

    // SuperAdmin / AcademicSection updates eligibility rules to allow active & payment_hold
    $this->actingAs($academic)->post(route('institute.update'), [
        'institute_name' => 'DIPTI Synthetic Campus',
        'address' => 'Test Road, Dhaka',
        'signatories' => [
            ['name' => 'Academic Head', 'title' => 'Academic Head', 'order' => 1],
        ],
        'certificate_eligibility' => [
            'require_program_completed' => '0',
            'require_final_passed_published' => '1',
            'disallow_payment_hold' => '0',
            'disallow_student_hold' => '1',
        ],
    ])->assertRedirect();

    $this->post(route('certificates.issue'), [
        'enrollment_id' => $enrActivePass->id,
        'published_result_snapshot_id' => $snapshot->id,
    ])->assertRedirect();

    $this->post(route('certificates.issue'), [
        'enrollment_id' => $enrPaymentHold->id,
        'published_result_snapshot_id' => $snapshot->id,
    ])->assertRedirect();

    // Still enforces failed & student hold
    $this->post(route('certificates.issue'), [
        'enrollment_id' => $enrFailed->id,
        'published_result_snapshot_id' => $snapshot->id,
    ])->assertSessionHasErrors('eligibility');

    $this->post(route('certificates.issue'), [
        'enrollment_id' => $enrStudentHold->id,
        'published_result_snapshot_id' => $snapshot->id,
    ])->assertSessionHasErrors('eligibility');

    expect(Certificate::query()->count())->toBe(2);
});

test('diploma vs certificate templates render distinct PDFs with HMAC signatures, decoded QR URLs, and reprint audits', function () {
    $academic = User::factory()->withRole(UserRole::AcademicSection)->create();
    $this->actingAs($academic);

    $this->post(route('institute.update'), [
        'institute_name' => 'DIPTI Synthetic Campus',
        'address' => '14 Green Road, Dhaka',
        'logo' => UploadedFile::fake()->image('logo.png', 160, 60),
        'signatories' => [
            ['name' => 'Principal Officer', 'title' => 'Principal', 'order' => 1],
        ],
        'signature_files' => [0 => UploadedFile::fake()->image('principal.png', 140, 40)],
    ])->assertRedirect();

    $semester = Semester::factory()->create(['code' => 'S1', 'name' => 'Final Term', 'sequence_order' => 1]);
    $subject = Subject::factory()->create(['code' => 'WEB101', 'name' => 'Web Architecture']);

    // Diploma program
    $diplomaProgram = Program::factory()->create([
        'code' => 'DSE',
        'name' => 'Diploma in Software Engineering',
        'credential_type' => ProgramCredentialType::Diploma,
        'duration_months' => 12,
    ]);
    $diplomaBatch = Batch::factory()->create(['batch_number' => 911, 'label' => 'Batch 911']);
    $diplomaStudent = Student::factory()->create([
        'student_code' => 'DSE-911-01',
        'name' => 'Diploma Synthetic Graduate',
        'phone' => '01711112222',
        'email' => 'diploma.private@example.invalid',
    ]);
    $diplomaEnrollment = Enrollment::factory()->create([
        'student_id' => $diplomaStudent->id,
        'batch_id' => $diplomaBatch->id,
        'program_id' => $diplomaProgram->id,
        'status' => EnrollmentStatus::Completed,
    ]);
    $diplomaSnapshot = publishFinalSnapshotForTest($academic, $diplomaProgram, $diplomaBatch, $semester, $subject, [
        ['enrollment' => $diplomaEnrollment, 'passed' => true],
    ]);

    // Certificate program
    $certProgram = Program::factory()->create([
        'code' => 'CWEC',
        'name' => 'Certified Web E-Commerce Specialist',
        'credential_type' => ProgramCredentialType::Certificate,
        'duration_months' => 6,
    ]);
    $certBatch = Batch::factory()->create(['batch_number' => 912, 'label' => 'Batch 912']);
    $certStudent = Student::factory()->create([
        'student_code' => 'CWEC-912-01',
        'name' => 'Certificate Synthetic Graduate',
    ]);
    $certEnrollment = Enrollment::factory()->create([
        'student_id' => $certStudent->id,
        'batch_id' => $certBatch->id,
        'program_id' => $certProgram->id,
        'status' => EnrollmentStatus::Completed,
    ]);
    $certSnapshot = publishFinalSnapshotForTest($academic, $certProgram, $certBatch, $semester, $subject, [
        ['enrollment' => $certEnrollment, 'passed' => true],
    ]);

    $this->post(route('certificates.issue'), [
        'enrollment_id' => $diplomaEnrollment->id,
        'published_result_snapshot_id' => $diplomaSnapshot->id,
    ])->assertRedirect();

    $this->post(route('certificates.issue'), [
        'enrollment_id' => $certEnrollment->id,
        'published_result_snapshot_id' => $certSnapshot->id,
    ])->assertRedirect();

    $year = now()->utc()->format('Y');
    $diploma = Certificate::query()->where('enrollment_id', $diplomaEnrollment->id)->firstOrFail();
    $certificate = Certificate::query()->where('enrollment_id', $certEnrollment->id)->firstOrFail();

    expect($diploma->certificate_number)->toBe("CERT-DSE-{$year}-000001")
        ->and($diploma->template_type)->toBe(CertificateTemplateType::Diploma)
        ->and(strlen($diploma->verification_code))->toBeGreaterThanOrEqual(12)
        ->and($certificate->certificate_number)->toBe("CERT-CWEC-{$year}-000001")
        ->and($certificate->template_type)->toBe(CertificateTemplateType::Certificate)
        ->and(strlen($certificate->verification_code))->toBeGreaterThanOrEqual(12);

    $signer = app(CertificateHmacSigner::class);
    expect($signer->verify($diploma))->toBeTrue()
        ->and($signer->verify($certificate))->toBeTrue();

    $diplomaPdf = (string) Storage::disk('local')->get($diploma->file_path);
    $certificatePdf = (string) Storage::disk('local')->get($certificate->file_path);

    // Distinct PDF layout, orientation, titles, printed code/URL, SHA-256, and zero PII
    expect(hash('sha256', $diplomaPdf))->toBe($diploma->pdf_sha256)
        ->and($diplomaPdf)->toContain('MediaBox [0 0 841.89 595.28]')
        ->and($diplomaPdf)->toContain('DIPLOMA CERTIFICATE')
        ->and($diplomaPdf)->toContain('OFFICIAL DIPLOMA')
        ->and($diplomaPdf)->toContain($diploma->verification_code)
        ->and($diplomaPdf)->toContain(route('certificates.verify.code', ['code' => $diploma->verification_code]))
        ->and($diplomaPdf)->not->toContain('01711112222')
        ->and($diplomaPdf)->not->toContain('diploma.private@example.invalid');

    expect(hash('sha256', $certificatePdf))->toBe($certificate->pdf_sha256)
        ->and($certificatePdf)->toContain('MediaBox [0 0 595.28 841.89]')
        ->and($certificatePdf)->toContain('CERTIFICATE OF COMPLETION')
        ->and($certificatePdf)->toContain('OFFICIAL CERTIFICATE')
        ->and($certificatePdf)->toContain($certificate->verification_code)
        ->and($certificatePdf)->toContain(route('certificates.verify.code', ['code' => $certificate->verification_code]));

    // Embedded QR matrix rendered inside the PDF decodes back to the exact verification URL
    $decoder = new QrCodeDecoder;
    $decodedDiplomaUrl = $decoder->decodeMatrix($decoder->extractMatrixFromPdf($diplomaPdf));
    $decodedCertUrl = $decoder->decodeMatrix($decoder->extractMatrixFromPdf($certificatePdf));

    expect($decodedDiplomaUrl)->toBe(route('certificates.verify.code', ['code' => $diploma->verification_code]))
        ->and($decodedCertUrl)->toBe(route('certificates.verify.code', ['code' => $certificate->verification_code]));

    // Reprint returns PDF, increments reprint_count, and records AuditLog
    $reprintResponse = $this->get(route('certificates.reprint', $diploma));
    $reprintResponse->assertOk()->assertHeader('content-type', 'application/pdf');
    expect($diploma->fresh()?->reprint_count)->toBe(1)
        ->and(AuditLog::query()->where('auditable_type', Certificate::class)->where('auditable_id', $diploma->id)->where('reason', 'Reprinted certificate PDF')->exists())->toBeTrue();
});

test('public verification supports valid, superseded, revoked, unknown, tampered DB detection, and rate limiting without PII', function () {
    $academic = User::factory()->withRole(UserRole::AcademicSection)->create();
    $accounts = User::factory()->withRole(UserRole::Accounts)->create();

    $program = Program::factory()->create([
        'code' => 'DSE',
        'name' => 'Diploma in Software Engineering',
        'credential_type' => ProgramCredentialType::Diploma,
    ]);
    $batch = Batch::factory()->create(['batch_number' => 920, 'label' => 'Batch 920']);
    $semester = Semester::factory()->create(['code' => 'SEM-F', 'name' => 'Final', 'sequence_order' => 1]);
    $subject = Subject::factory()->create(['code' => 'ORA101', 'name' => 'Oracle']);

    $student1 = Student::factory()->create([
        'student_code' => 'DSE-920-01',
        'name' => 'Public Verify Scholar',
        'phone' => '01799998888',
        'email' => 'hidden.scholar@example.invalid',
    ]);
    $student2 = Student::factory()->create([
        'student_code' => 'DSE-920-02',
        'name' => 'Tamper Target Scholar',
    ]);

    $enr1 = Enrollment::factory()->create([
        'student_id' => $student1->id,
        'batch_id' => $batch->id,
        'program_id' => $program->id,
        'status' => EnrollmentStatus::Completed,
    ]);
    $enr2 = Enrollment::factory()->create([
        'student_id' => $student2->id,
        'batch_id' => $batch->id,
        'program_id' => $program->id,
        'status' => EnrollmentStatus::Completed,
    ]);

    $snapshot = publishFinalSnapshotForTest($academic, $program, $batch, $semester, $subject, [
        ['enrollment' => $enr1, 'passed' => true],
        ['enrollment' => $enr2, 'passed' => true],
    ]);

    $this->actingAs($academic);
    $this->post(route('certificates.issue'), ['enrollment_id' => $enr1->id, 'published_result_snapshot_id' => $snapshot->id])->assertRedirect();
    $this->post(route('certificates.issue'), ['enrollment_id' => $enr2->id, 'published_result_snapshot_id' => $snapshot->id])->assertRedirect();

    $v1 = Certificate::query()->where('enrollment_id', $enr1->id)->firstOrFail();
    $tamperTarget = Certificate::query()->where('enrollment_id', $enr2->id)->firstOrFail();

    // Guest browsing /verify and /verify/{code}: VALID by verification code AND by certificate number
    auth()->logout();
    $this->get(route('certificates.verify.index'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->component('certificates/verify')->where('result', null));

    $validRes = $this->get(route('certificates.verify.code', ['code' => $v1->verification_code]));
    $validRes->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
        ->component('certificates/verify')
        ->where('result.status', 'VALID')
        ->where('result.integrity_valid', true)
        ->where('result.details.certificate_number', $v1->certificate_number)
        ->where('result.details.student_name', 'Public Verify Scholar')
        ->where('result.details.program_name', 'Diploma in Software Engineering')
        ->where('result.details.batch_label', 'Batch 920')
        ->where('result.details.grade', $v1->grade)
        ->has('result.details', 6)
    );
    expect((string) $validRes->getContent())
        ->not->toContain('01799998888')
        ->not->toContain('hidden.scholar@example.invalid');

    $lookupByNumberRes = $this->post(route('certificates.verify.lookup'), ['code' => $v1->certificate_number]);
    $lookupByNumberRes->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
        ->where('result.status', 'VALID')
        ->where('result.details.certificate_number', $v1->certificate_number)
    );

    // Unknown code returns uniform 200 NOT FOUND without enumeration details
    $unknownRes = $this->get(route('certificates.verify.code', ['code' => 'UNKNWNCODE9999']));
    $unknownRes->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
        ->where('result.status', 'NOT FOUND')
        ->where('result.integrity_valid', false)
        ->where('result.details', null)
    );

    // Reissue requires reason; non-AcademicSection roles forbidden; valid reissue marks v1 SUPERSEDED and v2 VALID
    $this->actingAs($accounts)
        ->post(route('certificates.reissue', $v1), ['reissue_reason' => 'Unauthorized try'])
        ->assertForbidden();

    $this->actingAs($academic)
        ->post(route('certificates.reissue', $v1), ['reissue_reason' => ''])
        ->assertSessionHasErrors('reissue_reason');

    $this->actingAs($academic)
        ->post(route('certificates.reissue', $v1), ['reissue_reason' => 'Updated signatory block'])
        ->assertRedirect();

    $v1Fresh = $v1->fresh();
    $v2 = Certificate::query()->where('enrollment_id', $enr1->id)->where('is_current', true)->firstOrFail();

    expect($v1Fresh?->status)->toBe(CertificateStatus::Superseded)
        ->and($v1Fresh?->is_current)->toBeFalse()
        ->and($v2->version)->toBe(2)
        ->and($v2->supersedes_certificate_id)->toBe($v1->id)
        ->and($v2->status)->toBe(CertificateStatus::Valid);

    auth()->logout();
    $this->get(route('certificates.verify.code', ['code' => $v1->verification_code]))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->where('result.status', 'SUPERSEDED')->where('result.integrity_valid', true));

    $this->get(route('certificates.verify.code', ['code' => $v2->verification_code]))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->where('result.status', 'VALID')->where('result.integrity_valid', true));

    // Revoke requires reason; marks v2 REVOKED
    $this->actingAs($academic)
        ->post(route('certificates.revoke', $v2), ['revocation_reason' => ''])
        ->assertSessionHasErrors('revocation_reason');

    $this->actingAs($academic)
        ->post(route('certificates.revoke', $v2), ['revocation_reason' => 'Issued in administrative error'])
        ->assertRedirect();

    expect($v2->fresh()?->status)->toBe(CertificateStatus::Revoked);

    auth()->logout();
    $this->get(route('certificates.verify.code', ['code' => $v2->verification_code]))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->where('result.status', 'REVOKED')->where('result.integrity_valid', true));

    // Tampered DB row fails HMAC verification and is reported as TAMPERED on public endpoint
    DB::table('certificates')
        ->where('id', $tamperTarget->id)
        ->update(['grade' => 'Z-', 'student_name' => 'Tampered Identity']);

    $tamperedModel = $tamperTarget->fresh();
    expect(app(CertificateHmacSigner::class)->verify($tamperedModel))->toBeFalse();

    $this->get(route('certificates.verify.code', ['code' => $tamperTarget->verification_code]))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('result.status', 'TAMPERED')
            ->where('result.integrity_valid', false)
            ->where('result.details', null)
        );

    expect(CertificateVerificationLog::query()->where('outcome', 'valid')->count())->toBe(3)
        ->and(CertificateVerificationLog::query()->where('outcome', 'not_found')->exists())->toBeTrue()
        ->and(CertificateVerificationLog::query()->where('outcome', 'superseded')->exists())->toBeTrue()
        ->and(CertificateVerificationLog::query()->where('outcome', 'revoked')->exists())->toBeTrue()
        ->and(CertificateVerificationLog::query()->where('outcome', 'tampered')->where('integrity_valid', false)->exists())->toBeTrue();

    // Rate limiting on /verify and /verify/{code}
    config()->set('academic.certificates.verify_rate_limit_per_minute', 3);
    $ipServer = ['REMOTE_ADDR' => '203.0.113.77'];

    $this->withServerVariables($ipServer)->get(route('certificates.verify.code', ['code' => $v2->verification_code]))->assertOk();
    $this->withServerVariables($ipServer)->post(route('certificates.verify.lookup'), ['code' => 'MISSING1'])->assertOk();
    $this->withServerVariables($ipServer)->get(route('certificates.verify.code', ['code' => $v1->verification_code]))->assertOk();
    $this->withServerVariables($ipServer)->get(route('certificates.verify.code', ['code' => $v2->verification_code]))->assertTooManyRequests();
});

test('bulk certificate export queues job, issues eligible graduates only, skips ineligible, and produces valid ZIP download', function () {
    $academic = User::factory()->withRole(UserRole::AcademicSection)->create();
    $program = Program::factory()->create([
        'code' => 'CERTX',
        'name' => 'Certificate in Applied Testing',
        'credential_type' => ProgramCredentialType::Certificate,
    ]);
    $batch = Batch::factory()->create(['batch_number' => 930, 'label' => 'Batch 930']);
    $semester = Semester::factory()->create(['code' => 'SEM-1', 'name' => 'Semester 1', 'sequence_order' => 1]);
    $subject = Subject::factory()->create(['code' => 'QA101', 'name' => 'Quality Engineering']);

    $eligible1 = Enrollment::factory()->create([
        'batch_id' => $batch->id,
        'program_id' => $program->id,
        'status' => EnrollmentStatus::Completed,
        'accounts_status' => AccountsStatus::Clear,
    ]);
    $eligible2 = Enrollment::factory()->create([
        'batch_id' => $batch->id,
        'program_id' => $program->id,
        'status' => EnrollmentStatus::Completed,
        'accounts_status' => AccountsStatus::Clear,
    ]);
    $ineligibleHold = Enrollment::factory()->create([
        'batch_id' => $batch->id,
        'program_id' => $program->id,
        'status' => EnrollmentStatus::Completed,
        'accounts_status' => AccountsStatus::PaymentHold,
    ]);

    $snapshot = publishFinalSnapshotForTest($academic, $program, $batch, $semester, $subject, [
        ['enrollment' => $eligible1, 'passed' => true],
        ['enrollment' => $eligible2, 'passed' => true],
        ['enrollment' => $ineligibleHold, 'passed' => true],
    ]);

    $this->actingAs($academic)
        ->post(route('certificates.bulk-export'), [
            'published_result_snapshot_id' => $snapshot->id,
        ])
        ->assertRedirect();

    $bulk = BulkCertificateExport::query()->latest('id')->firstOrFail();
    expect($bulk->status)->toBe(ResultRunStatus::Completed)
        ->and($bulk->certificate_count)->toBe(2)
        ->and($bulk->zip_path)->not->toBeNull();

    expect(Certificate::query()->count())->toBe(2)
        ->and(Certificate::query()->where('enrollment_id', $ineligibleHold->id)->exists())->toBeFalse();

    $zipBytes = (string) Storage::disk('local')->get((string) $bulk->zip_path);
    $tmpZip = tempnam(sys_get_temp_dir(), 'cert_zip_verify_');
    expect($tmpZip)->not->toBeFalse();
    file_put_contents((string) $tmpZip, $zipBytes);

    $zip = new ZipArchive;
    expect($zip->open((string) $tmpZip))->toBeTrue()
        ->and($zip->numFiles)->toBe(2);
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $entryBytes = $zip->getFromIndex($i);
        expect($entryBytes)->toStartWith('%PDF-1.');
    }
    $zip->close();
    @unlink((string) $tmpZip);

    $this->get(route('certificates.bulk-download', $bulk))
        ->assertOk()
        ->assertHeader('content-type', 'application/zip');
});
