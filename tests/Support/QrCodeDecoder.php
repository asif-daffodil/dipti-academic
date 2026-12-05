<?php

declare(strict_types=1);

namespace Tests\Support;

use RuntimeException;

/**
 * Pure-PHP ISO 18004 Level-L Byte-mode QR code decoder for verifying PDF/SVG outputs in tests.
 */
final class QrCodeDecoder
{
    /**
     * @var array<int, array{size: int, alignment: list<int>, blocks: int, data_per_block: int}>
     */
    private const array VERSION_SPECS = [
        1 => ['size' => 21, 'alignment' => [], 'blocks' => 1, 'data_per_block' => 19],
        2 => ['size' => 25, 'alignment' => [6, 18], 'blocks' => 1, 'data_per_block' => 34],
        3 => ['size' => 29, 'alignment' => [6, 22], 'blocks' => 1, 'data_per_block' => 55],
        4 => ['size' => 33, 'alignment' => [6, 26], 'blocks' => 1, 'data_per_block' => 80],
        5 => ['size' => 37, 'alignment' => [6, 30], 'blocks' => 1, 'data_per_block' => 108],
        6 => ['size' => 41, 'alignment' => [6, 22, 34], 'blocks' => 2, 'data_per_block' => 68],
    ];

    /**
     * Format information strings for EC level L and masks 0..7 (already masked with 0x5412).
     *
     * @var array<int, int>
     */
    private const array FORMAT_INFO_L = [
        0 => 0x77C4,
        1 => 0x72F3,
        2 => 0x7DAA,
        3 => 0x789D,
        4 => 0x662F,
        5 => 0x6318,
        6 => 0x6C41,
        7 => 0x6976,
    ];

    /**
     * Extract the QR boolean grid [row][col] directly from the rendered PDF stream.
     *
     * @return list<list<bool>>
     */
    public function extractMatrixFromPdf(string $pdfBytes): array
    {
        if (preg_match_all('/q\s+0\.06\s+0\.09\s+0\.16\s+rg\s+(.*?)Q/s', $pdfBytes, $blocks) === false) {
            throw new RuntimeException('Unable to scan PDF content for QR rectangles.');
        }

        foreach ($blocks[1] as $blockBody) {
            if (preg_match_all(
                '/(-?\d+(?:\.\d+)?)\s+(-?\d+(?:\.\d+)?)\s+(\d+(?:\.\d+)?)\s+(\d+(?:\.\d+)?)\s+re\s+f/',
                $blockBody,
                $matches,
                PREG_SET_ORDER,
            ) === false || $matches === []) {
                continue;
            }

            $coords = [];
            $cell = null;
            foreach ($matches as $m) {
                $w = (float) $m[3];
                $h = (float) $m[4];
                if (abs($w - $h) > 0.05 || $w <= 0.4 || $w > 12.0) {
                    continue;
                }
                $cell ??= $w;
                $coords[] = [(float) $m[1], (float) $m[2]];
            }

            if ($cell === null || count($coords) < 100) {
                continue;
            }

            $xs = array_column($coords, 0);
            $ys = array_column($coords, 1);
            $minX = min($xs);
            $maxX = max($xs);
            $maxY = max($ys);

            $size = (int) round(($maxX - $minX) / $cell) + 1;
            if (! in_array($size, [21, 25, 29, 33, 37, 41], true)) {
                continue;
            }

            $matrix = array_fill(0, $size, array_fill(0, $size, false));
            foreach ($coords as [$x, $y]) {
                $col = (int) round(($x - $minX) / $cell);
                $row = (int) round(($maxY - $y) / $cell);
                if ($row >= 0 && $row < $size && $col >= 0 && $col < $size) {
                    $matrix[$row][$col] = true;
                }
            }

            if (
                $this->hasFinderPattern($matrix, 0, 0)
                && $this->hasFinderPattern($matrix, 0, $size - 7)
                && $this->hasFinderPattern($matrix, $size - 7, 0)
            ) {
                return $matrix;
            }
        }

        throw new RuntimeException('No valid QR code matrix found in rendered PDF.');
    }

    /**
     * Decode a Byte-mode Level-L QR boolean matrix into its embedded payload string.
     *
     * @param  list<list<bool>>  $matrix
     */
    public function decodeMatrix(array $matrix): string
    {
        $size = count($matrix);
        $spec = null;
        foreach (self::VERSION_SPECS as $candidate) {
            if ($candidate['size'] === $size) {
                $spec = $candidate;
                break;
            }
        }

        if ($spec === null) {
            throw new RuntimeException("Unsupported QR matrix size [{$size}].");
        }

        $mask = $this->readMaskPattern($matrix);
        $reserved = $this->buildReservedMap($size, $spec['alignment']);

        $bits = $this->extractUnmaskedDataBits($matrix, $reserved, $size, $mask);
        $totalDataBytes = $spec['blocks'] * $spec['data_per_block'];

        $codewords = [];
        for ($i = 0; $i + 8 <= count($bits); $i += 8) {
            $byte = 0;
            for ($b = 0; $b < 8; $b++) {
                $byte = ($byte << 1) | $bits[$i + $b];
            }
            $codewords[] = $byte;
            if (count($codewords) >= $totalDataBytes) {
                break;
            }
        }

        $orderedData = [];
        if ($spec['blocks'] === 1) {
            $orderedData = array_slice($codewords, 0, $spec['data_per_block']);
        } else {
            for ($b = 0; $b < $spec['blocks']; $b++) {
                for ($i = 0; $i < $spec['data_per_block']; $i++) {
                    $idx = ($i * $spec['blocks']) + $b;
                    if (isset($codewords[$idx])) {
                        $orderedData[] = $codewords[$idx];
                    }
                }
            }
        }

        $dataBits = [];
        foreach ($orderedData as $byte) {
            for ($b = 7; $b >= 0; $b--) {
                $dataBits[] = ($byte >> $b) & 1;
            }
        }

        $mode = $this->readIntBits($dataBits, 0, 4);
        if ($mode !== 0b0100) {
            throw new RuntimeException("Expected QR Byte mode (0100), got [{$mode}].");
        }

        $length = $this->readIntBits($dataBits, 4, 8);
        $out = '';
        for ($i = 0; $i < $length; $i++) {
            $out .= chr($this->readIntBits($dataBits, 12 + ($i * 8), 8));
        }

        return $out;
    }

    /**
     * @param  list<list<bool>>  $matrix
     */
    private function hasFinderPattern(array $matrix, int $topRow, int $leftCol): bool
    {
        for ($r = 0; $r < 7; $r++) {
            for ($c = 0; $c < 7; $c++) {
                $expected = ($r === 0 || $r === 6 || $c === 0 || $c === 6)
                    || ($r >= 2 && $r <= 4 && $c >= 2 && $c <= 4);
                if (($matrix[$topRow + $r][$leftCol + $c] ?? null) !== $expected) {
                    return false;
                }
            }
        }

        return true;
    }

    /**
     * @param  list<list<bool>>  $matrix
     */
    private function readMaskPattern(array $matrix): int
    {
        $coords = [
            [8, 0], [8, 1], [8, 2], [8, 3], [8, 4], [8, 5], [8, 7], [8, 8],
            [7, 8], [5, 8], [4, 8], [3, 8], [2, 8], [1, 8], [0, 8],
        ];

        $formatBits = 0;
        foreach ($coords as [$r, $c]) {
            $formatBits = ($formatBits << 1) | ($matrix[$r][$c] ? 1 : 0);
        }

        $bestMask = null;
        $bestDist = PHP_INT_MAX;
        foreach (self::FORMAT_INFO_L as $mask => $expected) {
            $diff = $formatBits ^ $expected;
            $dist = substr_count(decbin($diff), '1');
            if ($dist < $bestDist) {
                $bestDist = $dist;
                $bestMask = $mask;
            }
        }

        if ($bestMask === null || $bestDist > 2) {
            throw new RuntimeException('Unable to match QR format info to Level-L mask.');
        }

        return $bestMask;
    }

    /**
     * @param  list<int>  $alignmentCenters
     * @return list<list<bool>>
     */
    private function buildReservedMap(int $size, array $alignmentCenters): array
    {
        $reserved = array_fill(0, $size, array_fill(0, $size, false));

        // 7x7 Finders + 1-module separators = 8x8 reserved blocks (bottom-left covers 8 rows x 8 cols)
        foreach ([[0, 0], [0, $size - 8], [$size - 8, 0]] as [$r0, $c0]) {
            for ($r = 0; $r < 8; $r++) {
                for ($c = 0; $c < 8; $c++) {
                    $reserved[$r0 + $r][$c0 + $c] = true;
                }
            }
        }

        // Timing patterns
        for ($i = 8; $i < $size - 8; $i++) {
            $reserved[6][$i] = true;
            $reserved[$i][6] = true;
        }

        // Alignment patterns (skip corners overlapping finder reserved regions)
        foreach ($alignmentCenters as $rCenter) {
            foreach ($alignmentCenters as $cCenter) {
                if ($reserved[$rCenter][$cCenter]) {
                    continue;
                }
                for ($dr = -2; $dr <= 2; $dr++) {
                    for ($dc = -2; $dc <= 2; $dc++) {
                        $reserved[$rCenter + $dr][$cCenter + $dc] = true;
                    }
                }
            }
        }

        // Format information areas
        for ($i = 0; $i < 9; $i++) {
            if ($i !== 6) {
                $reserved[8][$i] = true;
                $reserved[$i][8] = true;
            }
        }
        for ($i = $size - 8; $i < $size; $i++) {
            $reserved[8][$i] = true;
            $reserved[$i][8] = true;
        }

        // Fixed dark module
        $reserved[$size - 8][8] = true;

        return $reserved;
    }

    /**
     * @param  list<list<bool>>  $matrix
     * @param  list<list<bool>>  $reserved
     * @return list<int>
     */
    private function extractUnmaskedDataBits(array $matrix, array $reserved, int $size, int $mask): array
    {
        $bits = [];
        $goingUp = true;

        for ($col = $size - 1; $col >= 0; $col -= 2) {
            if ($col === 6) {
                $col--;
            }

            for ($step = 0; $step < $size; $step++) {
                $row = $goingUp ? ($size - 1 - $step) : $step;
                for ($dx = 0; $dx < 2; $dx++) {
                    $c = $col - $dx;
                    if ($c < 0 || $reserved[$row][$c]) {
                        continue;
                    }
                    $dark = $matrix[$row][$c];
                    if ($this->shouldFlip($mask, $row, $c)) {
                        $dark = ! $dark;
                    }
                    $bits[] = $dark ? 1 : 0;
                }
            }

            $goingUp = ! $goingUp;
        }

        return $bits;
    }

    private function shouldFlip(int $mask, int $r, int $c): bool
    {
        return match ($mask) {
            0 => (($r + $c) % 2) === 0,
            1 => ($r % 2) === 0,
            2 => ($c % 3) === 0,
            3 => (($r + $c) % 3) === 0,
            4 => (((int) floor($r / 2) + (int) floor($c / 3)) % 2) === 0,
            5 => ((($r * $c) % 2) + (($r * $c) % 3)) === 0,
            6 => (((($r * $c) % 2) + (($r * $c) % 3)) % 2) === 0,
            7 => (((($r + $c) % 2) + (($r * $c) % 3)) % 2) === 0,
            default => false,
        };
    }

    /**
     * @param  list<int>  $bits
     */
    private function readIntBits(array $bits, int $offset, int $length): int
    {
        $value = 0;
        for ($i = 0; $i < $length; $i++) {
            $value = ($value << 1) | ($bits[$offset + $i] ?? 0);
        }

        return $value;
    }
}
