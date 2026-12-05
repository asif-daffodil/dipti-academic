<?php

namespace App\Domain\Certificates;

use App\Models\Certificate;
use Carbon\CarbonInterface;

final class CertificateHmacSigner
{
    /**
     * Sign immutable award attributes and canonicalized payload with HMAC-SHA256.
     *
     * @param  array{
     *     certificate_number: string,
     *     verification_code: string,
     *     student_id: int,
     *     enrollment_id: int,
     *     program_id: int,
     *     published_result_snapshot_id: int,
     *     template_type: string,
     *     version: int,
     *     student_code: string,
     *     student_name: string,
     *     program_code: string,
     *     program_name: string,
     *     batch_label: string,
     *     grade: string,
     *     issued_at: CarbonInterface|string,
     *     payload: array<string, mixed>
     * }  $attributes
     */
    public function signAttributes(array $attributes): string
    {
        $issuedAtIso = $attributes['issued_at'] instanceof CarbonInterface
            ? $attributes['issued_at']->copy()->utc()->format('Y-m-d\TH:i:s\Z')
            : date('Y-m-d\TH:i:s\Z', (int) strtotime((string) $attributes['issued_at']));

        $canonical = [
            'batch_label' => (string) $attributes['batch_label'],
            'certificate_number' => (string) $attributes['certificate_number'],
            'enrollment_id' => (int) $attributes['enrollment_id'],
            'grade' => (string) $attributes['grade'],
            'issued_at' => $issuedAtIso,
            'payload' => $this->normalizeRecursive($attributes['payload']),
            'program_code' => (string) $attributes['program_code'],
            'program_id' => (int) $attributes['program_id'],
            'program_name' => (string) $attributes['program_name'],
            'published_result_snapshot_id' => (int) $attributes['published_result_snapshot_id'],
            'student_code' => (string) $attributes['student_code'],
            'student_id' => (int) $attributes['student_id'],
            'student_name' => (string) $attributes['student_name'],
            'template_type' => (string) $attributes['template_type'],
            'verification_code' => (string) $attributes['verification_code'],
            'version' => (int) $attributes['version'],
        ];

        $encoded = json_encode(
            $canonical,
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE,
        );

        return hash_hmac('sha256', $encoded, $this->resolveSecret());
    }

    public function verify(Certificate $certificate): bool
    {
        $expected = $this->signAttributes([
            'certificate_number' => $certificate->certificate_number,
            'verification_code' => $certificate->verification_code,
            'student_id' => $certificate->student_id,
            'enrollment_id' => $certificate->enrollment_id,
            'program_id' => $certificate->program_id,
            'published_result_snapshot_id' => $certificate->published_result_snapshot_id,
            'template_type' => $certificate->template_type->value,
            'version' => $certificate->version,
            'student_code' => $certificate->student_code,
            'student_name' => $certificate->student_name,
            'program_code' => $certificate->program_code,
            'program_name' => $certificate->program_name,
            'batch_label' => $certificate->batch_label,
            'grade' => $certificate->grade,
            'issued_at' => $certificate->issued_at,
            'payload' => $certificate->payload,
        ]);

        return hash_equals($expected, $certificate->hmac_sha256);
    }

    /**
     * @param  array<int|string, mixed>  $data
     * @return array<int|string, mixed>
     */
    private function normalizeRecursive(array $data): array
    {
        if (! array_is_list($data)) {
            ksort($data);
        }

        foreach ($data as $key => $value) {
            if (is_array($value)) {
                $data[$key] = $this->normalizeRecursive($value);
            }
        }

        return $data;
    }

    private function resolveSecret(): string
    {
        $raw = (string) (config('academic.certificates.hmac_secret') ?: config('app.key', 'dipti-fallback-hmac-key'));
        if (str_starts_with($raw, 'base64:')) {
            $decoded = base64_decode(substr($raw, 7), true);
            if (is_string($decoded) && $decoded !== '') {
                return $decoded;
            }
        }

        return $raw;
    }
}
