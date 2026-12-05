<?php

namespace App\Jobs;

use App\Domain\Certificates\CertificateEligibilityChecker;
use App\Domain\Certificates\IssueCertificateAction;
use App\Enums\ResultRunStatus;
use App\Models\BulkCertificateExport;
use App\Models\Certificate;
use App\Models\Enrollment;
use App\Models\User;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;
use ZipArchive;

class GenerateBulkCertificatesJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    public function __construct(
        public readonly int $bulkExportId,
    ) {}

    public function handle(
        IssueCertificateAction $issueAction,
        CertificateEligibilityChecker $eligibilityChecker,
    ): void {
        $export = BulkCertificateExport::query()
            ->with(['publishedResultSnapshot', 'requestedBy'])
            ->find($this->bulkExportId);

        if (! $export instanceof BulkCertificateExport) {
            return;
        }

        $export->update(['status' => ResultRunStatus::Processing, 'error_message' => null]);

        try {
            $snapshot = $export->publishedResultSnapshot;
            $issuer = $export->requestedBy ?? User::query()->firstOrFail();
            $diskName = (string) config('academic.certificates.storage_disk', 'local');
            $disk = Storage::disk($diskName);
            $dir = trim((string) config('academic.certificates.storage_directory', 'certificates'), '/');

            $enrollmentIds = array_values(array_filter(array_map(
                static fn (array $row): int => (int) ($row['enrollment_id'] ?? 0),
                $snapshot->payload['students'] ?? [],
            )));

            $enrollments = Enrollment::query()
                ->with(['student', 'program', 'batch'])
                ->whereIn('id', $enrollmentIds)
                ->get();

            $tempZip = tempnam(sys_get_temp_dir(), 'dipti_cert_zip_');
            if ($tempZip === false) {
                throw new RuntimeException('Unable to allocate temporary ZIP file.');
            }

            $zip = new ZipArchive;
            if ($zip->open($tempZip, ZipArchive::OVERWRITE | ZipArchive::CREATE) !== true) {
                @unlink($tempZip);
                throw new RuntimeException('Unable to open certificate ZIP archive for writing.');
            }

            $count = 0;
            foreach ($enrollments as $enrollment) {
                $existingCurrent = Certificate::query()
                    ->where('enrollment_id', $enrollment->id)
                    ->where('is_current', true)
                    ->first();

                if ($existingCurrent instanceof Certificate) {
                    $cert = $existingCurrent;
                } else {
                    $eligibility = $eligibilityChecker->check($enrollment, $snapshot);
                    if (! $eligibility['eligible']) {
                        continue;
                    }
                    $cert = $issueAction->execute($enrollment, $issuer, null, $snapshot);
                }

                if ($disk->exists($cert->file_path)) {
                    $zip->addFromString("{$cert->student_code}_{$cert->certificate_number}.pdf", (string) $disk->get($cert->file_path));
                    $count++;
                }
            }

            $zip->close();
            $zipBytes = file_get_contents($tempZip);
            @unlink($tempZip);

            if ($zipBytes === false) {
                throw new RuntimeException('Failed reading generated certificate ZIP bundle.');
            }

            $zipRelPath = "{$dir}/bulk/snapshot-{$snapshot->id}-cert-export-{$export->id}.zip";
            $disk->put($zipRelPath, $zipBytes);

            $export->update([
                'status' => ResultRunStatus::Completed,
                'zip_path' => $zipRelPath,
                'certificate_count' => $count,
                'completed_at' => now(),
            ]);
        } catch (Throwable $e) {
            $export->update([
                'status' => ResultRunStatus::Failed,
                'error_message' => $e->getMessage(),
            ]);

            throw $e;
        }
    }
}
