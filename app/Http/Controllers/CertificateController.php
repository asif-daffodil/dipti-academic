<?php

namespace App\Http\Controllers;

use App\Domain\Certificates\CertificateEligibilityChecker;
use App\Domain\Certificates\IssueCertificateAction;
use App\Domain\Certificates\RevokeCertificateAction;
use App\Enums\OfferingAssessmentType;
use App\Enums\ResultRunStatus;
use App\Http\Requests\BulkCertificateExportRequest;
use App\Http\Requests\IssueCertificateRequest;
use App\Http\Requests\ReissueCertificateRequest;
use App\Http\Requests\RevokeCertificateRequest;
use App\Jobs\GenerateBulkCertificatesJob;
use App\Models\BulkCertificateExport;
use App\Models\Certificate;
use App\Models\CertificateVerificationLog;
use App\Models\Enrollment;
use App\Models\PublishedResultSnapshot;
use App\Models\User;
use App\Support\AuditContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CertificateController extends Controller
{
    public function index(
        Request $request,
        CertificateEligibilityChecker $eligibilityChecker,
    ): Response {
        Gate::authorize('viewAny', Certificate::class);

        $search = trim((string) $request->string('search'));
        $status = trim((string) $request->string('status'));

        $snapshots = PublishedResultSnapshot::query()
            ->with(['batch', 'semester', 'program'])
            ->where('is_current', true)
            ->where('assessment_type', OfferingAssessmentType::Final->value)
            ->latest('id')
            ->get();

        $enrollmentIds = [];
        foreach ($snapshots as $snapshot) {
            foreach (($snapshot->payload['students'] ?? []) as $stu) {
                $eId = (int) ($stu['enrollment_id'] ?? 0);
                if ($eId > 0) {
                    $enrollmentIds[] = $eId;
                }
            }
        }
        $enrollmentIds = array_values(array_unique($enrollmentIds));

        $enrollmentsById = $enrollmentIds !== []
            ? Enrollment::query()->with(['student', 'program', 'batch'])->whereIn('id', $enrollmentIds)->get()->keyBy('id')
            : collect();

        $snapshotOptions = $snapshots->map(function (PublishedResultSnapshot $snapshot) use ($enrollmentsById, $eligibilityChecker): array {
            $candidates = [];
            foreach (($snapshot->payload['students'] ?? []) as $stu) {
                $enrollmentId = (int) ($stu['enrollment_id'] ?? 0);
                $enrollment = $enrollmentsById->get($enrollmentId);
                if (! $enrollment instanceof Enrollment) {
                    continue;
                }
                $check = $eligibilityChecker->check($enrollment, $snapshot);
                $candidates[] = [
                    'enrollment_id' => $enrollment->id,
                    'student_code' => $enrollment->student->student_code,
                    'student_name' => $enrollment->student->name,
                    'program_code' => $enrollment->program->code,
                    'grade' => (string) ($stu['grade'] ?? ''),
                    'eligible' => $check['eligible'],
                    'reasons' => $check['reasons'],
                ];
            }

            return [
                'id' => $snapshot->id,
                'batch_label' => $snapshot->batch->label,
                'semester_name' => $snapshot->semester->name,
                'program_code' => $snapshot->program_id !== null ? $snapshot->program->code : 'ALL',
                'version' => $snapshot->version,
                'candidates' => $candidates,
            ];
        })->all();

        $certificates = Certificate::query()
            ->with(['issuedBy:id,name', 'revokedBy:id,name'])
            ->when($search !== '', function ($q) use ($search): void {
                $q->where(fn ($sub) => $sub
                    ->where('certificate_number', 'like', "%{$search}%")
                    ->orWhere('verification_code', 'like', "%{$search}%")
                    ->orWhere('student_code', 'like', "%{$search}%")
                    ->orWhere('student_name', 'like', "%{$search}%"));
            })
            ->when($status !== '', fn ($q) => $q->where('status', $status))
            ->latest('id')
            ->paginate(20)
            ->withQueryString();

        $verificationLogs = CertificateVerificationLog::query()
            ->with('certificate:id,certificate_number')
            ->latest('id')
            ->limit(50)
            ->get();

        $bulkExports = BulkCertificateExport::query()
            ->with(['publishedResultSnapshot.batch', 'publishedResultSnapshot.semester', 'requestedBy:id,name'])
            ->latest('id')
            ->limit(15)
            ->get();

        return Inertia::render('certificates/index', [
            'filters' => [
                'search' => $search,
                'status' => $status,
            ],
            'snapshots' => $snapshotOptions,
            'certificates' => $certificates,
            'verificationLogs' => $verificationLogs,
            'bulkExports' => $bulkExports,
        ]);
    }

    public function issue(IssueCertificateRequest $request, IssueCertificateAction $action): RedirectResponse
    {
        /** @var User $issuer */
        $issuer = $request->user();
        $data = $request->validated();

        $enrollment = Enrollment::query()->findOrFail((int) $data['enrollment_id']);
        $snapshot = isset($data['published_result_snapshot_id'])
            ? PublishedResultSnapshot::query()->findOrFail((int) $data['published_result_snapshot_id'])
            : null;

        $cert = $action->execute(
            $enrollment,
            $issuer,
            $data['reissue_reason'] ?? null,
            $snapshot,
        );

        return back()->with('success', "Issued certificate {$cert->certificate_number} (Code: {$cert->verification_code}).");
    }

    public function reissue(
        ReissueCertificateRequest $request,
        Certificate $certificate,
        IssueCertificateAction $action,
    ): RedirectResponse {
        /** @var User $issuer */
        $issuer = $request->user();
        $reason = (string) $request->validated('reissue_reason');

        $enrollment = $certificate->enrollment;
        $snapshot = $certificate->publishedResultSnapshot;

        $newCert = $action->execute($enrollment, $issuer, $reason, $snapshot);

        return back()->with('success', "Reissued certificate {$newCert->certificate_number} (supersedes {$certificate->certificate_number}).");
    }

    public function revoke(
        RevokeCertificateRequest $request,
        Certificate $certificate,
        RevokeCertificateAction $action,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();
        $reason = (string) $request->validated('revocation_reason');

        $action->execute($certificate, $actor, $reason);

        return back()->with('success', "Certificate {$certificate->certificate_number} revoked.");
    }

    public function reprint(Certificate $certificate): StreamedResponse
    {
        Gate::authorize('reprint', $certificate);

        $diskName = (string) config('academic.certificates.storage_disk', 'local');
        $disk = Storage::disk($diskName);
        abort_unless($disk->exists($certificate->file_path), 404, 'Certificate PDF not found.');

        AuditContext::run('Reprinted certificate PDF', function () use ($certificate): void {
            $certificate->update([
                'reprint_count' => $certificate->reprint_count + 1,
                'last_reprinted_at' => now(),
            ]);
        });

        return $disk->download($certificate->file_path, "{$certificate->certificate_number}.pdf", [
            'Content-Type' => 'application/pdf',
        ]);
    }

    public function bulkExport(BulkCertificateExportRequest $request): RedirectResponse
    {
        $snapshotId = (int) $request->validated('published_result_snapshot_id');

        $export = BulkCertificateExport::query()->create([
            'published_result_snapshot_id' => $snapshotId,
            'status' => ResultRunStatus::Pending,
            'requested_by' => $request->user()?->id,
        ]);

        GenerateBulkCertificatesJob::dispatch($export->id);

        return back()->with('success', 'Bulk certificate issuance and ZIP archive queued.');
    }

    public function downloadBulkZip(BulkCertificateExport $bulkExport): StreamedResponse
    {
        Gate::authorize('viewAny', Certificate::class);

        $diskName = (string) config('academic.certificates.storage_disk', 'local');
        $disk = Storage::disk($diskName);
        abort_unless(
            $bulkExport->zip_path !== null && $disk->exists($bulkExport->zip_path),
            404,
            'Bulk certificate ZIP archive is not ready or missing.',
        );

        return $disk->download(
            $bulkExport->zip_path,
            "certificates-snapshot-{$bulkExport->published_result_snapshot_id}.zip",
            ['Content-Type' => 'application/zip'],
        );
    }
}
