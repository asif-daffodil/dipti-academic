<?php

use App\Domain\Attendance\AttendanceMarksCalculator;
use App\Domain\Grading\RoundingHelper;
use App\Domain\Offerings\OfferingRosterResolver;
use App\Enums\AttendanceStatus;

function makeAttendanceCalculator(): AttendanceMarksCalculator
{
    return new AttendanceMarksCalculator(new RoundingHelper, new OfferingRosterResolver);
}

test('default credit ratio calculates attended / held x component max with explicit rounding', function () {
    $calc = makeAttendanceCalculator();

    // 15 attended out of 18 held credits on component max 7 -> (15/18)*7 = 5.8333... -> 6
    $res = $calc->calculateScore(15.0, 18.0, 7.0);
    expect($res['score'])->toBe(6.0)
        ->and($res['percentage'])->toBe(83.33)
        ->and($res['raw_score'])->toBe(5.8333)
        ->and($res['effective_denominator'])->toBe(18.0);

    // Fractional credit from sheets (8.25 / 18 * 7 = 3.2083... -> 3)
    $frac = $calc->calculateScore(8.25, 18.0, 7.0, ['round_mode' => 'half_up', 'round_precision' => 0]);
    expect($frac['score'])->toBe(3.0);

    // Double credit (e.g., 2 credits per class: 26 sessions = 52 held, attended 40, max 10 -> 40/52*10 = 7.6923 -> 8)
    $double = $calc->calculateScore(40.0, 52.0, 10.0, ['round_mode' => 'half_up', 'round_precision' => 0]);
    expect($double['score'])->toBe(8.0);
});

test('attendance calculator honors configurable rounding modes, precisions, and fixed target formula', function () {
    $calc = makeAttendanceCalculator();

    // 10 / 18 * 7 = 3.8888...
    expect($calc->calculateScore(10.0, 18.0, 7.0, ['round_mode' => 'floor', 'round_precision' => 0])['score'])->toBe(3.0)
        ->and($calc->calculateScore(10.0, 18.0, 7.0, ['round_mode' => 'ceil', 'round_precision' => 0])['score'])->toBe(4.0)
        ->and($calc->calculateScore(10.0, 18.0, 7.0, ['round_mode' => 'half_up', 'round_precision' => 2])['score'])->toBe(3.89);

    // Fixed target credit formula (e.g., 20 attended against 40 planned credits regardless of held = 20)
    $fixedTarget = $calc->calculateScore(20.0, 20.0, 10.0, [
        'formula' => 'fixed_target_credit',
        'target_held_credit' => 40.0,
        'round_mode' => 'half_up',
        'round_precision' => 1,
    ]);
    expect($fixedTarget['effective_denominator'])->toBe(40.0)
        ->and($fixedTarget['percentage'])->toBe(50.0)
        ->and($fixedTarget['score'])->toBe(5.0);
});

test('attendance calculator handles zero held credit and bounds over-credit safely to component max', function () {
    $calc = makeAttendanceCalculator();

    $zeroHeld = $calc->calculateScore(0.0, 0.0, 7.0);
    expect($zeroHeld['score'])->toBe(0.0)
        ->and($zeroHeld['percentage'])->toBe(0.0);

    $bounded = $calc->calculateScore(25.0, 20.0, 7.0);
    expect($bounded['score'])->toBe(7.0);
});

test('default credits per attendance status respect configurable late and excused credit factors', function () {
    $calc = makeAttendanceCalculator();

    expect($calc->defaultCreditForStatus(AttendanceStatus::Present, 2.0))->toBe(2.0)
        ->and($calc->defaultCreditForStatus(AttendanceStatus::Absent, 2.0))->toBe(0.0)
        ->and($calc->defaultCreditForStatus(AttendanceStatus::Late, 2.0, ['late_credit_factor' => 0.5]))->toBe(1.0)
        ->and($calc->defaultCreditForStatus(AttendanceStatus::Excused, 2.0, ['excused_credit_factor' => 0.75]))->toBe(1.5);
});
