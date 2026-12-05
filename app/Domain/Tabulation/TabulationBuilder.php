<?php

namespace App\Domain\Tabulation;

use App\Domain\Offerings\OfferingRosterResolver;
use App\Models\AssessmentMark;
use App\Models\AssessmentScheme;
use App\Models\InstituteSetting;
use App\Models\Offering;
use RuntimeException;

final class TabulationBuilder
{
    public function __construct(
        private readonly OfferingRosterResolver $rosterResolver,
    ) {}

    /**
     * Build a canonical tabulation sheet data structure directly from an offering and its active scheme.
     *
     * @return array{
     *     institute_name: string,
     *     semester_heading: string,
     *     batch_line: string,
     *     subject_line: string,
     *     date_line: string,
     *     teacher_line: string,
     *     landscape: bool,
     *     include_total_column: bool,
     *     components: list<array{key: string, label: string, max: float}>,
     *     total_max: float,
     *     pass_on: ?float,
     *     rows: list<array{
     *         sl: int,
     *         student_code: string,
     *         student_name: string,
     *         status_code: ?string,
     *         cells: array<string, string>,
     *         total_display: string,
     *         grade: string,
     *         passed: bool
     *     }>,
     *     signatures: list<string>
     * }
     */
    public function build(Offering $offering): array
    {
        $offering->loadMissing(['batch', 'subject', 'semester', 'teacher', 'assessmentScheme']);
        $scheme = $offering->resolveEffectiveScheme();
        if (! $scheme instanceof AssessmentScheme) {
            throw new RuntimeException('Cannot build tabulation without an assessment scheme.');
        }

        /** @var array<string, array<string, mixed>> $rawComponents */
        $rawComponents = $scheme->definition['components'] ?? [];
        $components = [];
        $sumMax = 0.0;
        foreach ($rawComponents as $key => $comp) {
            $max = (float) ($comp['max'] ?? 0);
            $components[] = [
                'key' => (string) $key,
                'label' => (string) ($comp['label'] ?? $key),
                'max' => $max,
            ];
            $sumMax += $max;
        }

        $totalMax = (float) ($scheme->definition['scale'] ?? $sumMax);
        $passOn = isset($scheme->definition['pass_rules']['min_total'])
            ? (float) $scheme->definition['pass_rules']['min_total']
            : null;
        $includeTotalColumn = count($components) > 1;

        $roster = $this->rosterResolver->resolve($offering);
        $marksByEnrollment = AssessmentMark::query()
            ->where('offering_id', $offering->id)
            ->get()
            ->keyBy('enrollment_id');

        $rows = [];
        $sl = 1;
        foreach ($roster as $enrollment) {
            $mark = $marksByEnrollment->has($enrollment->id) ? $marksByEnrollment->get($enrollment->id) : null;
            $scores = $mark instanceof AssessmentMark ? $mark->component_scores : [];
            $rowStatus = $mark instanceof AssessmentMark ? $mark->status_code : null;

            $cells = [];
            foreach ($components as $comp) {
                $val = $scores[$comp['key']] ?? null;
                if ($rowStatus !== null && in_array($rowStatus, ['DO', 'BT', 'ENA'], true) && ($val === null || $val === '')) {
                    $cells[$comp['key']] = $rowStatus;
                } elseif ($val === null || $val === '') {
                    $cells[$comp['key']] = '';
                } else {
                    $cells[$comp['key']] = is_numeric($val) ? $this->formatNumber((float) $val) : (string) $val;
                }
            }

            $totalDisplay = ($mark instanceof AssessmentMark && $mark->total_score !== null)
                ? ($rowStatus !== null && in_array($rowStatus, ['DO', 'BT', 'ENA'], true)
                    ? $this->formatNumber($mark->total_score)." ({$rowStatus})"
                    : $this->formatNumber($mark->total_score))
                : ($rowStatus ?? '');

            $rows[] = [
                'sl' => $sl++,
                'student_code' => $enrollment->student->student_code,
                'student_name' => $enrollment->student->name,
                'status_code' => $rowStatus,
                'cells' => $cells,
                'total_display' => $totalDisplay,
                'grade' => $mark instanceof AssessmentMark ? ($mark->grade ?? '') : '',
                'passed' => $mark instanceof AssessmentMark && (bool) ($mark->passed ?? false),
            ];
        }

        $settings = InstituteSetting::current();
        $dateText = ($offering->end_date ?? now())->format('d M, Y');

        return [
            'institute_name' => $settings->institute_name,
            'semester_heading' => $offering->semester->name.' ('.$offering->assessment_type->label().')',
            'batch_line' => 'Batch: '.(string) $offering->batch->batch_number,
            'subject_line' => 'Subject: '.$offering->subject->name,
            'date_line' => 'Date: '.$dateText,
            'teacher_line' => 'TEACHER NAME: '.($offering->teacher_id !== null ? $offering->teacher->name : 'Unassigned'),
            'landscape' => count($components) > 4,
            'include_total_column' => $includeTotalColumn,
            'components' => $components,
            'total_max' => $totalMax,
            'pass_on' => $passOn,
            'rows' => $rows,
            'signatures' => ['Faculty', 'Exam Coordinator', 'Course Coordinator'],
        ];
    }

    private function formatNumber(float $value): string
    {
        if (abs($value - round($value)) < 0.0001) {
            return (string) ((int) round($value));
        }

        return rtrim(rtrim(number_format($value, 2, '.', ''), '0'), '.');
    }
}
