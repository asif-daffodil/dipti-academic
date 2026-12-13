<?php

namespace App\Domain\Roster;

use App\Domain\Offerings\AttachEnrollmentToClassesAction;
use App\Enums\StudentStatus;
use App\Models\Enrollment;
use App\Models\Student;
use App\Support\AuditContext;
use Illuminate\Support\Facades\DB;

final class CommitRosterImportAction
{
    public function __construct(
        private readonly PreviewRosterImportAction $previewAction,
        private readonly AttachEnrollmentToClassesAction $attachToClasses,
    ) {}

    /**
     * Commit all valid rows from an analyzed XLSX/CSV roster import inside a transaction.
     *
     * @return array{
     *     created_students: int,
     *     updated_students: int,
     *     upserted_enrollments: int,
     *     skipped_errors: int,
     *     preview: array<string, mixed>
     * }
     */
    public function execute(
        string $filePath,
        string $originalFilename = '',
        ?int $fallbackBatchId = null,
        ?int $fallbackProgramId = null,
        bool $updateExisting = true,
        ?int $offeringId = null,
    ): array {
        $preview = $this->previewAction->execute(
            $filePath,
            $originalFilename,
            $fallbackBatchId,
            $fallbackProgramId,
        );

        $createdStudents = 0;
        $updatedStudents = 0;
        $upsertedEnrollments = 0;

        AuditContext::run('Roster XLSX/CSV import', function () use (
            $preview,
            $updateExisting,
            $offeringId,
            &$createdStudents,
            &$updatedStudents,
            &$upsertedEnrollments,
        ): void {
            DB::transaction(function () use (
                $preview,
                $updateExisting,
                $offeringId,
                &$createdStudents,
                &$updatedStudents,
                &$upsertedEnrollments,
            ): void {
                foreach ($preview['rows'] as $row) {
                    $student = Student::withTrashed()->where('student_code', $row['student_code'])->first();

                    if ($student === null) {
                        $student = Student::query()->create([
                            'student_code' => $row['student_code'],
                            'name' => $row['name'],
                            'phone' => $row['phone'],
                            'secondary_phone' => $row['secondary_phone'],
                            'email' => $row['email'],
                            'status' => StudentStatus::tryFrom($row['status']) ?? StudentStatus::Active,
                            'notes' => $row['notes'],
                        ]);
                        $createdStudents++;
                    } elseif ($updateExisting) {
                        if ($student->trashed()) {
                            $student->restore();
                        }
                        $student->update([
                            'name' => $row['name'],
                            'phone' => $row['phone'] ?? $student->phone,
                            'secondary_phone' => $row['secondary_phone'] ?? $student->secondary_phone,
                            'email' => $row['email'] ?? $student->email,
                            'notes' => $row['notes'] ?? $student->notes,
                        ]);
                        $updatedStudents++;
                    }

                    $enrollment = Enrollment::query()->updateOrCreate(
                        [
                            'student_id' => $student->id,
                            'batch_id' => $row['resolved_batch_id'],
                            'program_id' => $row['resolved_program_id'],
                        ],
                        [
                            'status' => $row['status'],
                            'study_mode' => $row['study_mode'],
                            'accounts_status' => $row['accounts_status'],
                            'enrolled_at' => now()->toDateString(),
                        ],
                    );
                    $upsertedEnrollments++;
                    $this->attachToClasses->execute($enrollment);

                    if ($offeringId !== null) {
                        $enrollment->offerings()->syncWithoutDetaching([$offeringId => ['status' => 'enrolled']]);
                    }
                }
            });
        });

        return [
            'created_students' => $createdStudents,
            'updated_students' => $updatedStudents,
            'upserted_enrollments' => $upsertedEnrollments,
            'skipped_errors' => $preview['error_count'],
            'preview' => $preview,
        ];
    }
}
