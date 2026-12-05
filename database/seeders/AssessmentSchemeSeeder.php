<?php

namespace Database\Seeders;

use App\Models\AssessmentScheme;
use Illuminate\Database\Seeder;

class AssessmentSchemeSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $legacyBase = $this->legacy2019Definition();

        $schemes = [
            [
                'code' => 'legacy-2019',
                'version' => 1,
                'name' => 'Legacy 2019 (CW 35% / SE 65%)',
                'description' => 'DIPTI 2019 weighted scheme: CW rounded percentage scaled to 35, SE scaled to 65, CW>=20, SE>=30, overall A+>=89.5.',
                'is_active' => true,
                'definition' => $legacyBase,
            ],
            [
                'code' => 'legacy-2019-bootstrap-25-75',
                'version' => 1,
                'name' => 'Legacy 2019 — Bootstrap (CW 25% / SE 75%)',
                'description' => 'Legacy 2019 variant with Bootstrap 25% CW / 75% SE weights.',
                'is_active' => true,
                'definition' => $this->mergeVariant($legacyBase, 'bootstrap-25-75'),
            ],
            [
                'code' => 'legacy-2019-java-android',
                'version' => 1,
                'name' => 'Legacy 2019 — Java / Android (CW < 15)',
                'description' => 'Legacy 2019 variant for Java/Android with CW pass threshold 15 (Attendance 14 + Viva 20 = 34).',
                'is_active' => true,
                'definition' => $this->mergeVariant($legacyBase, 'java-android'),
            ],
            [
                'code' => 'legacy-2019-project',
                'version' => 1,
                'name' => 'Legacy 2019 — Practical Project (100%)',
                'description' => 'Legacy 2019 single-score practical project variant (total out of 100, pass >= 40).',
                'is_active' => true,
                'definition' => $this->mergeVariant($legacyBase, 'project'),
            ],
            [
                'code' => '2026-component',
                'version' => 1,
                'name' => '2026 8-Component Scheme (100 Marks)',
                'description' => 'DIPTI 2026 8-component assessment scheme: Attendance 7, Mid 20, Viva 5, Assignment 8, Presentation 10, Quiz 10, Final 25, Practical 15 = 100; pass 40.',
                'is_active' => true,
                'definition' => $this->scheme2026Definition(),
            ],
            [
                'code' => '2026-mid-term',
                'version' => 1,
                'name' => '2026 Mid-Term Only (20 Marks)',
                'description' => 'DIPTI 2026 mid-term tabulation carrying only Mid Term (max 20, pass 40%).',
                'is_active' => true,
                'definition' => $this->scheme2026MidTermDefinition(),
            ],
        ];

        foreach ($schemes as $schemeData) {
            AssessmentScheme::query()->updateOrCreate(
                [
                    'code' => $schemeData['code'],
                    'version' => $schemeData['version'],
                ],
                [
                    'name' => $schemeData['name'],
                    'description' => $schemeData['description'],
                    'is_active' => $schemeData['is_active'],
                    'definition' => $schemeData['definition'],
                ],
            );
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function legacy2019Definition(): array
    {
        $gradeBands = [
            ['grade' => 'A+', 'min' => 90],
            ['grade' => 'A', 'min' => 80],
            ['grade' => 'B+', 'min' => 70],
            ['grade' => 'B', 'min' => 60],
            ['grade' => 'C+', 'min' => 50],
            ['grade' => 'C', 'min' => 40],
        ];

        $specialStatuses = $this->commonSpecialStatuses(['final_exam', 'assignment'], 'assignment');

        return [
            'status_key' => 'status',
            'default_missing_to_zero' => true,
            'grade_on' => 'total',
            'fail_grade' => 'Fail',
            'components' => [
                'attendance' => [
                    'key' => 'attendance',
                    'label' => 'Attendance',
                    'max' => 10,
                    'group' => 'cw',
                ],
                'viva' => [
                    'key' => 'viva',
                    'label' => 'Viva Voce',
                    'max' => 10,
                    'group' => 'cw',
                ],
                'final_exam' => [
                    'key' => 'final_exam',
                    'label' => 'Final Exam',
                    'max' => 50,
                    'group' => 'se',
                ],
                'assignment' => [
                    'key' => 'assignment',
                    'label' => 'Assignment',
                    'max' => 50,
                    'group' => 'se',
                ],
            ],
            'groups' => [
                'cw' => [
                    'key' => 'cw',
                    'label' => 'Coursework',
                    'weight' => 35,
                    'scale' => 100,
                    'rounding_steps' => [
                        ['operation' => 'sum_components'],
                        ['operation' => 'to_percentage', 'precision' => 0, 'mode' => 'half_up'],
                        ['operation' => 'apply_weight', 'precision' => 0, 'mode' => 'half_up'],
                    ],
                ],
                'se' => [
                    'key' => 'se',
                    'label' => 'Semester End',
                    'weight' => 65,
                    'scale' => 100,
                    'rounding_steps' => [
                        ['operation' => 'sum_components'],
                        ['operation' => 'to_percentage', 'precision' => 0, 'mode' => 'half_up'],
                        ['operation' => 'apply_weight', 'precision' => 0, 'mode' => 'half_up'],
                    ],
                ],
            ],
            'total_rounding' => [
                'precision' => 0,
                'mode' => 'half_up',
            ],
            'pass_rules' => [
                'min_per_group' => [
                    'cw' => 20,
                    'se' => 30,
                ],
                'min_per_component' => [],
                'min_total' => 40,
            ],
            'grade_bands' => $gradeBands,
            'special_statuses' => $specialStatuses,
            'overall_rules' => [
                'method' => 'average',
                'subject_max' => 100,
                'scale' => 100,
                'any_fail_forces_fail' => true,
                'any_fail_grade' => 'FAIL',
                'fail_grade' => 'Fail',
                'exclude_statuses' => ['BT'],
                'aplus_grade' => 'A+',
                'aplus_cutoff' => 89.5,
                'rounding' => null,
                'grade_bands' => [
                    ['grade' => 'A+', 'min' => 89.5],
                    ['grade' => 'A', 'min' => 80],
                    ['grade' => 'B+', 'min' => 70],
                    ['grade' => 'B', 'min' => 60],
                    ['grade' => 'C+', 'min' => 50],
                    ['grade' => 'C', 'min' => 40],
                ],
            ],
            'variants' => [
                'bootstrap-25-75' => [
                    'components' => [
                        'attendance' => ['max' => 12],
                    ],
                    'groups' => [
                        'cw' => ['weight' => 25],
                        'se' => ['weight' => 75],
                    ],
                ],
                'bootstrap-35-65' => [
                    'components' => [
                        'attendance' => ['max' => 12],
                    ],
                ],
                'java-android' => [
                    'components' => [
                        'attendance' => ['max' => 14],
                        'viva' => ['max' => 20],
                    ],
                    'pass_rules' => [
                        'min_per_group' => [
                            'cw' => 15,
                        ],
                    ],
                ],
                'java' => [
                    'components' => [
                        'attendance' => ['max' => 34],
                        'viva' => ['max' => 20],
                        'assignment' => ['label' => 'Practical'],
                    ],
                    'pass_rules' => [
                        'min_per_group' => [
                            'cw' => 15,
                        ],
                    ],
                ],
                'bac' => [
                    'replace_components' => true,
                    'components' => [
                        'attendance' => ['key' => 'attendance', 'label' => 'Attendance', 'max' => 44, 'group' => 'cw'],
                        'mid' => ['key' => 'mid', 'label' => 'Mid Term', 'max' => 10, 'group' => 'cw'],
                        'viva' => ['key' => 'viva', 'label' => 'Viva Voce', 'max' => 20, 'group' => 'cw'],
                        'final_exam' => ['key' => 'final_exam', 'label' => 'Final Exam', 'max' => 50, 'group' => 'se'],
                        'assignment' => ['key' => 'assignment', 'label' => 'Practical', 'max' => 50, 'group' => 'se'],
                    ],
                ],
                'web-design' => [
                    'replace_components' => true,
                    'components' => [
                        'attendance' => ['key' => 'attendance', 'label' => 'Attendance', 'max' => 32, 'group' => 'cw'],
                        'mid' => ['key' => 'mid', 'label' => 'Mid Term', 'max' => 20, 'group' => 'cw'],
                        'viva' => ['key' => 'viva', 'label' => 'Viva Voce', 'max' => 10, 'group' => 'cw'],
                        'final_exam' => ['key' => 'final_exam', 'label' => 'Final Exam', 'max' => 50, 'group' => 'se'],
                        'assignment' => ['key' => 'assignment', 'label' => 'Assignment', 'max' => 50, 'group' => 'se'],
                    ],
                ],
                'web-dev-cms-gd' => [
                    'replace_components' => true,
                    'components' => [
                        'attendance' => ['key' => 'attendance', 'label' => 'Attendance', 'max' => 32, 'group' => 'cw'],
                        'mid' => ['key' => 'mid', 'label' => 'Mid Term', 'max' => 10, 'group' => 'cw'],
                        'viva' => ['key' => 'viva', 'label' => 'Viva Voce', 'max' => 20, 'group' => 'cw'],
                        'final_exam' => ['key' => 'final_exam', 'label' => 'Final Exam', 'max' => 50, 'group' => 'se'],
                        'assignment' => ['key' => 'assignment', 'label' => 'Practical', 'max' => 50, 'group' => 'se'],
                    ],
                ],
                'project' => [
                    'replace_components' => true,
                    'replace_groups' => true,
                    'components' => [
                        'project' => [
                            'key' => 'project',
                            'label' => 'Practical Project',
                            'max' => 100,
                            'group' => 'project',
                        ],
                    ],
                    'groups' => [
                        'project' => [
                            'key' => 'project',
                            'label' => 'Practical Project',
                            'weight' => 100,
                            'scale' => 100,
                            'rounding_steps' => [
                                ['operation' => 'sum_components', 'precision' => 0, 'mode' => 'half_up'],
                            ],
                        ],
                    ],
                    'pass_rules' => [
                        'min_per_group' => [],
                        'min_per_component' => [],
                        'min_total' => 40,
                    ],
                    'special_statuses' => $this->commonSpecialStatuses(['project'], 'project'),
                ],
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function scheme2026Definition(): array
    {
        return [
            'status_key' => 'status',
            'default_missing_to_zero' => true,
            'grade_on' => 'total',
            'fail_grade' => 'Fail',
            'components' => [
                'attendance' => ['key' => 'attendance', 'label' => 'Attendance', 'max' => 7, 'group' => 'all'],
                'mid' => ['key' => 'mid', 'label' => 'Mid Term', 'max' => 20, 'group' => 'all'],
                'viva' => ['key' => 'viva', 'label' => 'Viva', 'max' => 5, 'group' => 'all'],
                'assignment' => ['key' => 'assignment', 'label' => 'Assignment', 'max' => 8, 'group' => 'all'],
                'presentation' => ['key' => 'presentation', 'label' => 'Presentation', 'max' => 10, 'group' => 'all'],
                'quiz' => ['key' => 'quiz', 'label' => 'Quiz', 'max' => 10, 'group' => 'all'],
                'final_exam' => ['key' => 'final_exam', 'label' => 'Final Exam', 'max' => 25, 'group' => 'all'],
                'practical' => ['key' => 'practical', 'label' => 'Practical', 'max' => 15, 'group' => 'all'],
            ],
            'groups' => [
                'all' => [
                    'key' => 'all',
                    'label' => 'Assessment Components',
                    'weight' => 100,
                    'scale' => 100,
                    'rounding_steps' => [
                        ['operation' => 'sum_components', 'precision' => 0, 'mode' => 'half_up'],
                    ],
                ],
            ],
            'total_rounding' => [
                'precision' => 0,
                'mode' => 'half_up',
            ],
            'pass_rules' => [
                'min_per_group' => [],
                'min_per_component' => [],
                'min_total' => 40,
            ],
            'grade_bands' => [
                ['grade' => 'A+', 'min' => 90],
                ['grade' => 'A', 'min' => 80],
                ['grade' => 'B+', 'min' => 70],
                ['grade' => 'B', 'min' => 60],
                ['grade' => 'C+', 'min' => 50],
                ['grade' => 'C', 'min' => 40],
            ],
            'special_statuses' => $this->commonSpecialStatuses(['final_exam', 'practical'], 'assignment'),
            'overall_rules' => [
                'method' => 'average',
                'subject_max' => 100,
                'scale' => 100,
                'any_fail_forces_fail' => true,
                'any_fail_grade' => 'FAIL',
                'fail_grade' => 'Fail',
                'exclude_statuses' => ['BT'],
                'aplus_grade' => 'A+',
                'aplus_cutoff' => 89.5,
                'rounding' => null,
                'grade_bands' => [
                    ['grade' => 'A+', 'min' => 89.5],
                    ['grade' => 'A', 'min' => 80],
                    ['grade' => 'B+', 'min' => 70],
                    ['grade' => 'B', 'min' => 60],
                    ['grade' => 'C+', 'min' => 50],
                    ['grade' => 'C', 'min' => 40],
                ],
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function scheme2026MidTermDefinition(): array
    {
        return [
            'status_key' => 'status',
            'default_missing_to_zero' => true,
            'grade_on' => 'percentage',
            'scale' => 100,
            'fail_grade' => 'Fail',
            'components' => [
                'mid' => ['key' => 'mid', 'label' => 'Mid Term', 'max' => 20, 'group' => 'mid'],
            ],
            'groups' => [
                'mid' => [
                    'key' => 'mid',
                    'label' => 'Mid Term',
                    'weight' => 20,
                    'scale' => 100,
                    'rounding_steps' => [
                        ['operation' => 'sum_components', 'precision' => 0, 'mode' => 'half_up'],
                    ],
                ],
            ],
            'total_rounding' => [
                'precision' => 0,
                'mode' => 'half_up',
            ],
            'pass_rules' => [
                'min_per_group' => [],
                'min_per_component' => [],
                'min_total' => 8,
            ],
            'grade_bands' => [
                ['grade' => 'A+', 'min' => 90],
                ['grade' => 'A', 'min' => 80],
                ['grade' => 'B+', 'min' => 70],
                ['grade' => 'B', 'min' => 60],
                ['grade' => 'C+', 'min' => 50],
                ['grade' => 'C', 'min' => 40],
            ],
            'special_statuses' => $this->commonSpecialStatuses(['mid'], 'mid'),
            'overall_rules' => [
                'method' => 'average',
                'subject_max' => 20,
                'scale' => 100,
                'any_fail_forces_fail' => true,
                'any_fail_grade' => 'FAIL',
                'fail_grade' => 'Fail',
                'exclude_statuses' => ['BT'],
                'aplus_grade' => 'A+',
                'aplus_cutoff' => 90,
                'rounding' => null,
                'grade_bands' => [
                    ['grade' => 'A+', 'min' => 90],
                    ['grade' => 'A', 'min' => 80],
                    ['grade' => 'B+', 'min' => 70],
                    ['grade' => 'B', 'min' => 60],
                    ['grade' => 'C+', 'min' => 50],
                    ['grade' => 'C', 'min' => 40],
                ],
            ],
        ];
    }

    /**
     * @param  list<string>  $enaComponents
     * @return array<string, array<string, mixed>>
     */
    private function commonSpecialStatuses(array $enaComponents, string $ansComponent): array
    {
        return [
            'A' => [
                'label' => 'Absent',
                'score_value' => 0,
                'force_fail' => false,
                'zero_all_components' => false,
                'zero_groups' => [],
                'zero_components' => [],
                'exclude_from_overall' => false,
                'reason_template' => 'Absent in :component',
            ],
            'ENA' => [
                'label' => 'Exam Not Attended',
                'score_value' => 0,
                'force_fail' => true,
                'fail_grade' => 'Fail',
                'zero_all_components' => false,
                'zero_groups' => [],
                'zero_components' => $enaComponents,
                'exclude_from_overall' => false,
                'reason_template' => 'Exam not attended (ENA)',
            ],
            'ANS' => [
                'label' => 'Assignment Not Submitted',
                'score_value' => 0,
                'force_fail' => false,
                'zero_all_components' => false,
                'zero_groups' => [],
                'zero_components' => [$ansComponent],
                'exclude_from_overall' => false,
                'reason_template' => 'Assignment not submitted (ANS)',
            ],
            'DO' => [
                'label' => 'Drop Out',
                'score_value' => 0,
                'force_fail' => true,
                'fail_grade' => 'Fail',
                'zero_all_components' => true,
                'zero_groups' => [],
                'zero_components' => [],
                'exclude_from_overall' => false,
                'reason_template' => 'Dropped out (DO)',
            ],
            'BT' => [
                'label' => 'Batch Transfer',
                'score_value' => 0,
                'force_fail' => true,
                'fail_grade' => 'Fail',
                'zero_all_components' => true,
                'zero_groups' => [],
                'zero_components' => [],
                'exclude_from_overall' => true,
                'reason_template' => 'Batch transferred (BT)',
            ],
        ];
    }

    /**
     * Build standalone definition for a seeded variant by running the model helper.
     *
     * @param  array<string, mixed>  $base
     * @return array<string, mixed>
     */
    private function mergeVariant(array $base, string $variantKey): array
    {
        $scheme = new AssessmentScheme([
            'code' => 'legacy-2019',
            'version' => 1,
            'name' => 'temp',
            'definition' => $base,
        ]);

        $variantDefinition = $scheme->variant($variantKey)->definition;
        unset($variantDefinition['variants']);

        return $variantDefinition;
    }
}
