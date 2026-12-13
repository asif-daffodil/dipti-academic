<?php

namespace App\Domain\Results;

use App\Enums\OfferingAssessmentType;
use App\Enums\ResultRunStatus;
use App\Models\AssessmentMark;
use App\Models\AssessmentScheme;
use App\Models\Enrollment;
use App\Models\Offering;
use App\Models\ResultRun;
use App\Models\StudentSemesterResult;
use App\Support\AuditContext;
use Illuminate\Support\Facades\DB;
use RuntimeException;

final class GenerateSemesterResultsAction
{
    public function __construct(
        private readonly BatchResultCalculator $batchCalculator,
    ) {}

    /**
     * Compute and persist semester results idempotently from Approved/Locked offerings only.
     */
    public function execute(ResultRun $run): ResultRun
    {
        $run->update(['status' => ResultRunStatus::Processing, 'error_message' => null]);

        $offeringsQuery = Offering::query()
            ->with(['subject', 'teacher', 'assessmentScheme', 'programs'])
            ->where('batch_id', $run->batch_id)
            ->where('semester_id', $run->semester_id)
            ->where('assessment_type', $run->assessment_type->value);

        if ($run->program_id !== null) {
            $programId = $run->program_id;
            $offeringsQuery->where(function ($q) use ($programId): void {
                $q->whereHas('programs', fn ($pq) => $pq->where('programs.id', $programId))
                    ->orWhereDoesntHave('programs');
            });
        }

        $allOfferings = $offeringsQuery->orderBy('id')->get();
        $approvedOfferings = $allOfferings
            ->filter(fn (Offering $o): bool => $o->marks_workflow_status->isApprovedForResults())
            ->values();

        $unapprovedOfferings = $allOfferings
            ->filter(fn (Offering $o): bool => ! $o->marks_workflow_status->isApprovedForResults())
            ->map(static fn (Offering $o): array => [
                'offering_id' => $o->id,
                'subject_code' => $o->subject->code,
                'subject_name' => $o->subject->name,
                'teacher_name' => $o->teacher_id !== null ? $o->teacher->name : 'Unassigned',
                'workflow_status' => $o->marks_workflow_status->value,
                'workflow_label' => $o->marks_workflow_status->label(),
            ])
            ->values()
            ->all();

        $missingOfferings = [];
        if ($allOfferings->isEmpty()) {
            $missingOfferings[] = [
                'reason' => 'No classes exist for this batch, semester, and assessment type.',
            ];
        }

        if ($approvedOfferings->isEmpty()) {
            $run->update([
                'status' => ResultRunStatus::Failed,
                'missing_offerings' => $missingOfferings,
                'unapproved_offerings' => $unapprovedOfferings,
                'error_message' => 'No approved or locked classes are available for result generation.',
            ]);

            return $run->fresh() ?? $run;
        }

        $enrollmentQuery = Enrollment::query()
            ->with(['student', 'program', 'track'])
            ->where('enrollments.batch_id', $run->batch_id)
            ->join('students', 'students.id', '=', 'enrollments.student_id')
            ->orderBy('students.student_code')
            ->select('enrollments.*');

        if ($run->program_id !== null) {
            $enrollmentQuery->where('enrollments.program_id', $run->program_id);
        }

        $enrollments = $enrollmentQuery->get();

        $marksByOfferingAndEnrollment = AssessmentMark::query()
            ->whereIn('offering_id', $approvedOfferings->pluck('id')->all())
            ->get()
            ->groupBy('offering_id')
            ->map(static fn ($group) => $group->keyBy('enrollment_id'));

        // Identify approved offerings missing marks rows for enrolled students
        foreach ($approvedOfferings as $offering) {
            $offeringMarks = $marksByOfferingAndEnrollment->get($offering->id);
            $enteredCount = $offeringMarks !== null ? $offeringMarks->count() : 0;
            if ($enteredCount === 0) {
                $missingOfferings[] = [
                    'offering_id' => $offering->id,
                    'subject_code' => $offering->subject->code,
                    'subject_name' => $offering->subject->name,
                    'reason' => 'Approved class has zero entered student marks.',
                ];
            }
        }

        $primaryScheme = $run->assessmentScheme ?? $approvedOfferings->first()->resolveEffectiveScheme();
        if (! $primaryScheme instanceof AssessmentScheme) {
            throw new RuntimeException('Unable to resolve overall assessment scheme.');
        }

        $computedStudentRows = $this->batchCalculator->calculate($approvedOfferings, $enrollments, $primaryScheme);

        $gradeDistribution = array_count_values(array_column($computedStudentRows, 'grade'));
        $statusCounts = array_count_values(array_column($computedStudentRows, 'status_code'));
        $doCount = $statusCounts['DO'] ?? 0;
        $btCount = $statusCounts['BT'] ?? 0;
        $enaCount = $statusCounts['ENA'] ?? 0;
        $passedCount = $statusCounts['PASS'] ?? 0;
        $failedCount = $statusCounts['FAIL'] ?? 0;
        $appearedCount = $passedCount + $failedCount;

        $totalStudents = count($computedStudentRows);
        $denominator = max(1, $appearedCount + $enaCount);
        $passRate = round(($passedCount / $denominator) * 100, 2);
        $failRate = round((($failedCount + $enaCount) / $denominator) * 100, 2);

        $summaryStats = [
            'total_students' => $totalStudents,
            'do_count' => $doCount,
            'bt_count' => $btCount,
            'ena_count' => $enaCount,
            'appeared_count' => $appearedCount,
            'passed_count' => $passedCount,
            'failed_count' => $failedCount,
            'pass_rate' => $passRate,
            'fail_rate' => $failRate,
            'grade_distribution' => $gradeDistribution,
            'approved_offerings_count' => $approvedOfferings->count(),
            'unapproved_offerings_count' => count($unapprovedOfferings),
        ];

        AuditContext::run('Generated semester results from approved classes', function () use (
            $run,
            $primaryScheme,
            $missingOfferings,
            $unapprovedOfferings,
            $summaryStats,
            $computedStudentRows,
        ): void {
            DB::transaction(function () use (
                $run,
                $primaryScheme,
                $missingOfferings,
                $unapprovedOfferings,
                $summaryStats,
                $computedStudentRows,
            ): void {
                $activeEnrollmentIds = array_column($computedStudentRows, 'enrollment_id');
                if ($activeEnrollmentIds !== []) {
                    StudentSemesterResult::query()
                        ->where('result_run_id', $run->id)
                        ->whereNotIn('enrollment_id', $activeEnrollmentIds)
                        ->delete();
                }

                foreach ($computedStudentRows as $row) {
                    StudentSemesterResult::query()->updateOrCreate(
                        [
                            'result_run_id' => $run->id,
                            'enrollment_id' => $row['enrollment_id'],
                        ],
                        [
                            'student_id' => $row['student_id'],
                            'subject_results' => $row['subject_results'],
                            'grand_total' => $row['grand_total'],
                            'max_total' => $row['max_total'],
                            'average' => $row['average'],
                            'grade' => $row['grade'],
                            'passed' => $row['passed'],
                            'status_code' => $row['status_code'],
                            'reasons' => $row['reasons'],
                        ],
                    );
                }

                $run->update([
                    'assessment_scheme_id' => $primaryScheme->id,
                    'status' => ResultRunStatus::Completed,
                    'missing_offerings' => $missingOfferings,
                    'unapproved_offerings' => $unapprovedOfferings,
                    'summary_stats' => $summaryStats,
                    'generated_at' => now(),
                ]);
            });
        });

        return $run->fresh(['batch', 'semester', 'program', 'assessmentScheme', 'studentSemesterResults.student']) ?? $run;
    }

    /**
     * Inspect readiness for generating a batch/semester result run before queuing.
     *
     * @return array{
     *     approved_offerings: list<array<string, mixed>>,
     *     unapproved_offerings: list<array<string, mixed>>,
     *     ready: bool
     * }
     */
    public function inspectReadiness(
        int $batchId,
        int $semesterId,
        OfferingAssessmentType $assessmentType,
        ?int $programId = null,
    ): array {
        $query = Offering::query()
            ->with(['subject', 'teacher'])
            ->where('batch_id', $batchId)
            ->where('semester_id', $semesterId)
            ->where('assessment_type', $assessmentType->value);

        if ($programId !== null) {
            $query->where(function ($q) use ($programId): void {
                $q->whereHas('programs', fn ($pq) => $pq->where('programs.id', $programId))
                    ->orWhereDoesntHave('programs');
            });
        }

        $offerings = $query->orderBy('id')->get();
        $approved = [];
        $unapproved = [];

        foreach ($offerings as $offering) {
            $item = [
                'offering_id' => $offering->id,
                'subject_code' => $offering->subject->code,
                'subject_name' => $offering->subject->name,
                'teacher_name' => $offering->teacher_id !== null ? $offering->teacher->name : 'Unassigned',
                'workflow_status' => $offering->marks_workflow_status->value,
                'workflow_label' => $offering->marks_workflow_status->label(),
            ];

            if ($offering->marks_workflow_status->isApprovedForResults()) {
                $approved[] = $item;
            } else {
                $unapproved[] = $item;
            }
        }

        return [
            'approved_offerings' => $approved,
            'unapproved_offerings' => $unapproved,
            'ready' => count($approved) > 0,
        ];
    }
}
