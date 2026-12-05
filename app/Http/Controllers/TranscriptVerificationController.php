<?php

namespace App\Http\Controllers;

use App\Models\InstituteSetting;
use App\Models\Transcript;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;

class TranscriptVerificationController extends Controller
{
    /**
     * Public verification endpoint for QR scans. Strictly omits student phone/email.
     */
    public function __invoke(string $token): Response
    {
        $transcript = Transcript::query()
            ->with(['publishedResultSnapshot.semester', 'publishedResultSnapshot.batch'])
            ->where('verification_token', $token)
            ->firstOrFail();

        $disk = Storage::disk((string) config('academic.transcripts.storage_disk', 'local'));
        $fileExists = $disk->exists($transcript->file_path);
        $actualHash = $fileExists ? hash('sha256', (string) $disk->get($transcript->file_path)) : null;
        $hashVerified = $actualHash !== null && hash_equals($transcript->sha256_hash, $actualHash);

        $payload = $transcript->payload;
        $studentInfo = $payload['student'] ?? [];
        $settings = InstituteSetting::current();

        return Inertia::render('transcripts/verify', [
            'verification' => [
                'transcript_number' => $transcript->transcript_number,
                'version' => $transcript->version,
                'is_current' => $transcript->is_current,
                'reissue_reason' => $transcript->reissue_reason,
                'issued_at' => $transcript->issued_at->toDateTimeString(),
                'hash_verified' => $hashVerified,
                'sha256_prefix' => substr($transcript->sha256_hash, 0, 16),
                'institute_name' => $settings->institute_name,
                'student_code' => (string) ($studentInfo['student_code'] ?? ''),
                'student_name' => (string) ($studentInfo['student_name'] ?? ''),
                'program_label' => (string) ($studentInfo['program_label'] ?? ''),
                'batch_label' => (string) ($studentInfo['batch_label'] ?? ''),
                'overall' => $payload['overall'] ?? [],
                'semesters' => $payload['semesters'] ?? [],
            ],
        ]);
    }
}
