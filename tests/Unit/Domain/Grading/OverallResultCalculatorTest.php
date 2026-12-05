<?php

use App\Domain\Grading\Data\SubjectResult;
use App\Domain\Grading\OverallResultCalculator;
use App\Models\AssessmentScheme;
use Database\Seeders\AssessmentSchemeSeeder;

function legacySchemeForOverall(): AssessmentScheme
{
    $seeder = new class extends AssessmentSchemeSeeder
    {
        public function makeLegacy(): AssessmentScheme
        {
            $ref = new ReflectionMethod(AssessmentSchemeSeeder::class, 'legacy2019Definition');

            return new AssessmentScheme([
                'code' => 'legacy-2019',
                'version' => 1,
                'name' => 'Legacy 2019',
                'definition' => $ref->invoke($this),
            ]);
        }
    };

    return $seeder->makeLegacy();
}

describe('OverallResultCalculator', function () {
    it('computes grand total, average, and configurable A+ cutoff (89.5 vs 90)', function () {
        $scheme895 = legacySchemeForOverall();
        $calculator = new OverallResultCalculator;

        $subjects = [
            new SubjectResult([], [], 90.0, 'A+', true, []),
            new SubjectResult([], [], 89.0, 'A', true, []),
        ];

        $res895 = $calculator->calculate($scheme895, $subjects);
        expect($res895->grandTotal)->toBe(179.0)
            ->and($res895->maxTotal)->toBe(200.0)
            ->and($res895->average)->toBe(89.5)
            ->and($res895->subjectCount)->toBe(2)
            ->and($res895->excludedCount)->toBe(0)
            ->and($res895->grade)->toBe('A+')
            ->and($res895->passed)->toBeTrue()
            ->and($res895->toArray()['grade'])->toBe('A+');

        // Reconfigure cutoff to 90.0 via scheme JSON override
        $scheme90 = $scheme895->withOverrides([
            'overall_rules' => ['aplus_cutoff' => 90],
        ]);
        $res90 = $calculator->calculate($scheme90, $subjects);
        expect($res90->grade)->toBe('A')
            ->and($res90->passed)->toBeTrue();
    });

    it('forces FAIL when any subject fails and can be toggled off by config', function () {
        $scheme = legacySchemeForOverall();
        $calculator = new OverallResultCalculator;

        $subjects = [
            ['total' => 95, 'passed' => true, 'reasons' => []],
            ['total' => 35, 'passed' => false, 'status' => 'ENA', 'reasons' => ['Exam not attended (ENA)']],
        ];

        $failed = $calculator->calculate($scheme, $subjects);
        expect($failed->grandTotal)->toBe(130.0)
            ->and($failed->average)->toBe(65.0)
            ->and($failed->grade)->toBe('FAIL')
            ->and($failed->passed)->toBeFalse()
            ->and($failed->reasons)->toContain('Failed 1 subject(s)');

        // Disable any_fail_forces_fail in scheme config
        $lenientScheme = $scheme->withOverrides([
            'overall_rules' => ['any_fail_forces_fail' => false],
        ]);
        $lenient = $calculator->calculate($lenientScheme, $subjects);
        expect($lenient->grade)->toBe('B')
            ->and($lenient->passed)->toBeTrue();
    });

    it('excludes BT subjects and handles all-excluded, rounding, and falling-below-band cases', function () {
        $scheme = legacySchemeForOverall();
        $calculator = new OverallResultCalculator;

        $withBt = $calculator->calculate($scheme, [
            new SubjectResult([], [], 92.0, 'A+', true, []),
            new SubjectResult([], [], 0.0, 'Fail', false, ['Batch transferred (BT)'], 'BT', true),
        ]);

        expect($withBt->grandTotal)->toBe(92.0)
            ->and($withBt->subjectCount)->toBe(1)
            ->and($withBt->excludedCount)->toBe(1)
            ->and($withBt->average)->toBe(92.0)
            ->and($withBt->grade)->toBe('A+')
            ->and($withBt->passed)->toBeTrue()
            ->and($withBt->reasons)->toContain('Subject #1 excluded (BT)');

        $allExcluded = $calculator->calculate($scheme, [
            ['total' => 0, 'passed' => false, 'status' => 'BT', 'excluded_from_overall' => true],
        ]);
        expect($allExcluded->subjectCount)->toBe(0)
            ->and($allExcluded->excludedCount)->toBe(1)
            ->and($allExcluded->passed)->toBeFalse()
            ->and($allExcluded->grade)->toBe('Fail')
            ->and($allExcluded->reasons)->toContain('No gradable subjects remaining');

        $roundedScheme = $scheme->withOverrides([
            'overall_rules' => [
                'any_fail_forces_fail' => false,
                'rounding' => ['precision' => 0, 'mode' => 'half_up'],
            ],
        ]);
        $lowAvg = $calculator->calculate($roundedScheme, [
            ['total' => 30.4, 'passed' => true],
        ]);
        expect($lowAvg->average)->toBe(30.0)
            ->and($lowAvg->passed)->toBeFalse()
            ->and($lowAvg->grade)->toBe('Fail')
            ->and($lowAvg->reasons)->toContain('Overall average falls below passing grade band');
    });

    it('validates empty subject list and malformed overall rules or inputs', function () {
        $scheme = legacySchemeForOverall();
        $calculator = new OverallResultCalculator;

        expect(fn () => $calculator->calculate($scheme, []))
            ->toThrow(InvalidArgumentException::class, 'At least one subject result is required');

        expect(fn () => $calculator->calculate(['definition' => []], [['total' => 50, 'passed' => true]]))
            ->toThrow(InvalidArgumentException::class, 'missing required section [overall_rules]');

        expect(fn () => $calculator->calculate(
            $scheme->withOverrides(['overall_rules' => ['method' => 'gpa']]),
            [['total' => 50, 'passed' => true]],
        ))->toThrow(InvalidArgumentException::class, 'Unsupported overall aggregation method [gpa].');

        expect(fn () => $calculator->calculate(
            $scheme->withOverrides(['overall_rules' => ['subject_max' => 0]]),
            [['total' => 50, 'passed' => true]],
        ))->toThrow(InvalidArgumentException::class, 'positive [subject_max] and [scale]');

        expect(fn () => $calculator->calculate(
            $scheme->withOverrides(['overall_rules' => ['any_fail_grade' => '']]),
            [['total' => 50, 'passed' => true]],
        ))->toThrow(InvalidArgumentException::class, 'must declare [any_fail_grade] and [fail_grade]');

        expect(fn () => $calculator->calculate(
            ['overall_rules' => [
                'method' => 'average',
                'subject_max' => 100,
                'scale' => 100,
                'any_fail_grade' => 'FAIL',
                'fail_grade' => 'Fail',
                'grade_bands' => [],
            ]],
            [['total' => 50, 'passed' => true]],
        ))->toThrow(InvalidArgumentException::class, 'must declare [grade_bands]');

        expect(fn () => $calculator->calculate($scheme, [['total' => 50]]))
            ->toThrow(InvalidArgumentException::class, 'must contain [total] and [passed]');
    });
});
