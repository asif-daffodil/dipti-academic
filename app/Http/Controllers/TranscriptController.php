<?php

namespace App\Http\Controllers;

use App\Domain\Transcripts\IssueTranscriptAction;
use App\Enums\ResultRunStatus;
use App\Http\Requests\BulkTranscriptExportRequest;
use App\Http\Requests\IssueTranscriptRequest;
use App\Jobs\GenerateBulkTranscriptsJob;
use App\Models\BulkTranscriptExport;
use App\Models\PublishedResultSnapshot;
use App\Models\Student;
use App\Models\Transcript;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class TranscriptController extends Controller
{
    public function index(): Response
    {
        Gate::authorize('viewAny', Transcript::class);

        $snapshots = PublishedResultSnapshot::query()
            ->with(['batch', 'semester', 'program'])
            ->where('is_current', true)
            ->latest('id')
            ->get()
            ->map(static fn (PublishedResultSnapshot $s): array => [
                'id' => $s->id,
                'version' => $s->version,
                'batch_label' => $s->batch->label,
                'semester_name' => $s->semester->name,
                'program_code' => $s->program_id !== null ? $s->program->code : 'ALL',
                'assessment_type_label' => $s->assessment_type->label(),
                'published_at' => $s->published_at->toDateTimeString(),
                'students' => array_map(static fn (array $stu): array => [
                    'student_id' => (int) ($stu['student_id'] ?? 0),
                    'student_code' => (string) ($stu['student_code'] ?? ''),
                    'student_name' => (string) ($stu['student_name'] ?? ''),
                    'grade' => (string) ($stu['grade'] ?? ''),
                    'status_code' => (string) ($stu['status_code'] ?? ''),
                ], $s->payload['students'] ?? []),
            ])->all();

        $transcripts = Transcript::query()
            ->with(['student:id,student_code,name', 'issuedBy:id,name', 'publishedResultSnapshot.semester', 'publishedResultSnapshot.batch'])
            ->latest('id')
            ->paginate(25)
            ->withQueryString();

        $bulkExports = BulkTranscriptExport::query()
            ->with(['publishedResultSnapshot.batch', 'publishedResultSnapshot.semester', 'requestedBy:id,name'])
            ->latest('id')
            ->limit(15)
            ->get();

        return Inertia::render('transcripts/index', [
            'snapshots' => $snapshots,
            'transcripts' => $transcripts,
            'bulkExports' => $bulkExports,
        ]);
    }

    public function issue(IssueTranscriptRequest $request, IssueTranscriptAction $action): RedirectResponse
    {
        /** @var User $issuer */
        $issuer = $request->user();
        $data = $request->validated();

        $student = Student::query()->findOrFail((int) $data['student_id']);
        $snapshot = PublishedResultSnapshot::query()->findOrFail((int) $data['published_result_snapshot_id']);

        $transcript = $action->execute(
            $student,
            $snapshot,
            $issuer,
            $data['reissue_reason'] ?? null,
        );

        return back()->with('success', "Issued official transcript {$transcript->transcript_number} (v{$transcript->version}).");
    }

    public function downloadPdf(Transcript $transcript): StreamedResponse|BinaryFileResponse
    {
        Gate::authorize('view', $transcript);

        $diskName = (string) config('academic.transcripts.storage_disk', 'local');
        $disk = Storage::disk($diskName);
        abort_unless($disk->exists($transcript->file_path), 404, 'Transcript PDF file not found.');

        return $disk->download($transcript->file_path, "{$transcript->transcript_number}.pdf", [
            'Content-Type' => 'application/pdf',
        ]);
    }

    public function bulkExport(BulkTranscriptExportRequest $request): RedirectResponse
    {
        $snapshotId = (int) $request->validated('published_result_snapshot_id');

        $export = BulkTranscriptExport::query()->create([
            'published_result_snapshot_id' => $snapshotId,
            'status' => ResultRunStatus::Pending,
            'requested_by' => $request->user()?->id,
        ]);

        GenerateBulkTranscriptsJob::dispatch($export->id);

        return back()->with('success', 'Bulk transcript ZIP generation queued.');
    }

    public function downloadBulkZip(BulkTranscriptExport $bulkExport): StreamedResponse
    {
        Gate::authorize('viewAny', Transcript::class);

        $diskName = (string) config('academic.transcripts.storage_disk', 'local');
        $disk = Storage::disk($diskName);
        abort_unless(
            $bulkExport->zip_path !== null && $disk->exists($bulkExport->zip_path),
            404,
            'Bulk transcript ZIP archive is not ready or missing.',
        );

        return $disk->download(
            $bulkExport->zip_path,
            "transcripts-snapshot-{$bulkExport->published_result_snapshot_id}.zip",
            ['Content-Type' => 'application/zip'],
        );
    }
}
