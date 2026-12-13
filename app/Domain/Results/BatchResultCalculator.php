<?php

namespace App\Domain\Results;

use App\Domain\Grading\Data\SubjectResult;
use App\Domain\Grading\OverallResultCalculator;
use App\Domain\Grading\SubjectResultCalculator;
use App\Domain\Offerings\OfferingRosterResolver;
use App\Enums\EnrollmentStatus;
use App\Models\AssessmentMark;
use App\Models\AssessmentScheme;
use App\Models\Enrollment;
use App\Models\Offering;
use Illuminate\Support\Collection;
use RuntimeException;

/**
 * Combines accepted mark sheets into one result row per student. The semester result and the
 * two-semester final result both use this, so their numbers always agree.
 */
final class BatchResultCalculator
{
    public function __construct(
        private readonly SubjectResultCalculator $subjectCalculator,
        private readonly OverallResultCalculator $overallCalculator,
        private readonly OfferingRosterResolver $rosterResolver,
    ) {}

    /**
     * @param  Collection<int, Offering>  $offerings
     * @param  Collection<int, Enrollment>  $enrollments
     * @return list<array{
     *     enrollment_id: int,
     *     student_id: int,
     *     subject_results: list<array<string, mixed>>,
     *     grand_total: float,
     *     max_total: float,
     *     average: float,
     *     grade: string,
     *     passed: bool,
     *     status_code: string,
     *     reasons: list<string>
     * }>
     */
    public function calculate(Collection $offerings, Collection $enrollments, AssessmentScheme $overallScheme): array
    {
        $schemes = [];
        $rosters = [];
        foreach ($offerings as $offering) {
            $scheme = $offering->resolveEffectiveScheme();
            if (! $scheme instanceof AssessmentScheme) {
                throw new RuntimeException("Approved class [{$offering->id}] has no assessment scheme.");
            }
            $schemes[$offering->id] = $scheme;
            $rosters[$offering->id] = $this->rosterResolver->resolve($offering)->keyBy('id');
        }

        $marks = AssessmentMark::query()
            ->whereIn('offering_id', $offerings->pluck('id')->all())
            ->get()
            ->groupBy('offering_id')
            ->map(static fn ($group) => $group->keyBy('enrollment_id'));

        $rows = [];
        foreach ($enrollments as $enrollment) {
            $subjectResults = [];
            $subjectRows = [];

            foreach ($offerings as $offering) {
                $mark = $marks->get($offering->id)?->get($enrollment->id);
                $isEnrolled = $mark !== null || $rosters[$offering->id]->has($enrollment->id);
                $result = $isEnrolled
                    ? $this->subjectResult($schemes[$offering->id], $mark, $enrollment)
                    : new SubjectResult([], [], 0.0, '-', true, [], 'NA', true);

                $subjectResults[] = $result;
                $subjectRows[] = $this->subjectRow($offering, $schemes[$offering->id], $mark, $result);
            }

            // A student of the batch who takes none of these classes has no result here
            if (array_filter($subjectResults, static fn (SubjectResult $result): bool => $result->status !== 'NA') === []) {
                continue;
            }

            $overall = $this->overallCalculator->calculate($overallScheme, $subjectResults);
            $statusCode = match (true) {
                $enrollment->status === EnrollmentStatus::Do => 'DO',
                $enrollment->status === EnrollmentStatus::Bt => 'BT',
                array_filter($subjectResults, $this->missedExam(...)) !== [] => 'ENA',
                $overall->passed => 'PASS',
                default => 'FAIL',
            };

            $rows[] = [
                'enrollment_id' => $enrollment->id,
                'student_id' => $enrollment->student_id,
                'subject_results' => $subjectRows,
                'grand_total' => $overall->grandTotal,
                'max_total' => $overall->maxTotal,
                'average' => $overall->average,
                'grade' => in_array($statusCode, ['DO', 'BT', 'ENA'], true) ? $statusCode : $overall->grade,
                'passed' => $statusCode === 'PASS',
                'status_code' => $statusCode,
                'reasons' => $overall->reasons,
            ];
        }

        return $rows;
    }

    /**
     * ENA may be recorded for the whole subject or typed straight into an exam cell.
     */
    private function missedExam(SubjectResult $result): bool
    {
        if ($result->status === 'ENA') {
            return true;
        }

        foreach ($result->components as $component) {
            if ($component->status === 'ENA') {
                return true;
            }
        }

        return false;
    }

    private function subjectResult(AssessmentScheme $scheme, ?AssessmentMark $mark, Enrollment $enrollment): SubjectResult
    {
        $scores = $mark->component_scores ?? [];
        $statusCode = $mark->status_code ?? $enrollment->status->marksCode();

        return $this->subjectCalculator->calculate(
            $scheme,
            $statusCode !== null ? [...$scores, 'status' => $statusCode] : $scores,
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function subjectRow(Offering $offering, AssessmentScheme $scheme, ?AssessmentMark $mark, SubjectResult $result): array
    {
        $groupTotals = [];
        foreach ($result->groupTotals as $groupKey => $group) {
            $groupTotals[$groupKey] = [
                'label' => $group->label,
                'raw' => $group->rawSum,
                'scaled' => $group->weightedScore,
                'weight' => $group->weight,
            ];
        }

        return [
            'offering_id' => $offering->id,
            'subject_id' => $offering->subject_id,
            'subject_code' => $offering->subject->code,
            'subject_name' => $offering->subject->name,
            'scheme_code' => $scheme->code,
            'scheme_version' => $scheme->version,
            'component_scores' => $mark->component_scores ?? [],
            'group_totals' => $groupTotals,
            'total' => $result->total,
            'grade' => $result->grade,
            'passed' => $result->passed,
            'status_code' => $result->status,
            'excluded_from_overall' => $result->excludedFromOverall,
            'reasons' => $result->reasons,
        ];
    }
}
