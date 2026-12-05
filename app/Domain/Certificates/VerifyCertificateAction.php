<?php

namespace App\Domain\Certificates;

use App\Enums\CertificateStatus;
use App\Models\Certificate;
use App\Models\CertificateVerificationLog;
use App\Models\InstituteSetting;
use Illuminate\Http\Request;

final class VerifyCertificateAction
{
    public function __construct(
        private readonly CertificateHmacSigner $hmacSigner,
    ) {}

    /**
     * Publicly verify a certificate by verification_code or certificate_number without enumeration or PII.
     *
     * @return array{
     *     status: 'VALID'|'REVOKED'|'SUPERSEDED'|'NOT FOUND'|'TAMPERED',
     *     integrity_valid: bool,
     *     institute_name: string,
     *     details: ?array{
     *         certificate_number: string,
     *         student_name: string,
     *         program_name: string,
     *         batch_label: string,
     *         grade: string,
     *         issued_at: string
     *     }
     * }
     */
    public function execute(string $identifier, Request $request): array
    {
        $normalized = strtoupper(trim($identifier));
        $settings = InstituteSetting::current();

        if ($normalized === '' || strlen($normalized) < 4) {
            $this->logAttempt(null, $normalized, 'not_found', false, $request);

            return [
                'status' => 'NOT FOUND',
                'integrity_valid' => false,
                'institute_name' => $settings->institute_name,
                'details' => null,
            ];
        }

        $certificate = Certificate::query()
            ->where('verification_code', $normalized)
            ->orWhere('certificate_number', $normalized)
            ->first();

        if (! $certificate instanceof Certificate) {
            $this->logAttempt(null, $normalized, 'not_found', false, $request);

            return [
                'status' => 'NOT FOUND',
                'integrity_valid' => false,
                'institute_name' => $settings->institute_name,
                'details' => null,
            ];
        }

        $integrityValid = $this->hmacSigner->verify($certificate);
        if (! $integrityValid) {
            $this->logAttempt($certificate->id, $normalized, 'tampered', false, $request);

            return [
                'status' => 'TAMPERED',
                'integrity_valid' => false,
                'institute_name' => $settings->institute_name,
                'details' => null,
            ];
        }

        $statusLabel = match ($certificate->status) {
            CertificateStatus::Valid => 'VALID',
            CertificateStatus::Revoked => 'REVOKED',
            CertificateStatus::Superseded => 'SUPERSEDED',
        };

        $this->logAttempt($certificate->id, $normalized, $certificate->status->value, true, $request);

        return [
            'status' => $statusLabel,
            'integrity_valid' => true,
            'institute_name' => $settings->institute_name,
            'details' => [
                'certificate_number' => $certificate->certificate_number,
                'student_name' => $certificate->student_name,
                'program_name' => $certificate->program_name,
                'batch_label' => $certificate->batch_label,
                'grade' => $certificate->grade,
                'issued_at' => $certificate->issued_at->format('d F Y'),
            ],
        ];
    }

    private function logAttempt(
        ?int $certificateId,
        string $queriedIdentifier,
        string $outcome,
        bool $integrityValid,
        Request $request,
    ): void {
        CertificateVerificationLog::query()->create([
            'certificate_id' => $certificateId,
            'queried_identifier' => mb_substr($queriedIdentifier !== '' ? $queriedIdentifier : '(empty)', 0, 100),
            'outcome' => $outcome,
            'integrity_valid' => $integrityValid,
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent() !== null ? mb_substr((string) $request->userAgent(), 0, 500) : null,
            'verified_at' => now(),
        ]);
    }
}
