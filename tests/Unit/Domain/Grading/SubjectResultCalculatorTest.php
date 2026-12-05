<?php

use App\Domain\Grading\SubjectResultCalculator;
use App\Models\AssessmentScheme;
use Database\Seeders\AssessmentSchemeSeeder;

function seededSchemes(): array
{
    $seeder = new class extends AssessmentSchemeSeeder
    {
        public function definitions(): array
        {
            $ref = new ReflectionMethod(AssessmentSchemeSeeder::class, 'legacy2019Definition');
            $legacy = $ref->invoke($this);

            $ref2026 = new ReflectionMethod(AssessmentSchemeSeeder::class, 'scheme2026Definition');
            $scheme2026 = $ref2026->invoke($this);

            $refMid = new ReflectionMethod(AssessmentSchemeSeeder::class, 'scheme2026MidTermDefinition');
            $mid2026 = $refMid->invoke($this);

            $legacyModel = new AssessmentScheme([
                'code' => 'legacy-2019',
                'version' => 1,
                'name' => 'Legacy 2019',
                'definition' => $legacy,
            ]);

            return [
                'legacy' => $legacyModel,
                'bootstrap_25_75' => $legacyModel->variant('bootstrap-25-75'),
                'java_android' => $legacyModel->variant('java-android'),
                'project' => $legacyModel->variant('project'),
                '2026' => new AssessmentScheme([
                    'code' => '2026-component',
                    'version' => 1,
                    'name' => '2026',
                    'definition' => $scheme2026,
                ]),
                '2026_mid' => new AssessmentScheme([
                    'code' => '2026-mid-term',
                    'version' => 1,
                    'name' => '2026 Mid',
                    'definition' => $mid2026,
                ]),
            ];
        }
    };

    return $seeder->definitions();
}

describe('SubjectResultCalculator', function () {
    it('replicates legacy-2019 multi-step rounding explicitly', function () {
        $schemes = seededSchemes();
        $calculator = new SubjectResultCalculator;

        // Attendance 9 + Viva 9 = 18/20 -> 90% -> 90*0.35 = 31.5 -> rounded 32
        // Final 36 + Assignment 40 = 76/100 -> 76% -> 76*0.65 = 49.4 -> rounded 49
        // Total = 32 + 49 = 81 -> A
        $result = $calculator->calculate($schemes['legacy'], [
            'attendance' => 9,
            'viva' => 9,
            'final_exam' => 36,
            'assignment' => 40,
        ]);

        expect($result->passed)->toBeTrue()
            ->and($result->grade)->toBe('A')
            ->and($result->total)->toBe(81.0)
            ->and($result->reasons)->toBe([])
            ->and($result->groupTotals['cw']->rawSum)->toBe(18.0)
            ->and($result->groupTotals['cw']->percentage)->toBe(90.0)
            ->and($result->groupTotals['cw']->weightedScore)->toBe(32.0)
            ->and($result->groupTotals['cw']->stepValues)->toBe([
                'sum_components' => 18.0,
                'to_percentage' => 90.0,
                'apply_weight' => 32.0,
            ])
            ->and($result->groupTotals['se']->weightedScore)->toBe(49.0);

        $asArray = $result->toArray();
        expect($asArray)->toHaveKeys([
            'components',
            'group_totals',
            'total',
            'grade',
            'passed',
            'reasons',
            'status',
            'excluded_from_overall',
        ])
            ->and($asArray['components']['attendance']['score'])->toBe(9.0)
            ->and($asArray['group_totals']['cw']['weighted_score'])->toBe(32.0);
    });

    it('fails legacy-2019 when cw or se falls below group minimum even if total >= 40', function () {
        $schemes = seededSchemes();
        $calculator = new SubjectResultCalculator;

        // CW: 5+6=11/20 -> 55% -> 55*0.35 = 19.25 -> 19 (<20!); SE: 40+40=80 -> 52 (>=30). Total=71, must Fail!
        $lowCw = $calculator->calculate($schemes['legacy'], [
            'attendance' => 5,
            'viva' => 6,
            'final_exam' => 40,
            'assignment' => 40,
        ]);

        expect($lowCw->total)->toBe(71.0)
            ->and($lowCw->passed)->toBeFalse()
            ->and($lowCw->grade)->toBe('Fail')
            ->and($lowCw->reasons)->toContain('Coursework below minimum (19 < 20)');

        // CW: 10+10=20 -> 35; SE: 22+22=44 -> 28.6 -> 29 (<30!). Total=64, must Fail!
        $lowSe = $calculator->calculate($schemes['legacy'], [
            'attendance' => 10,
            'viva' => 10,
            'final_exam' => 22,
            'assignment' => 22,
        ]);

        expect($lowSe->total)->toBe(64.0)
            ->and($lowSe->passed)->toBeFalse()
            ->and($lowSe->grade)->toBe('Fail')
            ->and($lowSe->reasons)->toContain('Semester End below minimum (29 < 30)');
    });

    it('supports java/android CW < 15 variant and bootstrap 25/75 variant', function () {
        $schemes = seededSchemes();
        $calculator = new SubjectResultCalculator;

        // Android: 6+9=15/34 -> 44% -> 44*0.35 = 15.4 -> 15 (>=15 pass!)
        $androidPass = $calculator->calculate($schemes['java_android'], [
            'attendance' => 6,
            'viva' => 9,
            'final_exam' => 30,
            'assignment' => 30,
        ]);

        expect($androidPass->groupTotals['cw']->weightedScore)->toBe(15.0)
            ->and($androidPass->groupTotals['se']->weightedScore)->toBe(39.0)
            ->and($androidPass->total)->toBe(54.0)
            ->and($androidPass->passed)->toBeTrue()
            ->and($androidPass->grade)->toBe('C+');

        // Bootstrap 25/75: 12+10=22/22 -> 100% -> 25; SE: 42+46=88 -> 88*0.75 = 66; total = 91
        $bootstrap = $calculator->calculate($schemes['bootstrap_25_75'], [
            'attendance' => 12,
            'viva' => 10,
            'final_exam' => 42,
            'assignment' => 46,
        ]);

        expect($bootstrap->groupTotals['cw']->weightedScore)->toBe(25.0)
            ->and($bootstrap->groupTotals['se']->weightedScore)->toBe(66.0)
            ->and($bootstrap->total)->toBe(91.0)
            ->and($bootstrap->passed)->toBeTrue()
            ->and($bootstrap->grade)->toBe('A+');
    });

    it('calculates 2026-component and 2026-mid-term schemes accurately', function () {
        $schemes = seededSchemes();
        $calculator = new SubjectResultCalculator;

        $final2026 = $calculator->calculate($schemes['2026'], [
            'attendance' => 7,
            'mid' => 18,
            'viva' => 4,
            'assignment' => 7,
            'presentation' => 8,
            'quiz' => 9,
            'final_exam' => 23,
            'practical' => 14,
        ]);

        expect($final2026->total)->toBe(90.0)
            ->and($final2026->passed)->toBeTrue()
            ->and($final2026->grade)->toBe('A+');

        $midPass = $calculator->calculate($schemes['2026_mid'], ['mid' => 16]);
        $midAbsent = $calculator->calculate($schemes['2026_mid'], ['mid' => 'A']);

        expect($midPass->total)->toBe(16.0)
            ->and($midPass->passed)->toBeTrue()
            ->and($midPass->grade)->toBe('A')
            ->and($midAbsent->total)->toBe(0.0)
            ->and($midAbsent->passed)->toBeFalse()
            ->and($midAbsent->grade)->toBe('Fail')
            ->and($midAbsent->components['mid']->status)->toBe('A')
            ->and($midAbsent->components['mid']->isSpecialStatus)->toBeTrue()
            ->and($midAbsent->reasons)->toContain('Absent in Mid Term');
    });

    it('handles special statuses A, ENA, ANS, DO, BT both at component and subject level', function () {
        $schemes = seededSchemes();
        $calculator = new SubjectResultCalculator;

        // ENA keeps CW (10+9 -> 95% -> 33) while zeroing SE components and forcing fail
        $ena = $calculator->calculate($schemes['legacy'], [
            'attendance' => 10,
            'viva' => 9,
            'final_exam' => 40,
            'assignment' => 40,
            'status' => 'ENA',
        ]);

        expect($ena->total)->toBe(33.0)
            ->and($ena->passed)->toBeFalse()
            ->and($ena->grade)->toBe('Fail')
            ->and($ena->status)->toBe('ENA')
            ->and($ena->excludedFromOverall)->toBeFalse()
            ->and($ena->reasons)->toContain('Exam not attended (ENA)');

        // ANS in assignment cell scores 0 for assignment while letting total/pass rules decide
        $ans = $calculator->calculate($schemes['legacy'], [
            'attendance' => 10,
            'viva' => 10,
            'final_exam' => 48,
            'assignment' => 'ANS',
        ]);

        expect($ans->components['assignment']->score)->toBe(0.0)
            ->and($ans->components['assignment']->status)->toBe('ANS')
            ->and($ans->groupTotals['se']->weightedScore)->toBe(31.0)
            ->and($ans->total)->toBe(66.0)
            ->and($ans->passed)->toBeTrue()
            ->and($ans->grade)->toBe('B')
            ->and($ans->reasons)->toContain('Assignment not submitted (ANS)');

        // DO zeroes all components and fails
        $do = $calculator->calculate($schemes['legacy'], [
            'attendance' => 10,
            'viva' => 10,
            'final_exam' => 50,
            'assignment' => 50,
            'status' => 'DO',
        ]);

        expect($do->total)->toBe(0.0)
            ->and($do->passed)->toBeFalse()
            ->and($do->grade)->toBe('Fail')
            ->and($do->excludedFromOverall)->toBeFalse()
            ->and($do->reasons)->toContain('Dropped out (DO)');

        // BT zeroes all components, fails, and marks excludedFromOverall = true
        $bt = $calculator->calculate($schemes['legacy'], [
            'attendance' => 10,
            'viva' => 10,
            'status' => 'bt',
        ]);

        expect($bt->total)->toBe(0.0)
            ->and($bt->passed)->toBeFalse()
            ->and($bt->excludedFromOverall)->toBeTrue()
            ->and($bt->status)->toBe('BT')
            ->and($bt->reasons)->toContain('Batch transferred (BT)');
    });

    it('handles custom array schemes with min_per_component, zero_groups, standalone round, and fail_grade bands', function () {
        $calculator = new SubjectResultCalculator;

        $customScheme = [
            'status_key' => 'status',
            'default_missing_to_zero' => true,
            'grade_on' => 'total',
            'fail_grade' => 'F',
            'components' => [
                'theory' => ['key' => 'theory', 'label' => 'Theory', 'max' => 50, 'group' => 'core'],
                'lab' => ['key' => 'lab', 'label' => 'Lab', 'max' => 50, 'group' => 'core'],
            ],
            'groups' => [
                'core' => [
                    'key' => 'core',
                    'label' => 'Core',
                    'weight' => 100,
                    'scale' => 100,
                    'rounding_steps' => [
                        ['operation' => 'sum_components'],
                        ['operation' => 'round', 'precision' => 0, 'mode' => 'half_up'],
                    ],
                ],
            ],
            'pass_rules' => [
                'min_per_group' => [],
                'min_per_component' => ['lab' => 20],
                'min_total' => null,
            ],
            'grade_bands' => [
                ['grade' => 'Pass', 'min' => 50],
            ],
            'special_statuses' => [
                'X' => [
                    'label' => 'Void Group',
                    'score_value' => 0,
                    'force_fail' => true,
                    'fail_grade' => 'VOID',
                    'zero_all_components' => false,
                    'zero_groups' => ['core'],
                    'zero_components' => [],
                    'exclude_from_overall' => true,
                    'reason_template' => 'Voided by :code',
                ],
            ],
        ];

        // Below component minimum
        $compFail = $calculator->calculate($customScheme, ['theory' => 45, 'lab' => 15]);
        expect($compFail->passed)->toBeFalse()
            ->and($compFail->grade)->toBe('F')
            ->and($compFail->reasons)->toContain('Lab below minimum (15 < 20)');

        // Below passing grade band (no min_total set, so grade band fallback triggers failure)
        $bandFail = $calculator->calculate($customScheme, ['theory' => 20, 'lab' => 25]);
        expect($bandFail->passed)->toBeFalse()
            ->and($bandFail->grade)->toBe('F')
            ->and($bandFail->reasons)->toContain('Total score falls in failing grade band');

        // Zero group + custom fail_grade in cell
        $cellStatus = $calculator->calculate($customScheme, ['theory' => 'X', 'lab' => 30]);
        expect($cellStatus->passed)->toBeFalse()
            ->and($cellStatus->grade)->toBe('VOID')
            ->and($cellStatus->excludedFromOverall)->toBeTrue();

        // Subject-level zero_groups
        $subjStatus = $calculator->calculate($customScheme, ['theory' => 40, 'lab' => 40, 'status' => 'X']);
        expect($subjStatus->total)->toBe(0.0)
            ->and($subjStatus->grade)->toBe('VOID')
            ->and($subjStatus->reasons)->toContain('Voided by X');
    });

    it('handles zero max_sum/scale gracefully and validates invalid inputs and scheme definitions', function () {
        $schemes = seededSchemes();
        $calculator = new SubjectResultCalculator;

        expect(fn () => $calculator->calculate($schemes['legacy'], ['attendance' => -1]))
            ->toThrow(InvalidArgumentException::class, 'must be between 0 and');

        expect(fn () => $calculator->calculate($schemes['legacy'], ['attendance' => 11]))
            ->toThrow(InvalidArgumentException::class, 'must be between 0 and');

        expect(fn () => $calculator->calculate($schemes['legacy'], ['attendance' => false]))
            ->toThrow(InvalidArgumentException::class, 'Invalid mark value for component [attendance].');

        expect(fn () => $calculator->calculate($schemes['legacy'], ['attendance' => 'UNKNOWN']))
            ->toThrow(InvalidArgumentException::class, 'Unknown assessment status code [UNKNOWN].');

        expect(fn () => $calculator->calculate($schemes['legacy'], ['status' => 'BAD']))
            ->toThrow(InvalidArgumentException::class, 'Unknown assessment status code [BAD].');

        expect(fn () => $calculator->calculate([], []))
            ->toThrow(InvalidArgumentException::class, 'Scheme definition missing required section [components].');

        $missingFailGrade = $schemes['legacy']->withOverrides(['fail_grade' => '']);
        expect(fn () => $calculator->calculate($missingFailGrade, []))
            ->toThrow(InvalidArgumentException::class, 'must declare [fail_grade]');

        $strictMissing = $schemes['legacy']->withOverrides(['default_missing_to_zero' => false]);
        expect(fn () => $calculator->calculate($strictMissing, ['attendance' => 5]))
            ->toThrow(InvalidArgumentException::class, 'Missing mark for component [viva].');

        $badGroupPass = $schemes['legacy']->withOverrides([
            'pass_rules' => ['min_per_group' => ['nonexistent' => 10]],
        ]);
        expect(fn () => $calculator->calculate($badGroupPass, []))
            ->toThrow(InvalidArgumentException::class, 'unknown group [nonexistent]');

        $badCompPass = $schemes['legacy']->withOverrides([
            'pass_rules' => ['min_per_component' => ['nonexistent' => 10]],
        ]);
        expect(fn () => $calculator->calculate($badCompPass, []))
            ->toThrow(InvalidArgumentException::class, 'unknown component [nonexistent]');

        $badStep = $schemes['legacy']->withOverrides([
            'groups' => ['cw' => ['rounding_steps' => [['operation' => 'magic']]]],
        ]);
        expect(fn () => $calculator->calculate($badStep, []))
            ->toThrow(InvalidArgumentException::class, 'Unsupported rounding step operation [magic].');

        $zeroGuardScheme = [
            'fail_grade' => 'Fail',
            'components' => ['c' => ['key' => 'c', 'label' => 'C', 'max' => 0, 'group' => 'g']],
            'groups' => [
                'g' => [
                    'key' => 'g',
                    'label' => 'G',
                    'weight' => 0,
                    'scale' => 0,
                    'rounding_steps' => [
                        ['operation' => 'to_percentage'],
                        ['operation' => 'apply_weight'],
                    ],
                ],
            ],
            'pass_rules' => ['min_per_group' => []],
            'grade_bands' => [['grade' => 'P', 'min' => 1]],
        ];
        $zeroRes = $calculator->calculate($zeroGuardScheme, ['c' => 0]);
        expect($zeroRes->total)->toBe(0.0)->and($zeroRes->passed)->toBeFalse();
    });

    it('rejects unknown model variant keys', function () {
        $schemes = seededSchemes();

        expect(fn () => $schemes['legacy']->variant('nonexistent'))
            ->toThrow(InvalidArgumentException::class, 'Unknown assessment scheme variant [nonexistent]');
    });
});
