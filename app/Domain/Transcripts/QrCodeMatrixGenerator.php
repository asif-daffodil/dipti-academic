<?php

namespace App\Domain\Transcripts;

use InvalidArgumentException;

/**
 * Pure-PHP ISO/IEC 18004 QR Code encoder (Byte mode, ECC Level L, Versions 1..6).
 * Generates scannable QR code boolean matrices and inline SVG strings without external packages.
 */
final class QrCodeMatrixGenerator
{
    private const PRIMITIVE_POLY = 0x11D;

    /**
     * Version specs for ECC Level L (single-block V1..V5, 2-block V6).
     *
     * @var array<int, array{size: int, blocks: int, data_per_block: int, ec_per_block: int, alignment: list<int>}>
     */
    private const VERSION_SPECS = [
        1 => ['size' => 21, 'blocks' => 1, 'data_per_block' => 19, 'ec_per_block' => 7, 'alignment' => []],
        2 => ['size' => 25, 'blocks' => 1, 'data_per_block' => 34, 'ec_per_block' => 10, 'alignment' => [6, 18]],
        3 => ['size' => 29, 'blocks' => 1, 'data_per_block' => 55, 'ec_per_block' => 15, 'alignment' => [6, 22]],
        4 => ['size' => 33, 'blocks' => 1, 'data_per_block' => 80, 'ec_per_block' => 20, 'alignment' => [6, 26]],
        5 => ['size' => 37, 'blocks' => 1, 'data_per_block' => 108, 'ec_per_block' => 26, 'alignment' => [6, 30]],
        6 => ['size' => 41, 'blocks' => 2, 'data_per_block' => 68, 'ec_per_block' => 18, 'alignment' => [6, 22, 34]],
    ];

    /**
     * Format information 15-bit strings for ECC Level L (01) and Masks 0..7 (already XORed with 0x5412).
     *
     * @var array<int, int>
     */
    private const FORMAT_INFO_L = [
        0 => 0b111011111000100,
        1 => 0b111001011110011,
        2 => 0b111110110101010,
        3 => 0b111100010011101,
        4 => 0b110011000101111,
        5 => 0b110001100011000,
        6 => 0b110110001000001,
        7 => 0b110100101110110,
    ];

    /**
     * Encode an ASCII/UTF-8 payload into a boolean QR matrix (true = dark module).
     *
     * @return array<int, array<int, bool>>
     */
    public function matrix(string $payload): array
    {
        $byteLength = strlen($payload);
        $version = $this->selectVersion($byteLength);
        $spec = self::VERSION_SPECS[$version];
        $size = $spec['size'];

        $codewords = $this->encodeDataCodewords($payload, $spec['blocks'] * $spec['data_per_block']);
        $finalBytes = $this->appendErrorCorrection($codewords, $spec['blocks'], $spec['data_per_block'], $spec['ec_per_block']);
        $bits = $this->bytesToBits($finalBytes);

        // Append remainder bits for versions 2..6 (7 bits for V2..V6 per ISO 18004)
        $remainderBits = $version >= 2 ? 7 : 0;
        for ($i = 0; $i < $remainderBits; $i++) {
            $bits[] = 0;
        }

        $grid = array_fill(0, $size, array_fill(0, $size, null));
        $reserved = array_fill(0, $size, array_fill(0, $size, false));

        $this->placeFinderPattern($grid, $reserved, 0, 0);
        $this->placeFinderPattern($grid, $reserved, $size - 7, 0);
        $this->placeFinderPattern($grid, $reserved, 0, $size - 7);
        $this->placeSeparators($grid, $reserved, $size);
        $this->placeTimingPatterns($grid, $reserved, $size);
        $this->placeAlignmentPatterns($grid, $reserved, $spec['alignment']);
        $this->reserveFormatAreas($reserved, $size);

        // Dark module always at (4 * version + 9, 8) -> row = 4*V + 9, col = 8
        $grid[4 * $version + 9][8] = true;
        $reserved[4 * $version + 9][8] = true;

        $this->placeDataBits($grid, $reserved, $bits, $size);

        // Evaluate masks 0..7 and choose lowest penalty score
        $bestScore = PHP_INT_MAX;
        $bestMatrix = [];

        for ($mask = 0; $mask < 8; $mask++) {
            $masked = $this->applyMask($grid, $reserved, $size, $mask);
            $this->writeFormatInfo($masked, $size, self::FORMAT_INFO_L[$mask]);
            $score = $this->penaltyScore($masked, $size);
            if ($score < $bestScore) {
                $bestScore = $score;
                $bestMatrix = $masked;
            }
        }

        return $bestMatrix;
    }

    public function toSvg(string $payload, int $pixelSize = 140, int $quietZone = 2): string
    {
        $matrix = $this->matrix($payload);
        $modules = count($matrix);
        $totalModules = $modules + ($quietZone * 2);

        $rects = [];
        foreach ($matrix as $rowIdx => $row) {
            foreach ($row as $colIdx => $dark) {
                if ($dark) {
                    $x = $colIdx + $quietZone;
                    $y = $rowIdx + $quietZone;
                    $rects[] = "<rect x=\"{$x}\" y=\"{$y}\" width=\"1\" height=\"1\"/>";
                }
            }
        }

        $rectsXml = implode('', $rects);

        return sprintf(
            '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 %d %d" width="%d" height="%d" shape-rendering="crispEdges"><rect width="100%%" height="100%%" fill="#ffffff"/><g fill="#111827">%s</g></svg>',
            $totalModules,
            $totalModules,
            $pixelSize,
            $pixelSize,
            $rectsXml,
        );
    }

    private function selectVersion(int $byteLength): int
    {
        foreach (self::VERSION_SPECS as $version => $spec) {
            // Byte mode overhead: 4-bit mode + 8-bit char count + 4-bit terminator = 2 bytes max overhead
            $capacity = ($spec['blocks'] * $spec['data_per_block']) - 2;
            if ($byteLength <= $capacity) {
                return $version;
            }
        }

        throw new InvalidArgumentException("QR payload length [{$byteLength}] exceeds supported capacity.");
    }

    /**
     * @return list<int>
     */
    private function encodeDataCodewords(string $payload, int $totalDataCodewords): array
    {
        $bits = [0, 1, 0, 0]; // Mode indicator 0100 (Byte mode)
        $length = strlen($payload);

        for ($i = 7; $i >= 0; $i--) {
            $bits[] = ($length >> $i) & 1;
        }

        for ($i = 0; $i < $length; $i++) {
            $byte = ord($payload[$i]);
            for ($b = 7; $b >= 0; $b--) {
                $bits[] = ($byte >> $b) & 1;
            }
        }

        $maxBits = $totalDataCodewords * 8;
        $terminatorCount = min(4, $maxBits - count($bits));
        for ($i = 0; $i < $terminatorCount; $i++) {
            $bits[] = 0;
        }

        while (count($bits) % 8 !== 0) {
            $bits[] = 0;
        }

        $bytes = [];
        $bitCount = count($bits);
        for ($i = 0; $i < $bitCount; $i += 8) {
            $val = 0;
            for ($b = 0; $b < 8; $b++) {
                $val = ($val << 1) | $bits[$i + $b];
            }
            $bytes[] = $val;
        }

        $padBytes = [0xEC, 0x11];
        $padIndex = 0;
        while (count($bytes) < $totalDataCodewords) {
            $bytes[] = $padBytes[$padIndex % 2];
            $padIndex++;
        }

        return $bytes;
    }

    /**
     * @param  list<int>  $dataCodewords
     * @return list<int>
     */
    private function appendErrorCorrection(array $dataCodewords, int $blocks, int $dataPerBlock, int $ecPerBlock): array
    {
        [$exp, $log] = $this->gfTables();
        $genPoly = $this->rsGeneratorPoly($ecPerBlock, $exp, $log);

        $chunkSize = max(1, $dataPerBlock);
        $dataBlocks = array_chunk($dataCodewords, $chunkSize);
        $ecBlocks = [];

        foreach ($dataBlocks as $block) {
            $ecBlocks[] = $this->rsRemainder($block, $ecPerBlock, $genPoly, $exp, $log);
        }

        $output = [];
        for ($i = 0; $i < $dataPerBlock; $i++) {
            for ($b = 0; $b < $blocks; $b++) {
                if (isset($dataBlocks[$b][$i])) {
                    $output[] = $dataBlocks[$b][$i];
                }
            }
        }

        for ($i = 0; $i < $ecPerBlock; $i++) {
            for ($b = 0; $b < $blocks; $b++) {
                if (isset($ecBlocks[$b][$i])) {
                    $output[] = $ecBlocks[$b][$i];
                }
            }
        }

        return $output;
    }

    /**
     * @return array{0: array<int, int>, 1: array<int, int>}
     */
    private function gfTables(): array
    {
        $exp = array_fill(0, 512, 0);
        $log = array_fill(0, 256, 0);
        $x = 1;
        for ($i = 0; $i < 255; $i++) {
            $exp[$i] = $x;
            $log[$x] = $i;
            $x <<= 1;
            if (($x & 0x100) !== 0) {
                $x ^= self::PRIMITIVE_POLY;
            }
        }
        for ($i = 255; $i < 512; $i++) {
            $exp[$i] = $exp[$i - 255];
        }

        return [$exp, $log];
    }

    /**
     * @param  array<int, int>  $exp
     * @param  array<int, int>  $log
     * @return array<int, int>
     */
    private function rsGeneratorPoly(int $degree, array $exp, array $log): array
    {
        $poly = [1];
        for ($i = 0; $i < $degree; $i++) {
            $next = array_fill(0, count($poly) + 1, 0);
            $factor = $exp[$i];
            foreach ($poly as $idx => $coeff) {
                $next[$idx] ^= $coeff;
                if ($coeff !== 0) {
                    $next[$idx + 1] ^= $exp[($log[$coeff] ?? 0) + ($log[$factor] ?? 0)];
                }
            }
            $poly = $next;
        }

        return $poly;
    }

    /**
     * @param  list<int>  $data
     * @param  array<int, int>  $genPoly
     * @param  array<int, int>  $exp
     * @param  array<int, int>  $log
     * @return list<int>
     */
    private function rsRemainder(array $data, int $ecCount, array $genPoly, array $exp, array $log): array
    {
        $buffer = array_merge($data, array_fill(0, $ecCount, 0));
        $dataLen = count($data);

        for ($i = 0; $i < $dataLen; $i++) {
            $lead = $buffer[$i];
            if ($lead === 0) {
                continue;
            }
            $logLead = $log[$lead] ?? 0;
            for ($j = 0; $j <= $ecCount; $j++) {
                $g = $genPoly[$j] ?? 0;
                if ($g !== 0) {
                    $buffer[$i + $j] ^= $exp[$logLead + ($log[$g] ?? 0)];
                }
            }
        }

        return array_slice($buffer, $dataLen);
    }

    /**
     * @param  list<int>  $bytes
     * @return list<int>
     */
    private function bytesToBits(array $bytes): array
    {
        $bits = [];
        foreach ($bytes as $byte) {
            for ($b = 7; $b >= 0; $b--) {
                $bits[] = ($byte >> $b) & 1;
            }
        }

        return $bits;
    }

    /**
     * @param  array<int, array<int, ?bool>>  $grid
     * @param  array<int, array<int, bool>>  $reserved
     */
    private function placeFinderPattern(array &$grid, array &$reserved, int $topRow, int $leftCol): void
    {
        for ($r = 0; $r < 7; $r++) {
            for ($c = 0; $c < 7; $c++) {
                $isDark = ($r === 0 || $r === 6 || $c === 0 || $c === 6)
                    || ($r >= 2 && $r <= 4 && $c >= 2 && $c <= 4);
                $grid[$topRow + $r][$leftCol + $c] = $isDark;
                $reserved[$topRow + $r][$leftCol + $c] = true;
            }
        }
    }

    /**
     * @param  array<int, array<int, ?bool>>  $grid
     * @param  array<int, array<int, bool>>  $reserved
     */
    private function placeSeparators(array &$grid, array &$reserved, int $size): void
    {
        for ($i = 0; $i < 8; $i++) {
            // Top-left separator
            $grid[7][$i] = false;
            $reserved[7][$i] = true;
            $grid[$i][7] = false;
            $reserved[$i][7] = true;

            // Top-right separator
            $grid[7][$size - 1 - $i] = false;
            $reserved[7][$size - 1 - $i] = true;
            $grid[$i][$size - 8] = false;
            $reserved[$i][$size - 8] = true;

            // Bottom-left separator
            $grid[$size - 8][$i] = false;
            $reserved[$size - 8][$i] = true;
            $grid[$size - 1 - $i][7] = false;
            $reserved[$size - 1 - $i][7] = true;
        }
    }

    /**
     * @param  array<int, array<int, ?bool>>  $grid
     * @param  array<int, array<int, bool>>  $reserved
     */
    private function placeTimingPatterns(array &$grid, array &$reserved, int $size): void
    {
        for ($i = 8; $i < $size - 8; $i++) {
            $dark = ($i % 2) === 0;
            $grid[6][$i] = $dark;
            $reserved[6][$i] = true;
            $grid[$i][6] = $dark;
            $reserved[$i][6] = true;
        }
    }

    /**
     * @param  array<int, array<int, ?bool>>  $grid
     * @param  array<int, array<int, bool>>  $reserved
     * @param  list<int>  $centers
     */
    private function placeAlignmentPatterns(array &$grid, array &$reserved, array $centers): void
    {
        foreach ($centers as $rCenter) {
            foreach ($centers as $cCenter) {
                if ($reserved[$rCenter][$cCenter]) {
                    continue;
                }
                for ($dr = -2; $dr <= 2; $dr++) {
                    for ($dc = -2; $dc <= 2; $dc++) {
                        $dark = (abs($dr) === 2 || abs($dc) === 2 || ($dr === 0 && $dc === 0));
                        $grid[$rCenter + $dr][$cCenter + $dc] = $dark;
                        $reserved[$rCenter + $dr][$cCenter + $dc] = true;
                    }
                }
            }
        }
    }

    /**
     * @param  array<int, array<int, bool>>  $reserved
     */
    private function reserveFormatAreas(array &$reserved, int $size): void
    {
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
    }

    /**
     * @param  array<int, array<int, ?bool>>  $grid
     * @param  array<int, array<int, bool>>  $reserved
     * @param  list<int>  $bits
     */
    private function placeDataBits(array &$grid, array $reserved, array $bits, int $size): void
    {
        $bitIdx = 0;
        $bitCount = count($bits);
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
                    $grid[$row][$c] = $bitIdx < $bitCount ? ($bits[$bitIdx] === 1) : false;
                    $bitIdx++;
                }
            }

            $goingUp = ! $goingUp;
        }
    }

    /**
     * @param  array<int, array<int, ?bool>>  $grid
     * @param  array<int, array<int, bool>>  $reserved
     * @return list<list<bool>>
     */
    private function applyMask(array $grid, array $reserved, int $size, int $mask): array
    {
        $result = [];
        for ($r = 0; $r < $size; $r++) {
            $row = [];
            for ($c = 0; $c < $size; $c++) {
                $val = (bool) ($grid[$r][$c] ?? false);
                if (! $reserved[$r][$c] && $this->shouldFlip($mask, $r, $c)) {
                    $val = ! $val;
                }
                $row[] = $val;
            }
            $result[] = $row;
        }

        return $result;
    }

    private function shouldFlip(int $mask, int $r, int $c): bool
    {
        return match ($mask) {
            0 => (($r + $c) % 2) === 0,
            1 => ($r % 2) === 0,
            2 => ($c % 3) === 0,
            3 => (($r + $c) % 3) === 0,
            4 => ((intdiv($r, 2) + intdiv($c, 3)) % 2) === 0,
            5 => ((($r * $c) % 2) + (($r * $c) % 3)) === 0,
            6 => (((($r * $c) % 2) + (($r * $c) % 3)) % 2) === 0,
            7 => (((($r + $c) % 2) + (($r * $c) % 3)) % 2) === 0,
            default => false,
        };
    }

    /**
     * @param  array<int, array<int, bool>>  $matrix
     */
    private function writeFormatInfo(array &$matrix, int $size, int $formatBits): void
    {
        // Primary copy around top-left finder
        $primaryRowCoords = [0, 1, 2, 3, 4, 5, 7, 8, 8, 8, 8, 8, 8, 8, 8];
        $primaryColCoords = [8, 8, 8, 8, 8, 8, 8, 8, 7, 5, 4, 3, 2, 1, 0];

        for ($i = 0; $i < 15; $i++) {
            $bit = (($formatBits >> $i) & 1) === 1;
            $matrix[$primaryRowCoords[$i]][$primaryColCoords[$i]] = $bit;

            if ($i < 8) {
                $matrix[8][$size - 1 - $i] = $bit;
            } else {
                $matrix[$size - 15 + $i][8] = $bit;
            }
        }
    }

    /**
     * @param  array<int, array<int, bool>>  $matrix
     */
    private function penaltyScore(array $matrix, int $size): int
    {
        $score = 0;

        // Rule 1: consecutive modules in rows and columns
        for ($r = 0; $r < $size; $r++) {
            $runRow = 1;
            $runCol = 1;
            for ($c = 1; $c < $size; $c++) {
                if ($matrix[$r][$c] === $matrix[$r][$c - 1]) {
                    $runRow++;
                } else {
                    if ($runRow >= 5) {
                        $score += 3 + ($runRow - 5);
                    }
                    $runRow = 1;
                }

                if ($matrix[$c][$r] === $matrix[$c - 1][$r]) {
                    $runCol++;
                } else {
                    if ($runCol >= 5) {
                        $score += 3 + ($runCol - 5);
                    }
                    $runCol = 1;
                }
            }
            if ($runRow >= 5) {
                $score += 3 + ($runRow - 5);
            }
            if ($runCol >= 5) {
                $score += 3 + ($runCol - 5);
            }
        }

        // Rule 2: 2x2 blocks of same color
        for ($r = 0; $r < $size - 1; $r++) {
            for ($c = 0; $c < $size - 1; $c++) {
                $val = $matrix[$r][$c];
                if ($val === $matrix[$r][$c + 1] && $val === $matrix[$r + 1][$c] && $val === $matrix[$r + 1][$c + 1]) {
                    $score += 3;
                }
            }
        }

        return $score;
    }
}
