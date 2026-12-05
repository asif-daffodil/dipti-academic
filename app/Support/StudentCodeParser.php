<?php

namespace App\Support;

final class StudentCodeParser
{
    /**
     * Determine whether a string looks like a DIPTI student code (e.g. DSE-260088-01).
     */
    public static function looksLikeStudentCode(mixed $value): bool
    {
        if (! is_string($value) && ! is_numeric($value)) {
            return false;
        }

        $trimmed = strtoupper(trim((string) $value));

        return preg_match('/^[A-Z]{2,12}-\d{5,8}-\d{1,4}$/', $trimmed) === 1;
    }

    /**
     * Parse components of a student code when formatted as PROGRAM-YYBBBB-SS.
     *
     * @return array{code: string, program_code: ?string, intake_year: ?int, batch_number: ?int, roll: ?int}
     */
    public static function parse(string $value): array
    {
        $normalized = strtoupper(trim($value));

        if (preg_match('/^([A-Z]{2,12})-(\d{2})(\d{4})-(\d{1,4})$/', $normalized, $matches) === 1) {
            return [
                'code' => $normalized,
                'program_code' => $matches[1],
                'intake_year' => 2000 + (int) $matches[2],
                'batch_number' => (int) $matches[3],
                'roll' => (int) $matches[4],
            ];
        }

        if (preg_match('/^([A-Z]{2,12})-(\d{2})(\d{3})-(\d{1,4})$/', $normalized, $matches) === 1) {
            return [
                'code' => $normalized,
                'program_code' => $matches[1],
                'intake_year' => 2000 + (int) $matches[2],
                'batch_number' => (int) $matches[3],
                'roll' => (int) $matches[4],
            ];
        }

        return [
            'code' => $normalized,
            'program_code' => null,
            'intake_year' => null,
            'batch_number' => null,
            'roll' => null,
        ];
    }
}
