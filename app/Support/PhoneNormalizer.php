<?php

namespace App\Support;

final class PhoneNormalizer
{
    /**
     * Normalize a Bangladesh mobile number to 11 digits (01XXXXXXXXX).
     *
     * @return array{normalized: ?string, valid: bool, raw: string, error: ?string}
     */
    public static function normalize(mixed $value): array
    {
        if ($value === null || $value === '') {
            return [
                'normalized' => null,
                'valid' => true,
                'raw' => '',
                'error' => null,
            ];
        }

        if (is_int($value) || is_float($value)) {
            $raw = number_format((float) $value, 0, '', '');
        } else {
            $raw = trim((string) $value);
        }

        if ($raw === '') {
            return [
                'normalized' => null,
                'valid' => true,
                'raw' => '',
                'error' => null,
            ];
        }

        // Keep only digits from phone strings such as "+880 1712-345678"
        $digits = preg_replace('/\D+/', '', $raw) ?? '';

        if (str_starts_with($digits, '880') && strlen($digits) === 13) {
            $digits = substr($digits, 2);
        } elseif (strlen($digits) === 10 && str_starts_with($digits, '1')) {
            // Handle Excel numeric import stripping the leading zero
            $digits = '0'.$digits;
        }

        if (preg_match('/^01[3-9]\d{8}$/', $digits) === 1) {
            return [
                'normalized' => $digits,
                'valid' => true,
                'raw' => $raw,
                'error' => null,
            ];
        }

        return [
            'normalized' => null,
            'valid' => false,
            'raw' => $raw,
            'error' => "Invalid phone number [{$raw}]: expected 01XXXXXXXXX.",
        ];
    }
}
