<?php

namespace Database\Factories;

use App\Models\AssessmentScheme;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AssessmentScheme>
 */
class AssessmentSchemeFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $code = 'scheme-'.fake()->unique()->slug(2);

        return [
            'code' => $code,
            'version' => 1,
            'name' => fake()->words(3, true),
            'description' => fake()->sentence(),
            'is_active' => true,
            'definition' => [
                'status_key' => 'status',
                'default_missing_to_zero' => true,
                'grade_on' => 'total',
                'fail_grade' => 'Fail',
                'components' => [
                    'coursework' => [
                        'key' => 'coursework',
                        'label' => 'Coursework',
                        'max' => 40,
                        'group' => 'all',
                    ],
                    'final_exam' => [
                        'key' => 'final_exam',
                        'label' => 'Final Exam',
                        'max' => 60,
                        'group' => 'all',
                    ],
                ],
                'groups' => [
                    'all' => [
                        'key' => 'all',
                        'label' => 'All Components',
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
                'special_statuses' => [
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
                ],
                'overall_rules' => [
                    'method' => 'average',
                    'subject_max' => 100,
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
            ],
        ];
    }
}
