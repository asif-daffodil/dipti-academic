<?php

namespace App\Domain\Certificates;

use App\Domain\Documents\Contracts\PdfRendererInterface;
use App\Domain\Documents\Data\PdfDocumentSpec;
use App\Enums\CertificateTemplateType;
use App\Models\InstituteSetting;
use Illuminate\Support\Facades\Storage;

final class CertificatePdfExporter
{
    public function __construct(
        private readonly PdfRendererInterface $pdfRenderer,
    ) {}

    /**
     * Render a Diploma or Certificate PDF containing QR code, printed verification URL, and verification code.
     *
     * @param  array<string, mixed>  $data
     */
    public function render(array $data, InstituteSetting $settings): string
    {
        $disk = Storage::disk((string) config('academic.certificates.storage_disk', 'local'));
        $logoPath = $settings->logo_path !== null && $disk->exists($settings->logo_path)
            ? $disk->path($settings->logo_path)
            : null;

        $signatories = [];
        $rawSignatories = $settings->signatories ?? [];
        usort(
            $rawSignatories,
            static fn (array $a, array $b): int => (int) ($a['order'] ?? 0) <=> (int) ($b['order'] ?? 0),
        );

        foreach ($rawSignatories as $sig) {
            $sigPath = $sig['signature_path'] ?? null;
            $resolvedSigPath = is_string($sigPath) && $sigPath !== '' && $disk->exists($sigPath)
                ? $disk->path($sigPath)
                : null;
            $signatories[] = [
                'name' => $sig['name'],
                'title' => $sig['title'],
                'image_path' => $resolvedSigPath,
            ];
        }

        $templateValue = (string) ($data['template_type'] ?? CertificateTemplateType::Certificate->value);
        $templateType = CertificateTemplateType::tryFrom($templateValue) ?? CertificateTemplateType::Certificate;
        $isDiploma = $templateType === CertificateTemplateType::Diploma;

        $studentName = (string) ($data['student_name'] ?? '');
        $studentCode = (string) ($data['student_code'] ?? '');
        $programName = (string) ($data['program_name'] ?? '');
        $programCode = (string) ($data['program_code'] ?? '');
        $batchLabel = (string) ($data['batch_label'] ?? '');
        $grade = (string) ($data['grade'] ?? '');
        $durationText = (string) ($data['duration_label'] ?? '');
        $certificateNumber = (string) ($data['certificate_number'] ?? '');
        $verificationCode = (string) ($data['verification_code'] ?? '');
        $verificationUrl = (string) ($data['verification_url'] ?? '');
        $issuedAtDisplay = (string) ($data['issued_at_display'] ?? '');

        if ($isDiploma) {
            $heading = 'DIPLOMA CERTIFICATE';
            $subHeading = 'Academic Council & Examination Board Award';
            $citation = sprintf(
                'This is to certify that %s (Student ID: %s), enrolled in %s, having satisfactorily completed all prescribed theoretical, laboratory, and project coursework%s of the %s (%s), is hereby awarded this Diploma with Overall Grade "%s".',
                $studentName,
                $studentCode,
                $batchLabel,
                $durationText !== '' ? " ({$durationText})" : '',
                $programName,
                $programCode,
                $grade,
            );
            $orientation = 'landscape';
            $borderTheme = 'navy_gold';
            $watermark = 'OFFICIAL DIPLOMA';
        } else {
            $heading = 'CERTIFICATE OF COMPLETION';
            $subHeading = 'Skill & Career Development Certification';
            $citation = sprintf(
                'This certificate is proudly conferred upon %s (Student ID: %s) of %s upon the successful completion of %s (%s) and passing all required assessments with Grade "%s".',
                $studentName,
                $studentCode,
                $batchLabel,
                $programName,
                $programCode,
                $grade,
            );
            $orientation = 'portrait';
            $borderTheme = 'teal_slate';
            $watermark = 'OFFICIAL CERTIFICATE';
        }

        $spec = new PdfDocumentSpec(
            title: "{$heading} - {$certificateNumber}",
            paper: 'a4',
            orientation: $orientation,
            securityBorder: true,
            watermark: $watermark,
            logoPath: $logoPath,
            headerLines: [
                ['text' => $settings->institute_name, 'size' => 14, 'bold' => true, 'align' => 'center'],
                ['text' => (string) ($settings->address ?? ''), 'size' => 9, 'bold' => false, 'align' => 'center'],
                ['text' => $heading, 'size' => $isDiploma ? 16 : 14, 'bold' => true, 'align' => 'center'],
                ['text' => $subHeading, 'size' => 10, 'bold' => false, 'align' => 'center'],
            ],
            metaRows: [
                [
                    ['label' => 'Certificate No', 'value' => $certificateNumber],
                    ['label' => 'Template', 'value' => $templateType->label()],
                ],
                [
                    ['label' => 'Recipient', 'value' => $studentName],
                    ['label' => 'Student ID', 'value' => $studentCode],
                ],
                [
                    ['label' => 'Program', 'value' => "{$programName} ({$programCode})"],
                    ['label' => 'Batch', 'value' => $batchLabel],
                ],
                [
                    ['label' => 'Grade Awarded', 'value' => $grade],
                    ['label' => 'Issue Date', 'value' => $issuedAtDisplay],
                ],
            ],
            summaryBoxes: [
                [
                    'title' => 'Credential Verification',
                    'items' => [
                        ['label' => 'Verification Code', 'value' => $verificationCode],
                        ['label' => 'Verification URL', 'value' => $verificationUrl],
                    ],
                ],
            ],
            signatures: $signatories,
            qrCode: [
                'payload' => $verificationUrl,
                'label' => 'Verify: '.$verificationCode,
                'caption' => $certificateNumber,
            ],
            footerText: "Verify online at {$verificationUrl} | Code: {$verificationCode} | {$certificateNumber}",
            paragraphs: [
                ['text' => $citation, 'size' => 10, 'bold' => false, 'align' => 'center'],
            ],
            borderTheme: $borderTheme,
        );

        return $this->pdfRenderer->render($spec);
    }
}
