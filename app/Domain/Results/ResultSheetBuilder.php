<?php

namespace App\Domain\Results;

use App\Models\InstituteSetting;
use App\Models\PublishedResultSnapshot;
use App\Models\ResultRun;

final class ResultSheetBuilder
{
    /**
     * Build a canonical result-sheet export model from an immutable PublishedResultSnapshot
     * (never touching live assessment schemes or live marks).
     *
     * @return array<string, mixed>
     */
    public function fromSnapshot(PublishedResultSnapshot $snapshot): array
    {
        $payload = $snapshot->payload;
        $settings = InstituteSetting::current();

        $batchLabel = (string) ($payload['batch']['label'] ?? ('Batch '.$snapshot->batch_id));
        $semesterName = (string) ($payload['semester']['name'] ?? ('Semester '.$snapshot->semester_id));
        $programCode = (string) ($payload['program']['code'] ?? 'ALL');
        $typeLabel = (string) ($payload['assessment_type_label'] ?? $snapshot->assessment_type->label());

        return $this->normalizePayload(
            title: "Final Result - {$batchLabel} ({$semesterName} {$typeLabel}) v{$snapshot->version}",
            instituteName: $settings->institute_name,
            subtitle: "{$semesterName} ({$typeLabel}) — Official Published Result (v{$snapshot->version})",
            metaLine: "Batch: {$batchLabel} | Program: {$programCode} | Published: ".$snapshot->published_at->format('d M, Y'),
            rawSubjects: $payload['subjects'] ?? [],
            rawStudents: $payload['students'] ?? [],
            summaryStats: $payload['summary_stats'] ?? [],
            gradeLegendRaw: $payload['grade_legend'] ?? [],
            specialStatuses: $payload['special_status_legend'] ?? [],
            failList: $payload['fail_list'] ?? [],
            enaList: $payload['ena_list'] ?? [],
            signatures: $payload['signatories'] ?? ['Course Coordinator', 'Deputy Academic Director', 'Executive Director'],
        );
    }

    /**
     * Build a preview result-sheet export model from a computed ResultRun.
     *
     * @return array<string, mixed>
     */
    public function fromResultRun(ResultRun $run): array
    {
        $run->loadMissing([
            'batch',
            'semester',
            'program',
            'assessmentScheme',
            'studentSemesterResults.student',
            'studentSemesterResults.enrollment.program',
        ]);
        $settings = InstituteSetting::current();

        $rawSubjects = [];
        $first = $run->studentSemesterResults->first();
        if ($first !== null) {
            foreach ($first->subject_results as $sr) {
                $rawSubjects[] = [
                    'subject_code' => $sr['subject_code'] ?? '',
                    'subject_name' => $sr['subject_name'] ?? '',
                    'groups' => array_keys($sr['group_totals'] ?? []),
                ];
            }
        }

        $rawStudents = [];
        $failList = [];
        $enaList = [];
        foreach ($run->studentSemesterResults as $res) {
            $entry = [
                'student_code' => $res->student->student_code,
                'student_name' => $res->student->name,
                'program_code' => $res->enrollment->program->code,
                'subject_results' => $res->subject_results,
                'grand_total' => $res->grand_total,
                'average' => $res->average,
                'grade' => $res->grade,
                'status_code' => $res->status_code ?? ($res->passed ? 'PASS' : 'FAIL'),
                'reasons' => $res->reasons ?? [],
            ];
            $rawStudents[] = $entry;

            if ($entry['status_code'] === 'FAIL') {
                $failList[] = $entry;
            } elseif ($entry['status_code'] === 'ENA') {
                $enaList[] = $entry;
            }
        }

        $gradeLegendRaw = $run->assessmentScheme?->definition['overall_rules']['grade_bands']
            ?? $run->assessmentScheme?->definition['grade_bands']
            ?? [];
        $specialStatuses = array_map('strval', array_keys($run->assessmentScheme?->definition['special_statuses'] ?? []));

        $batchLabel = $run->batch->label;
        $semesterName = $run->semester->name;
        $programCode = $run->program_id !== null ? $run->program->code : 'ALL';
        $typeLabel = $run->assessment_type->label();

        return $this->normalizePayload(
            title: "Result Preview - {$batchLabel} ({$semesterName} {$typeLabel})",
            instituteName: $settings->institute_name,
            subtitle: "{$semesterName} ({$typeLabel}) — Result Sheet Preview (Run #{$run->id})",
            metaLine: "Batch: {$batchLabel} | Program: {$programCode} | Status: {$run->status->label()}",
            rawSubjects: $rawSubjects,
            rawStudents: $rawStudents,
            summaryStats: $run->summary_stats ?? [],
            gradeLegendRaw: $gradeLegendRaw,
            specialStatuses: $specialStatuses,
            failList: $failList,
            enaList: $enaList,
            signatures: ['Course Coordinator', 'Deputy Academic Director', 'Executive Director'],
        );
    }

    /**
     * @param  list<array<string, mixed>>  $rawSubjects
     * @param  list<array<string, mixed>>  $rawStudents
     * @param  array<string, mixed>  $summaryStats
     * @param  list<array<string, mixed>>  $gradeLegendRaw
     * @param  list<string>  $specialStatuses
     * @param  list<array<string, mixed>>  $failList
     * @param  list<array<string, mixed>>  $enaList
     * @param  list<string>  $signatures
     * @return array<string, mixed>
     */
    private function normalizePayload(
        string $title,
        string $instituteName,
        string $subtitle,
        string $metaLine,
        array $rawSubjects,
        array $rawStudents,
        array $summaryStats,
        array $gradeLegendRaw,
        array $specialStatuses,
        array $failList,
        array $enaList,
        array $signatures,
    ): array {
        $subjects = [];
        foreach ($rawSubjects as $subj) {
            $groupKeys = array_values(array_map('strval', $subj['groups'] ?? []));
            $groupLabels = [];
            foreach ($groupKeys as $gk) {
                $groupLabels[$gk] = strtoupper($gk);
            }
            $subjects[] = [
                'subject_code' => (string) ($subj['subject_code'] ?? ''),
                'subject_name' => (string) ($subj['subject_name'] ?? ''),
                'group_keys' => $groupKeys,
                'group_labels' => $groupLabels,
            ];
        }

        $students = [];
        foreach ($rawStudents as $stu) {
            $subjCells = [];
            foreach (($stu['subject_results'] ?? []) as $idx => $sr) {
                $groupStrings = [];
                $groupKeys = $subjects[$idx]['group_keys'] ?? array_keys($sr['group_totals'] ?? []);
                foreach ($groupKeys as $gk) {
                    $g = $sr['group_totals'][$gk] ?? null;
                    $val = is_array($g) ? ($g['scaled'] ?? $g['raw'] ?? '') : '';
                    $groupStrings[$gk] = is_numeric($val) ? $this->fmt((float) $val) : (string) $val;
                }
                $subjCells[] = [
                    'groups' => $groupStrings,
                    'total' => isset($sr['total']) ? $this->fmt((float) $sr['total']) : '',
                    'grade' => (string) ($sr['grade'] ?? ''),
                ];
            }

            $students[] = [
                'student_code' => (string) ($stu['student_code'] ?? ''),
                'student_name' => (string) ($stu['student_name'] ?? ''),
                'program_code' => (string) ($stu['program_code'] ?? ''),
                'subjects' => $subjCells,
                'grand_total' => $this->fmt((float) ($stu['grand_total'] ?? 0)),
                'average' => number_format((float) ($stu['average'] ?? 0), 2, '.', ''),
                'grade' => (string) ($stu['grade'] ?? ''),
                'status_code' => (string) ($stu['status_code'] ?? ''),
                'reasons' => array_values(array_map('strval', $stu['reasons'] ?? [])),
            ];
        }

        $legend = [];
        $prevUpper = null;
        foreach ($gradeLegendRaw as $band) {
            $grade = (string) ($band['grade'] ?? '');
            $min = (float) ($band['min'] ?? 0);
            if ($prevUpper === null) {
                $range = $this->fmt($min).'+';
            } else {
                $range = $this->fmt($min).' - '.$this->fmt($prevUpper - 1);
            }
            $legend[] = ['label' => $grade, 'range' => $range];
            $prevUpper = $min;
        }
        foreach ($specialStatuses as $st) {
            $legend[] = ['label' => (string) $st, 'range' => 'Special Status'];
        }

        return [
            'title' => $title,
            'institute_name' => $instituteName,
            'subtitle' => $subtitle,
            'meta_line' => $metaLine,
            'subjects' => $subjects,
            'students' => $students,
            'summary_stats' => $summaryStats,
            'grade_legend' => $legend,
            'fail_list' => $failList,
            'ena_list' => $enaList,
            'signatures' => $signatures,
        ];
    }

    private function fmt(float $value): string
    {
        if (abs($value - round($value)) < 0.0001) {
            return (string) ((int) round($value));
        }

        return rtrim(rtrim(number_format($value, 2, '.', ''), '0'), '.');
    }
}
