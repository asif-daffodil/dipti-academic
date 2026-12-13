<?php

use App\Support\PhoneNormalizer;
use App\Support\StudentCodeParser;

test('normalizes Bangladeshi mobile formats to 01XXXXXXXXX', function () {
    expect(PhoneNormalizer::normalize('1712345678')['normalized'])->toBe('01712345678')
        ->and(PhoneNormalizer::normalize(1712345678)['normalized'])->toBe('01712345678')
        ->and(PhoneNormalizer::normalize('+880 1812-345678')['normalized'])->toBe('01812345678')
        ->and(PhoneNormalizer::normalize('8801912345678')['normalized'])->toBe('01912345678')
        ->and(PhoneNormalizer::normalize('01612345678')['normalized'])->toBe('01612345678');
});

test('rejects invalid phone numbers with descriptive error', function () {
    $bad = PhoneNormalizer::normalize('02123456789');
    expect($bad['valid'])->toBeFalse()
        ->and($bad['normalized'])->toBeNull()
        ->and($bad['error'])->toContain('expected 01XXXXXXXXX');

    $short = PhoneNormalizer::normalize('01712');
    expect($short['valid'])->toBeFalse();
});

test('parses DIPTI student codes and distinguishes non-codes', function () {
    expect(StudentCodeParser::looksLikeStudentCode('DSE-260088-01'))->toBeTrue()
        ->and(StudentCodeParser::looksLikeStudentCode('Synthetic Student Name'))->toBeFalse();

    $parsed = StudentCodeParser::parse('DSE-260088-09');
    expect($parsed['program_code'])->toBe('DSE')
        ->and($parsed['intake_year'])->toBe(2026)
        ->and($parsed['batch_number'])->toBe(88)
        ->and($parsed['roll'])->toBe(9);
});

test('reads the batch from the last digits of a real DIPTI student ID', function (string $code, int $batch) {
    expect(StudentCodeParser::looksLikeStudentCode($code))->toBeTrue()
        ->and(StudentCodeParser::parse($code)['batch_number'])->toBe($batch);
})->with([
    'year, month and batch' => ['DSEP-250991-04', 91],
    'program code with a digit' => ['D3D-251292-01', 92],
    'year and batch' => ['DSE-260088-09', 88],
    'three digit batch' => ['DSE-260101-09', 101],
]);
