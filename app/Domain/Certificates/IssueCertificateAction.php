<?php

namespace App\Domain\Certificates;

use App\Enums\CertificateStatus;
use App\Enums\CertificateTemplateType;
use App\Models\Certificate;
use App\Models\Enrollment;
use App\Models\InstituteSetting;
use App\Models\PublishedResultSnapshot;
use App\Models\User;
use App\Support\AuditContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

final class IssueCertificateAction
{
    private const VERIFICATION_ALPHABET = '23456789ABCDEFGHJKLMNPQRSTUVWXYZ';

    public function __construct(
        private readonly CertificateEligibilityChecker $eligibilityChecker,
        private readonly CertificateHmacSigner $hmacSigner,
        private readonly CertificatePdfExporter $pdfExporter,
    ) {}

    /**
     * Issue an official Diploma or Certificate strictly for an eligible student enrollment.
     */
    public function execute(
        Enrollment $enrollment,
        User $issuer,
        ?string $reissueReason = null,
        ?PublishedResultSnapshot $snapshotOverride = null,
    ): Certificate {
        $eligibility = $this->eligibilityChecker->check($enrollment, $snapshotOverride);
        if (! $eligibility['eligible'] || ! $eligibility['snapshot'] instanceof PublishedResultSnapshot) {
            throw ValidationException::withMessages([
                'eligibility' => implode(' ', $eligibility['reasons']) ?: 'Student is not eligible for a certificate.',
            ]);
        }

        $snapshot = $eligibility['snapshot'];
        $studentEntry = $eligibility['student_entry'] ?? [];

        $existingCurrent = Certificate::query()
            ->where('enrollment_id', $enrollment->id)
            ->where('is_current', true)
            ->first();

        $trimmedReason = $reissueReason !== null ? trim($reissueReason) : null;
        if ($existingCurrent instanceof Certificate && ($trimmedReason === null || $trimmedReason === '')) {
            throw ValidationException::withMessages([
                'reissue_reason' => 'A reissue reason is required when superseding an existing certificate.',
            ]);
        }

        $enrollment->loadMissing(['student', 'program', 'batch']);
        $student = $enrollment->student;
        $program = $enrollment->program;
        $batch = $enrollment->batch;
        $settings = InstituteSetting::current();

        $templateType = CertificateTemplateType::fromCredentialType($program->credential_type);
        $issuedAt = now()->startOfSecond()->utc();
        $year = (int) $issuedAt->format('Y');
        $prefix = (string) config('academic.certificates.prefix', 'CERT');
        $programCode = preg_replace('/[^A-Z0-9]/', '', strtoupper($program->code)) ?: 'PRG';
        $grade = (string) ($studentEntry['grade'] ?? 'PASS');
        $durationLabel = $program->duration_months !== null ? "{$program->duration_months} Months" : '';

        $auditReason = $existingCurrent instanceof Certificate
            ? "Reissued certificate: {$trimmedReason}"
            : 'Issued official certificate';

        return AuditContext::run($auditReason, function () use (
            $enrollment,
            $student,
            $program,
            $batch,
            $snapshot,
            $issuer,
            $existingCurrent,
            $trimmedReason,
            $settings,
            $templateType,
            $issuedAt,
            $year,
            $prefix,
            $programCode,
            $grade,
            $durationLabel,
            $studentEntry,
        ): Certificate {
            return DB::transaction(function () use (
                $enrollment,
                $student,
                $program,
                $batch,
                $snapshot,
                $issuer,
                $existingCurrent,
                $trimmedReason,
                $settings,
                $templateType,
                $issuedAt,
                $year,
                $prefix,
                $programCode,
                $grade,
                $durationLabel,
                $studentEntry,
            ): Certificate {
                $nextVersion = 1;
                $supersedesId = null;

                if ($existingCurrent instanceof Certificate) {
                    $maxVersion = (int) Certificate::query()
                        ->where('enrollment_id', $enrollment->id)
                        ->max('version');
                    $nextVersion = $maxVersion + 1;
                    $supersedesId = $existingCurrent->id;

                    $existingCurrent->update([
                        'status' => CertificateStatus::Superseded,
                        'is_current' => false,
                    ]);
                }

                $certificateNumber = $this->nextCertificateNumber($prefix, $programCode, $year);
                $verificationCode = $this->generateUniqueVerificationCode();
                $verificationUrl = route('certificates.verify.code', ['code' => $verificationCode]);

                $payload = [
                    'certificate_number' => $certificateNumber,
                    'verification_code' => $verificationCode,
                    'verification_url' => $verificationUrl,
                    'version' => $nextVersion,
                    'template_type' => $templateType->value,
                    'snapshot_id' => $snapshot->id,
                    'issued_at' => $issuedAt->format('Y-m-d\TH:i:s\Z'),
                    'issued_at_display' => $issuedAt->format('d F Y'),
                    'student_code' => $student->student_code,
                    'student_name' => $student->name,
                    'program_code' => $program->code,
                    'program_name' => $program->name,
                    'duration_label' => $durationLabel,
                    'batch_label' => $batch->label,
                    'grade' => $grade,
                    'average' => $studentEntry['average'] ?? null,
                    'grand_total' => $studentEntry['grand_total'] ?? null,
                ];

                $hmac = $this->hmacSigner->signAttributes([
                    'certificate_number' => $certificateNumber,
                    'verification_code' => $verificationCode,
                    'student_id' => $student->id,
                    'enrollment_id' => $enrollment->id,
                    'program_id' => $program->id,
                    'published_result_snapshot_id' => $snapshot->id,
                    'template_type' => $templateType->value,
                    'version' => $nextVersion,
                    'student_code' => $student->student_code,
                    'student_name' => $student->name,
                    'program_code' => $program->code,
                    'program_name' => $program->name,
                    'batch_label' => $batch->label,
                    'grade' => $grade,
                    'issued_at' => $issuedAt,
                    'payload' => $payload,
                ]);

                $pdfBytes = $this->pdfExporter->render($payload, $settings);
                $pdfSha256 = hash('sha256', $pdfBytes);

                $disk = (string) config('academic.certificates.storage_disk', 'local');
                $dir = trim((string) config('academic.certificates.storage_directory', 'certificates'), '/');
                $filePath = "{$dir}/{$year}/{$certificateNumber}.pdf";
                Storage::disk($disk)->put($filePath, $pdfBytes);

                return Certificate::query()->create([
                    'certificate_number' => $certificateNumber,
                    'verification_code' => $verificationCode,
                    'student_id' => $student->id,
                    'enrollment_id' => $enrollment->id,
                    'program_id' => $program->id,
                    'batch_id' => $batch->id,
                    'published_result_snapshot_id' => $snapshot->id,
                    'template_type' => $templateType,
                    'status' => CertificateStatus::Valid,
                    'version' => $nextVersion,
                    'is_current' => true,
                    'student_code' => $student->student_code,
                    'student_name' => $student->name,
                    'program_code' => $program->code,
                    'program_name' => $program->name,
                    'batch_label' => $batch->label,
                    'grade' => $grade,
                    'hmac_sha256' => $hmac,
                    'pdf_sha256' => $pdfSha256,
                    'file_path' => $filePath,
                    'payload' => $payload,
                    'issued_by' => $issuer->id,
                    'issued_at' => $issuedAt,
                    'supersedes_certificate_id' => $supersedesId,
                    'reissue_reason' => $trimmedReason !== '' ? $trimmedReason : null,
                ]);
            });
        });
    }

    private function nextCertificateNumber(string $prefix, string $programCode, int $year): string
    {
        $seriesPrefix = "{$prefix}-{$programCode}-{$year}-";
        $latest = Certificate::query()
            ->where('certificate_number', 'like', "{$seriesPrefix}%")
            ->orderByDesc('certificate_number')
            ->value('certificate_number');

        $nextSeq = 1;
        if (is_string($latest) && preg_match('/-(\d+)$/', $latest, $matches) === 1) {
            $nextSeq = ((int) $matches[1]) + 1;
        }

        return sprintf('%s%06d', $seriesPrefix, $nextSeq);
    }

    private function generateUniqueVerificationCode(): string
    {
        $length = max(12, (int) config('academic.certificates.code_length', 16));
        $alphabetLen = strlen(self::VERIFICATION_ALPHABET);

        do {
            $code = '';
            $bytes = random_bytes($length);
            for ($i = 0; $i < $length; $i++) {
                $code .= self::VERIFICATION_ALPHABET[ord($bytes[$i]) % $alphabetLen];
            }
        } while (Certificate::query()->where('verification_code', $code)->exists());

        return $code;
    }
}
