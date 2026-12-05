<?php

namespace App\Domain\Results;

use App\Enums\ResultRunStatus;
use App\Models\AssessmentScheme;
use App\Models\Offering;
use App\Models\PublishedResultSnapshot;
use App\Models\ResultRun;
use App\Models\User;
use App\Support\AuditContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class PublishResultSnapshotAction
{
    /**
     * Publish an immutable snapshot of computed semester results, freezing inputs, scheme versions, and outputs.
     */
    public function execute(ResultRun $run, User $actor, ?string $republishReason = null): PublishedResultSnapshot
    {
        if ($run->status !== ResultRunStatus::Completed) {
            throw ValidationException::withMessages([
                'result_run' => 'Only completed result runs can be published.',
            ]);
        }

        $run->loadMissing([
            'batch',
            'semester',
            'program',
            'assessmentScheme',
            'studentSemesterResults.student',
            'studentSemesterResults.enrollment.program',
        ]);

        if ($run->studentSemesterResults->isEmpty()) {
            throw ValidationException::withMessages([
                'result_run' => 'Cannot publish an empty result run.',
            ]);
        }

        $trimmedReason = $republishReason !== null ? trim($republishReason) : null;

        $existingCurrent = PublishedResultSnapshot::query()
            ->where('batch_id', $run->batch_id)
            ->where('semester_id', $run->semester_id)
            ->where('program_id', $run->program_id)
            ->where('assessment_type', $run->assessment_type->value)
            ->where('is_current', true)
            ->first();

        if ($existingCurrent instanceof PublishedResultSnapshot && ($trimmedReason === null || $trimmedReason === '')) {
            throw ValidationException::withMessages([
                'republish_reason' => 'A republish reason is required when superseding an already published result.',
            ]);
        }

        $schemeSnapshots = $this->collectFrozenSchemes($run);

        $firstRow = $run->studentSemesterResults->first();
        $subjectsMeta = [];
        foreach ($firstRow->subject_results as $subjRow) {
            $subjectsMeta[] = [
                'offering_id' => $subjRow['offering_id'],
                'subject_id' => $subjRow['subject_id'],
                'subject_code' => $subjRow['subject_code'],
                'subject_name' => $subjRow['subject_name'],
                'scheme_code' => $subjRow['scheme_code'],
                'scheme_version' => $subjRow['scheme_version'],
                'groups' => array_keys($subjRow['group_totals'] ?? []),
            ];
        }

        $studentsPayload = [];
        $failList = [];
        $enaList = [];

        foreach ($run->studentSemesterResults as $res) {
            $entry = [
                'student_id' => $res->student_id,
                'enrollment_id' => $res->enrollment_id,
                'student_code' => $res->student->student_code,
                'student_name' => $res->student->name,
                'program_code' => $res->enrollment->program->code,
                'subject_results' => $res->subject_results,
                'grand_total' => $res->grand_total,
                'max_total' => $res->max_total,
                'average' => $res->average,
                'grade' => $res->grade,
                'passed' => $res->passed,
                'status_code' => $res->status_code,
                'reasons' => $res->reasons ?? [],
            ];
            $studentsPayload[] = $entry;

            if ($res->status_code === 'FAIL') {
                $failList[] = [
                    'student_code' => $entry['student_code'],
                    'student_name' => $entry['student_name'],
                    'grand_total' => $entry['grand_total'],
                    'average' => $entry['average'],
                    'reasons' => $entry['reasons'],
                ];
            } elseif ($res->status_code === 'ENA') {
                $enaList[] = [
                    'student_code' => $entry['student_code'],
                    'student_name' => $entry['student_name'],
                    'reasons' => $entry['reasons'],
                ];
            }
        }

        $gradeBands = $run->assessmentScheme?->definition['overall_rules']['grade_bands']
            ?? $run->assessmentScheme?->definition['grade_bands']
            ?? [];

        $payload = [
            'batch' => [
                'id' => $run->batch_id,
                'batch_number' => $run->batch->batch_number,
                'label' => $run->batch->label,
            ],
            'semester' => [
                'id' => $run->semester_id,
                'code' => $run->semester->code,
                'name' => $run->semester->name,
            ],
            'program' => $run->program !== null ? [
                'id' => $run->program->id,
                'code' => $run->program->code,
                'name' => $run->program->name,
            ] : null,
            'assessment_type' => $run->assessment_type->value,
            'assessment_type_label' => $run->assessment_type->label(),
            'subjects' => $subjectsMeta,
            'students' => $studentsPayload,
            'summary_stats' => $run->summary_stats ?? [],
            'grade_legend' => $gradeBands,
            'special_status_legend' => array_keys($run->assessmentScheme?->definition['special_statuses'] ?? []),
            'fail_list' => $failList,
            'ena_list' => $enaList,
            'signatories' => [
                'Course Coordinator',
                'Deputy Academic Director',
                'Executive Director',
            ],
        ];

        $auditReason = $existingCurrent instanceof PublishedResultSnapshot
            ? "Republished result snapshot: {$trimmedReason}"
            : 'Initial publication of semester result snapshot';

        return AuditContext::run($auditReason, function () use (
            $run,
            $actor,
            $existingCurrent,
            $schemeSnapshots,
            $payload,
            $trimmedReason,
        ): PublishedResultSnapshot {
            return DB::transaction(function () use (
                $run,
                $actor,
                $existingCurrent,
                $schemeSnapshots,
                $payload,
                $trimmedReason,
            ): PublishedResultSnapshot {
                $nextVersion = 1;
                $supersedesId = null;

                if ($existingCurrent instanceof PublishedResultSnapshot) {
                    $maxVersion = (int) PublishedResultSnapshot::query()
                        ->where('batch_id', $run->batch_id)
                        ->where('semester_id', $run->semester_id)
                        ->where('program_id', $run->program_id)
                        ->where('assessment_type', $run->assessment_type->value)
                        ->max('version');
                    $nextVersion = $maxVersion + 1;
                    $supersedesId = $existingCurrent->id;

                    $existingCurrent->update(['is_current' => false]);
                }

                return PublishedResultSnapshot::query()->create([
                    'result_run_id' => $run->id,
                    'batch_id' => $run->batch_id,
                    'semester_id' => $run->semester_id,
                    'program_id' => $run->program_id,
                    'assessment_type' => $run->assessment_type,
                    'version' => $nextVersion,
                    'is_current' => true,
                    'scheme_snapshots' => $schemeSnapshots,
                    'payload' => $payload,
                    'republish_reason' => $trimmedReason !== '' ? $trimmedReason : null,
                    'supersedes_snapshot_id' => $supersedesId,
                    'published_by' => $actor->id,
                    'published_at' => now(),
                ]);
            });
        });
    }

    /**
     * Freeze exact scheme definitions into snapshot JSON so later scheme changes cannot affect published results.
     *
     * @return array<string, array<string, mixed>>
     */
    private function collectFrozenSchemes(ResultRun $run): array
    {
        $snapshots = [];

        if ($run->assessmentScheme instanceof AssessmentScheme) {
            $snapshots[$run->assessmentScheme->code] = [
                'id' => $run->assessmentScheme->id,
                'code' => $run->assessmentScheme->code,
                'version' => $run->assessmentScheme->version,
                'name' => $run->assessmentScheme->name,
                'definition' => $run->assessmentScheme->definition,
            ];
        }

        $firstRow = $run->studentSemesterResults->first();
        if ($firstRow !== null) {
            $offeringIds = array_column($firstRow->subject_results, 'offering_id');
            if ($offeringIds !== []) {
                $offerings = Offering::query()->with('assessmentScheme')->whereIn('id', $offeringIds)->get();
                foreach ($offerings as $offering) {
                    $scheme = $offering->resolveEffectiveScheme();
                    if ($scheme instanceof AssessmentScheme) {
                        $snapshots[$scheme->code] = [
                            'id' => $scheme->id,
                            'code' => $scheme->code,
                            'version' => $scheme->version,
                            'name' => $scheme->name,
                            'definition' => $scheme->definition,
                        ];
                    }
                }
            }
        }

        return $snapshots;
    }
}
