<?php

namespace App\Domain\Certificates;

use App\Enums\CertificateStatus;
use App\Models\Certificate;
use App\Models\User;
use App\Support\AuditContext;
use Illuminate\Validation\ValidationException;

final class RevokeCertificateAction
{
    /**
     * Revoke an issued certificate with an explicit audit-logged reason.
     */
    public function execute(Certificate $certificate, User $actor, string $reason): Certificate
    {
        $trimmedReason = trim($reason);
        if ($trimmedReason === '') {
            throw ValidationException::withMessages([
                'revocation_reason' => 'A revocation reason is required.',
            ]);
        }

        if ($certificate->status === CertificateStatus::Revoked) {
            throw ValidationException::withMessages([
                'status' => 'Certificate is already revoked.',
            ]);
        }

        if ($certificate->status === CertificateStatus::Superseded) {
            throw ValidationException::withMessages([
                'status' => 'Superseded certificates cannot be revoked independently.',
            ]);
        }

        AuditContext::run("Revoked certificate: {$trimmedReason}", function () use ($certificate, $actor, $trimmedReason): void {
            $certificate->update([
                'status' => CertificateStatus::Revoked,
                'revoked_by' => $actor->id,
                'revoked_at' => now()->startOfSecond()->utc(),
                'revocation_reason' => $trimmedReason,
            ]);
        });

        return $certificate->fresh() ?? $certificate;
    }
}
