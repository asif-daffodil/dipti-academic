<?php

namespace App\Domain\Transcripts;

use App\Models\InstituteSetting;
use App\Models\PublishedResultSnapshot;
use App\Models\Student;
use App\Models\Transcript;
use App\Models\User;
use App\Support\AuditContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class IssueTranscriptAction
{
    public function __construct(
        private readonly TranscriptPdfExporter $pdfExporter,
    ) {}

    /**
     * Issue an official transcript strictly from a PublishedResultSnapshot,
     * computing and persisting its PDF file and SHA-256 checksum.
     */
    public function execute(
        Student $student,
        PublishedResultSnapshot $snapshot,
        User $issuer,
        ?string $reissueReason = null,
    ): Transcript {
        if (! $snapshot->is_current) {
            throw ValidationException::withMessages([
                'published_result_snapshot_id' => 'Transcripts may only be issued from the current published result snapshot.',
            ]);
        }

        $studentsPayload = $snapshot->payload['students'] ?? [];
        $matchedStudentEntry = null;
        foreach ($studentsPayload as $entry) {
            if ((int) ($entry['student_id'] ?? 0) === $student->id) {
                $matchedStudentEntry = $entry;
                break;
            }
        }

        if ($matchedStudentEntry === null) {
            throw ValidationException::withMessages([
                'student_id' => 'Student does not appear in the selected published result snapshot.',
            ]);
        }

        $existingCurrent = Transcript::query()
            ->where('student_id', $student->id)
            ->where('published_result_snapshot_id', $snapshot->id)
            ->where('is_current', true)
            ->first();

        $trimmedReason = $reissueReason !== null ? trim($reissueReason) : null;
        if ($existingCurrent instanceof Transcript && ($trimmedReason === null || $trimmedReason === '')) {
            throw ValidationException::withMessages([
                'reissue_reason' => 'A reissue reason is required when superseding an existing current transcript.',
            ]);
        }

        $settings = InstituteSetting::current();
        $issuedAt = now();
        $year = (int) $issuedAt->format('Y');
        $prefix = (string) config('academic.transcripts.prefix', 'TR');

        // Build all published semesters for this student (prior published + current snapshot)
        $allCurrentSnapshots = PublishedResultSnapshot::query()
            ->where('is_current', true)
            ->orderBy('semester_id')
            ->orderBy('published_at')
            ->orderBy('id')
            ->get();

        $semesterTables = [];
        foreach ($allCurrentSnapshots as $pub) {
            $pubStudents = $pub->payload['students'] ?? [];
            foreach ($pubStudents as $pubStu) {
                if ((int) ($pubStu['student_id'] ?? 0) !== $student->id) {
                    continue;
                }

                // Include only snapshots for same program scope if program is known
                if (
                    $snapshot->program_id !== null
                    && $pub->program_id !== null
                    && $pub->program_id !== $snapshot->program_id
                ) {
                    continue;
                }

                $semName = (string) ($pub->payload['semester']['name'] ?? ('Semester '.$pub->semester_id));
                $typeLabel = (string) ($pub->payload['assessment_type_label'] ?? $pub->assessment_type->label());
                // A semester published for the whole batch and again for the course counts once, newest copy
                $semesterTables["{$pub->batch_id}-{$pub->semester_id}-{$pub->assessment_type->value}"] = [
                    'semester_label' => "{$semName} ({$typeLabel})",
                    'subjects' => array_values(array_filter(
                        $pubStu['subject_results'] ?? [],
                        static fn (array $subject): bool => ($subject['status_code'] ?? null) !== 'NA',
                    )),
                    'grand_total' => $this->fmtNum((float) ($pubStu['grand_total'] ?? 0)),
                    'max_total' => $this->fmtNum((float) ($pubStu['max_total'] ?? 0)),
                    'average' => number_format((float) ($pubStu['average'] ?? 0), 2, '.', ''),
                    'grade' => (string) ($pubStu['grade'] ?? ''),
                    'status_code' => (string) ($pubStu['status_code'] ?? ''),
                ];
            }
        }

        $semesterTables = array_values($semesterTables);

        $gradeBandsRaw = $snapshot->payload['grade_legend'] ?? [];
        $legend = [];
        $prevUpper = null;
        foreach ($gradeBandsRaw as $band) {
            $grade = (string) ($band['grade'] ?? '');
            $min = (float) ($band['min'] ?? 0);
            $range = $prevUpper === null
                ? $this->fmtNum($min).'+'
                : $this->fmtNum($min).' - '.$this->fmtNum($prevUpper - 1);
            $legend[] = ['label' => $grade, 'range' => $range];
            $prevUpper = $min;
        }

        $programLabel = (string) ($matchedStudentEntry['program_code'] ?? '');
        if (($snapshot->payload['program']['name'] ?? null) !== null) {
            $programLabel = $snapshot->payload['program']['name'].' ('.$snapshot->payload['program']['code'].')';
        }

        $batchLabel = (string) ($snapshot->payload['batch']['label'] ?? ('Batch '.$snapshot->batch_id));
        $verificationToken = Str::random(32);
        $verificationUrl = route('transcripts.verify', ['token' => $verificationToken]);

        $auditReason = $existingCurrent instanceof Transcript
            ? "Reissued transcript: {$trimmedReason}"
            : 'Issued official academic transcript';

        return AuditContext::run($auditReason, function () use (
            $student,
            $snapshot,
            $issuer,
            $existingCurrent,
            $trimmedReason,
            $settings,
            $issuedAt,
            $year,
            $prefix,
            $semesterTables,
            $legend,
            $matchedStudentEntry,
            $programLabel,
            $batchLabel,
            $verificationToken,
            $verificationUrl,
        ): Transcript {
            return DB::transaction(function () use (
                $student,
                $snapshot,
                $issuer,
                $existingCurrent,
                $trimmedReason,
                $settings,
                $issuedAt,
                $year,
                $prefix,
                $semesterTables,
                $legend,
                $matchedStudentEntry,
                $programLabel,
                $batchLabel,
                $verificationToken,
                $verificationUrl,
            ): Transcript {
                $nextVersion = 1;
                $supersedesId = null;

                if ($existingCurrent instanceof Transcript) {
                    $maxVersion = (int) Transcript::query()
                        ->where('student_id', $student->id)
                        ->where('published_result_snapshot_id', $snapshot->id)
                        ->max('version');
                    $nextVersion = $maxVersion + 1;
                    $supersedesId = $existingCurrent->id;
                    $existingCurrent->update(['is_current' => false]);
                }

                $transcriptNumber = $this->nextTranscriptNumber($prefix, $year);

                $payload = [
                    'transcript_number' => $transcriptNumber,
                    'version' => $nextVersion,
                    'snapshot_id' => $snapshot->id,
                    'issued_at' => $issuedAt->toIso8601String(),
                    'issued_at_display' => $issuedAt->format('d F Y'),
                    'verification_url' => $verificationUrl,
                    'student' => [
                        'student_id' => $student->id,
                        'student_code' => $student->student_code,
                        'student_name' => $student->name,
                        'program_label' => $programLabel,
                        'batch_label' => $batchLabel,
                    ],
                    'semesters' => $semesterTables,
                    'overall' => [
                        'grand_total' => $this->fmtNum((float) ($matchedStudentEntry['grand_total'] ?? 0)),
                        'average' => number_format((float) ($matchedStudentEntry['average'] ?? 0), 2, '.', ''),
                        'grade' => (string) ($matchedStudentEntry['grade'] ?? ''),
                        'status_code' => (string) ($matchedStudentEntry['status_code'] ?? ''),
                    ],
                    'grade_legend' => $legend,
                ];

                $pdfBytes = $this->pdfExporter->render($payload, $settings);
                $sha256 = hash('sha256', $pdfBytes);

                $disk = (string) config('academic.transcripts.storage_disk', 'local');
                $dir = trim((string) config('academic.transcripts.storage_directory', 'transcripts'), '/');
                $filePath = "{$dir}/{$year}/{$transcriptNumber}.pdf";
                Storage::disk($disk)->put($filePath, $pdfBytes);

                return Transcript::query()->create([
                    'transcript_number' => $transcriptNumber,
                    'student_id' => $student->id,
                    'published_result_snapshot_id' => $snapshot->id,
                    'version' => $nextVersion,
                    'is_current' => true,
                    'supersedes_transcript_id' => $supersedesId,
                    'reissue_reason' => $trimmedReason !== '' ? $trimmedReason : null,
                    'verification_token' => $verificationToken,
                    'file_path' => $filePath,
                    'sha256_hash' => $sha256,
                    'issued_by' => $issuer->id,
                    'issued_at' => $issuedAt,
                    'payload' => $payload,
                ]);
            });
        });
    }

    private function nextTranscriptNumber(string $prefix, int $year): string
    {
        $yearPrefix = "{$prefix}-{$year}-";
        $latest = Transcript::query()
            ->where('transcript_number', 'like', "{$yearPrefix}%")
            ->orderByDesc('transcript_number')
            ->value('transcript_number');

        $nextSeq = 1;
        if (is_string($latest) && preg_match('/-(\d+)$/', $latest, $matches) === 1) {
            $nextSeq = ((int) $matches[1]) + 1;
        }

        return sprintf('%s%06d', $yearPrefix, $nextSeq);
    }

    private function fmtNum(float $value): string
    {
        if (abs($value - round($value)) < 0.0001) {
            return (string) ((int) round($value));
        }

        return rtrim(rtrim(number_format($value, 2, '.', ''), '0'), '.');
    }
}
