<?php

namespace App\Jobs;

use App\Domain\Transcripts\IssueTranscriptAction;
use App\Enums\ResultRunStatus;
use App\Models\BulkTranscriptExport;
use App\Models\Student;
use App\Models\Transcript;
use App\Models\User;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;
use ZipArchive;

class GenerateBulkTranscriptsJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    public function __construct(
        public readonly int $bulkExportId,
    ) {}

    public function handle(IssueTranscriptAction $issueAction): void
    {
        $export = BulkTranscriptExport::query()
            ->with(['publishedResultSnapshot', 'requestedBy'])
            ->find($this->bulkExportId);

        if (! $export instanceof BulkTranscriptExport || $export->publishedResultSnapshot === null) {
            return;
        }

        $export->update(['status' => ResultRunStatus::Processing, 'error_message' => null]);

        try {
            $snapshot = $export->publishedResultSnapshot;
            $issuer = $export->requestedBy ?? User::query()->firstOrFail();
            $diskName = (string) config('academic.transcripts.storage_disk', 'local');
            $disk = Storage::disk($diskName);
            $dir = trim((string) config('academic.transcripts.storage_directory', 'transcripts'), '/');

            $studentEntries = $snapshot->payload['students'] ?? [];
            $studentIds = array_values(array_filter(array_map(
                static fn (array $row): int => (int) ($row['student_id'] ?? 0),
                $studentEntries,
            )));

            $students = Student::query()->whereIn('id', $studentIds)->get()->keyBy('id');

            $tempZip = tempnam(sys_get_temp_dir(), 'dipti_tr_zip_');
            if ($tempZip === false) {
                throw new RuntimeException('Unable to allocate temporary ZIP file.');
            }

            $zip = new ZipArchive;
            if ($zip->open($tempZip, ZipArchive::OVERWRITE | ZipArchive::CREATE) !== true) {
                @unlink($tempZip);
                throw new RuntimeException('Unable to open ZIP archive for bulk transcript export.');
            }

            $count = 0;
            foreach ($studentIds as $studentId) {
                $student = $students->get($studentId);
                if (! $student instanceof Student) {
                    continue;
                }

                $transcript = Transcript::query()
                    ->where('student_id', $student->id)
                    ->where('published_result_snapshot_id', $snapshot->id)
                    ->where('is_current', true)
                    ->first();

                if (! $transcript instanceof Transcript) {
                    $transcript = $issueAction->execute($student, $snapshot, $issuer);
                }

                if ($disk->exists($transcript->file_path)) {
                    $entryName = "{$student->student_code}_{$transcript->transcript_number}.pdf";
                    $zip->addFromString($entryName, (string) $disk->get($transcript->file_path));
                    $count++;
                }
            }

            $zip->close();
            $zipBytes = file_get_contents($tempZip);
            @unlink($tempZip);

            if ($zipBytes === false) {
                throw new RuntimeException('Failed reading generated transcript ZIP bundle.');
            }

            $zipRelPath = "{$dir}/bulk/snapshot-{$snapshot->id}-export-{$export->id}.zip";
            $disk->put($zipRelPath, $zipBytes);

            $export->update([
                'status' => ResultRunStatus::Completed,
                'zip_path' => $zipRelPath,
                'transcript_count' => $count,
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
