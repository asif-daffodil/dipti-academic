<?php

use App\Domain\Grading\GradeBandResolver;
use App\Domain\Grading\RoundingHelper;

describe('RoundingHelper', function () {
    it('supports all rounding modes with precision', function () {
        $helper = new RoundingHelper;

        expect($helper->round(31.5, 0, 'none'))->toBe(31.5)
            ->and($helper->round(31.5, 0, 'half_up'))->toBe(32.0)
            ->and($helper->round(31.5, 0, 'half_down'))->toBe(31.0)
            ->and($helper->round(31.5, 0, 'half_even'))->toBe(32.0)
            ->and($helper->round(32.5, 0, 'half_even'))->toBe(32.0)
            ->and($helper->round(31.12, 1, 'ceil'))->toBe(31.2)
            ->and($helper->round(31.19, 1, 'floor'))->toBe(31.1);
    });

    it('rejects unsupported rounding modes', function () {
        $helper = new RoundingHelper;

        expect(fn () => $helper->round(10.5, 0, 'bankers'))
            ->toThrow(InvalidArgumentException::class, 'Unsupported rounding mode [bankers].');
    });
});

describe('GradeBandResolver', function () {
    it('resolves bands in descending threshold order regardless of input ordering', function () {
        $resolver = new GradeBandResolver;

        $unsortedBands = [
            ['grade' => 'C', 'min' => 40],
            ['grade' => 'A+', 'min' => 90],
            ['grade' => 'B', 'min' => 60],
            ['grade' => 'A', 'min' => 80],
            ['grade' => 'C+', 'min' => 50],
            ['grade' => 'B+', 'min' => 70],
        ];

        expect($resolver->resolve($unsortedBands, 95, 'Fail'))->toBe('A+')
            ->and($resolver->resolve($unsortedBands, 90, 'Fail'))->toBe('A+')
            ->and($resolver->resolve($unsortedBands, 89.9, 'Fail'))->toBe('A')
            ->and($resolver->resolve($unsortedBands, 70, 'Fail'))->toBe('B+')
            ->and($resolver->resolve($unsortedBands, 60, 'Fail'))->toBe('B')
            ->and($resolver->resolve($unsortedBands, 50, 'Fail'))->toBe('C+')
            ->and($resolver->resolve($unsortedBands, 40, 'Fail'))->toBe('C')
            ->and($resolver->resolve($unsortedBands, 39.9, 'Fail'))->toBe('Fail');
    });
});
