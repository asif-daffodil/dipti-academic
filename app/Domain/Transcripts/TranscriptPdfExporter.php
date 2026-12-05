<?php

namespace App\Domain\Transcripts;

use App\Domain\Documents\Contracts\PdfRendererInterface;
use App\Domain\Documents\Data\PdfDocumentSpec;
use App\Models\InstituteSetting;
use Illuminate\Support\Facades\Storage;

final class TranscriptPdfExporter
{
    public function __construct(
        private readonly PdfRendererInterface $pdfRenderer,
    ) {}

    /**
     * Render an official academic transcript PDF binary from canonical immutable transcript payload.
     *
     * @param  array<string, mixed>  $payload
     */
    public function render(array $payload, InstituteSetting $settings): string
    {
        $disk = Storage::disk((string) config('academic.transcripts.storage_disk', 'local'));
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

        $sections = [];
        foreach (($payload['semesters'] ?? []) as $sem) {
            $rows = [];
            foreach (($sem['subjects'] ?? []) as $subj) {
                $statusNote = ($subj['status_code'] ?? null) !== null && $subj['status_code'] !== ''
                    ? (string) $subj['status_code']
                    : ($subj['passed'] ?? false ? 'PASS' : 'FAIL');

                $rows[] = [
                    ['text' => (string) ($subj['subject_code'] ?? '')],
                    ['text' => (string) ($subj['subject_name'] ?? '')],
                    ['text' => (string) ($subj['total'] ?? '')],
                    ['text' => (string) ($subj['grade'] ?? ''), 'bold' => true],
                    ['text' => $statusNote],
                ];
            }

            $rows[] = [
                ['text' => '', 'fill' => '#F1F5F9'],
                ['text' => 'Semester Summary (Average / Grand Total)', 'bold' => true, 'fill' => '#F1F5F9'],
                ['text' => ($sem['grand_total'] ?? '').' / '.($sem['max_total'] ?? '').' (Avg: '.($sem['average'] ?? '').'%)', 'bold' => true, 'fill' => '#F1F5F9'],
                ['text' => (string) ($sem['grade'] ?? ''), 'bold' => true, 'fill' => '#F1F5F9'],
                ['text' => (string) ($sem['status_code'] ?? ''), 'bold' => true, 'fill' => '#F1F5F9'],
            ];

            $sections[] = [
                'title' => (string) ($sem['semester_label'] ?? 'Academic Semester'),
                'columns' => [
                    ['label' => 'Code', 'width' => 14.0, 'align' => 'center'],
                    ['label' => 'Subject Title', 'width' => 42.0, 'align' => 'left'],
                    ['label' => 'Marks Obtained', 'width' => 20.0, 'align' => 'center'],
                    ['label' => 'Grade', 'width' => 12.0, 'align' => 'center'],
                    ['label' => 'Status', 'width' => 12.0, 'align' => 'center'],
                ],
                'rows' => $rows,
                'repeatHeader' => true,
            ];
        }

        /** @var list<array{label: string, value: string}> $legendItems */
        $legendItems = array_values(array_map(
            static fn (array $item): array => [
                'label' => (string) ($item['label'] ?? ''),
                'value' => (string) ($item['range'] ?? ''),
            ],
            $payload['grade_legend'] ?? [],
        ));

        $overall = $payload['overall'] ?? [];
        /** @var list<array{title: string, items: list<array{label: string, value: string}>}> $summaryBoxes */
        $summaryBoxes = [
            [
                'title' => 'Overall Academic Result',
                'items' => [
                    ['label' => 'Grand Total', 'value' => (string) ($overall['grand_total'] ?? '')],
                    ['label' => 'Average', 'value' => (string) ($overall['average'] ?? '').'%'],
                    ['label' => 'Overall Grade', 'value' => (string) ($overall['grade'] ?? '')],
                    ['label' => 'Final Status', 'value' => (string) ($overall['status_code'] ?? '')],
                ],
            ],
        ];
        if ($legendItems !== []) {
            $summaryBoxes[] = [
                'title' => 'Grading Scale Legend',
                'items' => $legendItems,
            ];
        }

        $student = $payload['student'] ?? [];
        $metaRows = [
            [
                ['label' => 'Student ID', 'value' => (string) ($student['student_code'] ?? '')],
                ['label' => 'Transcript No', 'value' => (string) ($payload['transcript_number'] ?? '')],
            ],
            [
                ['label' => 'Student Name', 'value' => (string) ($student['student_name'] ?? '')],
                ['label' => 'Issue Date', 'value' => (string) ($payload['issued_at_display'] ?? '')],
            ],
            [
                ['label' => 'Program', 'value' => (string) ($student['program_label'] ?? '')],
                ['label' => 'Batch', 'value' => (string) ($student['batch_label'] ?? '')],
            ],
            [
                ['label' => 'Version', 'value' => 'v'.(string) ($payload['version'] ?? 1)],
                ['label' => 'Published Result Ref', 'value' => 'Snapshot #'.(string) ($payload['snapshot_id'] ?? '')],
            ],
        ];

        $spec = new PdfDocumentSpec(
            title: 'Official Transcript - '.($payload['transcript_number'] ?? ''),
            paper: 'a4',
            orientation: 'portrait',
            securityBorder: true,
            watermark: 'OFFICIAL TRANSCRIPT',
            logoPath: $logoPath,
            headerLines: [
                ['text' => $settings->institute_name, 'size' => 13, 'bold' => true, 'align' => 'center'],
                ['text' => (string) ($settings->address ?? ''), 'size' => 9, 'bold' => false, 'align' => 'center'],
                ['text' => 'OFFICIAL ACADEMIC TRANSCRIPT', 'size' => 12, 'bold' => true, 'align' => 'center'],
            ],
            metaRows: $metaRows,
            sections: $sections,
            summaryBoxes: $summaryBoxes,
            signatures: $signatories,
            qrCode: [
                'payload' => (string) ($payload['verification_url'] ?? ''),
                'label' => 'Verify Online',
                'caption' => (string) ($payload['transcript_number'] ?? ''),
            ],
            footerText: 'Digitally Issued Transcript • Verify authenticity via QR code • '.($payload['transcript_number'] ?? ''),
        );

        return $this->pdfRenderer->render($spec);
    }
}
