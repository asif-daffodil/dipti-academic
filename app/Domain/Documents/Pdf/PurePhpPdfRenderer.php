<?php

namespace App\Domain\Documents\Pdf;

use App\Domain\Documents\Contracts\PdfRendererInterface;
use App\Domain\Documents\Data\PdfDocumentSpec;
use App\Domain\Transcripts\QrCodeMatrixGenerator;

/**
 * Zero-dependency pure-PHP PDF 1.4 renderer supporting A4 portrait/landscape,
 * multi-page table pagination with repeated headers, bordered tables, metadata blocks,
 * summary legends, JPEG/PNG logos & signatures via GD, vector QR matrices, security border,
 * and diagonal watermarks.
 */
final class PurePhpPdfRenderer implements PdfRendererInterface
{
    private const MARGIN = 36.0;

    private const FOOTER_HEIGHT = 28.0;

    public function __construct(
        private readonly QrCodeMatrixGenerator $qrGenerator,
    ) {}

    public function driverName(): string
    {
        return 'pure_php';
    }

    public function render(PdfDocumentSpec $document): string
    {
        [$pageWidth, $pageHeight] = $this->pageDimensions($document->paper, $document->orientation);
        $contentWidth = $pageWidth - (self::MARGIN * 2);

        /** @var list<string> $pages */
        $pages = [];
        /** @var list<array{name: string, width: int, height: int, data: string}> $images */
        $images = [];
        $imageCache = [];

        $currentStream = '';
        $y = $pageHeight - self::MARGIN;

        $startNewPage = function () use (
            &$pages,
            &$currentStream,
            &$y,
            $pageWidth,
            $pageHeight,
            $document,
        ): void {
            if ($currentStream !== '') {
                $pages[] = $currentStream;
            }
            $currentStream = '';
            $y = $pageHeight - self::MARGIN;

            if ($document->securityBorder) {
                $currentStream .= $this->drawSecurityBorder($pageWidth, $pageHeight, $document->borderTheme);
                $y -= 10.0;
            }
            if ($document->watermark !== null && $document->watermark !== '') {
                $currentStream .= $this->drawWatermark($pageWidth, $pageHeight, $document->watermark);
            }
        };

        $startNewPage();

        // Optional Logo centered
        if ($document->logoPath !== null && is_file($document->logoPath)) {
            $img = $this->loadJpegImage($document->logoPath, $images, $imageCache);
            if ($img !== null) {
                $drawHeight = 36.0;
                $drawWidth = $img['height'] > 0 ? ($drawHeight * ($img['width'] / $img['height'])) : 36.0;
                $drawX = ($pageWidth - $drawWidth) / 2.0;
                $drawY = $y - $drawHeight;
                $currentStream .= sprintf("q %.2F 0 0 %.2F %.2F %.2F cm /%s Do Q\n", $drawWidth, $drawHeight, $drawX, $drawY, $img['name']);
                $y -= ($drawHeight + 6.0);
            }
        }

        // Optional QR code placed top-right below header if header exists
        $qrDrawn = false;

        // Header Lines
        foreach ($document->headerLines as $line) {
            $size = (float) ($line['size'] ?? 11);
            $font = ($line['bold'] ?? false) ? 'F2' : 'F1';
            $align = $line['align'] ?? 'center';
            $y -= ($size + 4.0);
            $currentStream .= $this->drawAlignedText(
                $line['text'],
                self::MARGIN,
                $contentWidth,
                $y,
                $size,
                $font,
                $align,
                [0.06, 0.09, 0.16],
            );
        }

        if ($document->headerLines !== []) {
            $y -= 8.0;
            $currentStream .= sprintf("q 0.5 w 0.75 0.78 0.82 RG %.2F %.2F m %.2F %.2F l S Q\n", self::MARGIN + 8, $y, $pageWidth - self::MARGIN - 8, $y);
            $y -= 10.0;
        }

        // Narrative citation paragraphs (used on certificates/diplomas)
        if ($document->paragraphs !== []) {
            foreach ($document->paragraphs as $para) {
                $size = (float) ($para['size'] ?? 10);
                $font = ($para['bold'] ?? false) ? 'F2' : 'F1';
                $align = $para['align'] ?? 'center';
                $wrapped = $this->wrapText($para['text'], $contentWidth - 36.0, $size);
                foreach ($wrapped as $wLine) {
                    $y -= ($size + 4.0);
                    $currentStream .= $this->drawAlignedText(
                        $wLine,
                        self::MARGIN + 18.0,
                        $contentWidth - 36.0,
                        $y,
                        $size,
                        $font,
                        $align,
                        [0.08, 0.12, 0.20],
                    );
                }
                $y -= 4.0;
            }
            $y -= 4.0;
        }

        // Draw QR next to metaRows if present
        $metaRightReserve = 0.0;
        if ($document->qrCode !== null) {
            $qrBoxSize = 72.0;
            $qrX = $pageWidth - self::MARGIN - $qrBoxSize - 10.0;
            $qrTopY = $y;
            $currentStream .= $this->drawQrCode($document->qrCode['payload'], $qrX, $qrTopY - $qrBoxSize, $qrBoxSize);
            $captionY = $qrTopY - $qrBoxSize - 9.0;
            if (($document->qrCode['label'] ?? '') !== '') {
                $currentStream .= $this->drawAlignedText((string) $document->qrCode['label'], $qrX - 6, $qrBoxSize + 12, $captionY, 7.0, 'F2', 'center', [0.1, 0.15, 0.25]);
                $captionY -= 8.5;
            }
            if (($document->qrCode['caption'] ?? '') !== '') {
                $currentStream .= $this->drawAlignedText((string) $document->qrCode['caption'], $qrX - 10, $qrBoxSize + 20, $captionY, 6.5, 'F1', 'center', [0.35, 0.4, 0.48]);
            }
            $metaRightReserve = $qrBoxSize + 24.0;
            $qrDrawn = true;
        }

        // Meta rows
        if ($document->metaRows !== []) {
            $metaWidth = $contentWidth - $metaRightReserve - 16.0;
            $metaStartX = self::MARGIN + 8.0;
            $metaBottomLimit = $y - ($qrDrawn ? 92.0 : 0.0);

            foreach ($document->metaRows as $pairRow) {
                $colCount = max(1, count($pairRow));
                $cellW = $metaWidth / $colCount;
                $rowH = 16.0;
                $y -= $rowH;
                foreach ($pairRow as $idx => $item) {
                    $cellX = $metaStartX + ($idx * $cellW);
                    $currentStream .= sprintf("q 0.4 w 0.80 0.84 0.89 RG %.2F %.2F %.2F %.2F re S Q\n", $cellX, $y, $cellW, $rowH);
                    $text = $item['label'].': '.$item['value'];
                    $currentStream .= $this->drawClippedText($text, $cellX + 4.0, $y + 5.0, $cellW - 8.0, 8.0, 'F1', [0.08, 0.11, 0.18]);
                }
            }
            $y = min($y - 8.0, $qrDrawn ? ($metaBottomLimit - 6.0) : ($y - 8.0));
        }

        // Sections (tables)
        foreach ($document->sections as $section) {
            if (($section['title'] ?? null) !== null && $section['title'] !== '') {
                if ($y < self::MARGIN + self::FOOTER_HEIGHT + 45.0) {
                    $startNewPage();
                }
                $y -= 14.0;
                $currentStream .= $this->drawAlignedText((string) $section['title'], self::MARGIN + 8.0, $contentWidth - 16.0, $y, 9.5, 'F2', 'left', [0.1, 0.18, 0.36]);
                $y -= 4.0;
            }

            $columns = $section['columns'];
            if ($columns === []) {
                continue;
            }

            $usableTableW = $contentWidth - 16.0;
            $totalWeight = array_sum(array_map(static fn (array $col): float => max(1.0, (float) $col['width']), $columns));
            $colWidths = array_map(
                static fn (array $col): float => ($usableTableW * max(1.0, (float) $col['width'])) / $totalWeight,
                $columns,
            );

            $drawTableHeader = static function (string &$stream, float &$cursorY, array $cols, array $widths, float $startX, self $renderer): void {
                $headerLinesPerCol = [];
                $maxLines = 1;
                foreach ($cols as $idx => $col) {
                    $wrapped = $renderer->wrapText($col['label'], $widths[$idx] - 6.0, 7.5);
                    $headerLinesPerCol[$idx] = $wrapped;
                    $maxLines = max($maxLines, count($wrapped));
                }
                $rowHeight = max(16.0, ($maxLines * 9.5) + 6.0);
                $cursorY -= $rowHeight;

                $x = $startX;
                foreach ($cols as $idx => $col) {
                    $w = $widths[$idx];
                    $stream .= sprintf("q 0.89 0.91 0.94 rg %.2F %.2F %.2F %.2F re f Q\n", $x, $cursorY, $w, $rowHeight);
                    $stream .= sprintf("q 0.5 w 0.45 0.50 0.58 RG %.2F %.2F %.2F %.2F re S Q\n", $x, $cursorY, $w, $rowHeight);
                    $textY = $cursorY + $rowHeight - 10.5;
                    foreach ($headerLinesPerCol[$idx] as $lineText) {
                        $stream .= $renderer->drawAlignedText($lineText, $x + 3.0, $w - 6.0, $textY, 7.5, 'F2', $col['align'] ?? 'center', [0.06, 0.09, 0.16]);
                        $textY -= 9.5;
                    }
                    $x += $w;
                }
            };

            $tableStartX = self::MARGIN + 8.0;
            if ($y < self::MARGIN + self::FOOTER_HEIGHT + 36.0) {
                $startNewPage();
            }
            $drawTableHeader($currentStream, $y, $columns, $colWidths, $tableStartX, $this);

            foreach ($section['rows'] as $row) {
                $cellLines = [];
                $maxLines = 1;
                foreach ($columns as $idx => $col) {
                    $cellText = (string) ($row[$idx]['text'] ?? '');
                    $wrapped = $this->wrapText($cellText, $colWidths[$idx] - 6.0, 7.5);
                    $cellLines[$idx] = $wrapped;
                    $maxLines = max($maxLines, count($wrapped));
                }

                $rowHeight = max(14.5, ($maxLines * 9.5) + 4.5);
                if ($y - $rowHeight < self::MARGIN + self::FOOTER_HEIGHT + 8.0) {
                    $startNewPage();
                    if ($section['repeatHeader'] ?? true) {
                        $drawTableHeader($currentStream, $y, $columns, $colWidths, $tableStartX, $this);
                    }
                }

                $y -= $rowHeight;
                $x = $tableStartX;
                foreach ($columns as $idx => $col) {
                    $w = $colWidths[$idx];
                    $cell = $row[$idx] ?? ['text' => ''];
                    $fillRgb = $this->hexToRgb($cell['fill'] ?? null);
                    if ($fillRgb !== null) {
                        $currentStream .= sprintf("q %.3F %.3F %.3F rg %.2F %.2F %.2F %.2F re f Q\n", $fillRgb[0], $fillRgb[1], $fillRgb[2], $x, $y, $w, $rowHeight);
                    }
                    $currentStream .= sprintf("q 0.4 w 0.65 0.70 0.77 RG %.2F %.2F %.2F %.2F re S Q\n", $x, $y, $w, $rowHeight);

                    $font = ($cell['bold'] ?? false) ? 'F2' : 'F1';
                    $textY = $y + $rowHeight - 10.0;
                    foreach ($cellLines[$idx] as $lineText) {
                        $currentStream .= $this->drawAlignedText($lineText, $x + 3.0, $w - 6.0, $textY, 7.5, $font, $col['align'] ?? 'center', [0.06, 0.09, 0.16]);
                        $textY -= 9.5;
                    }
                    $x += $w;
                }
            }

            $y -= 6.0;
        }

        // Summary boxes (Overall Result, Stats, Grade Legend)
        foreach ($document->summaryBoxes as $box) {
            $line = implode('   |   ', array_map(
                static fn (array $item): string => $item['label'].': '.$item['value'],
                $box['items'],
            ));
            $wrapped = $this->wrapText($line, $contentWidth - 28.0, 7.5);
            $boxH = 18.0 + (count($wrapped) * 10.0);
            if ($y - $boxH < self::MARGIN + self::FOOTER_HEIGHT + 10.0) {
                $startNewPage();
            }
            $y -= $boxH;
            $boxX = self::MARGIN + 8.0;
            $boxW = $contentWidth - 16.0;
            $currentStream .= sprintf("q 0.97 0.98 0.99 rg %.2F %.2F %.2F %.2F re f Q\n", $boxX, $y, $boxW, $boxH);
            $currentStream .= sprintf("q 0.5 w 0.78 0.82 0.88 RG %.2F %.2F %.2F %.2F re S Q\n", $boxX, $y, $boxW, $boxH);
            $currentStream .= $this->drawAlignedText($box['title'], $boxX + 6.0, $boxW - 12.0, $y + $boxH - 12.0, 8.0, 'F2', 'left', [0.1, 0.18, 0.36]);

            $lineY = $y + $boxH - 23.0;
            foreach ($wrapped as $wLine) {
                $currentStream .= $this->drawAlignedText($wLine, $boxX + 6.0, $boxW - 12.0, $lineY, 7.5, 'F1', 'left', [0.15, 0.2, 0.28]);
                $lineY -= 10.0;
            }
            $y -= 6.0;
        }

        // Signatures block
        if ($document->signatures !== []) {
            $sigBlockH = 62.0;
            if ($y - $sigBlockH < self::MARGIN + self::FOOTER_HEIGHT) {
                $startNewPage();
            }
            $y -= $sigBlockH;
            $count = count($document->signatures);
            $slotW = ($contentWidth - 16.0) / $count;
            foreach ($document->signatures as $idx => $sig) {
                $slotX = self::MARGIN + 8.0 + ($idx * $slotW);
                $sigPath = $sig['image_path'] ?? null;
                if ($sigPath !== null && is_file($sigPath)) {
                    $img = $this->loadJpegImage($sigPath, $images, $imageCache);
                    if ($img !== null) {
                        $imgH = 22.0;
                        $imgW = $img['height'] > 0 ? min($slotW - 24.0, $imgH * ($img['width'] / $img['height'])) : 48.0;
                        $imgX = $slotX + (($slotW - $imgW) / 2.0);
                        $currentStream .= sprintf("q %.2F 0 0 %.2F %.2F %.2F cm /%s Do Q\n", $imgW, $imgH, $imgX, $y + 26.0, $img['name']);
                    }
                }
                $lineY = $y + 22.0;
                $currentStream .= sprintf("q 0.6 w 0.25 0.30 0.38 RG %.2F %.2F m %.2F %.2F l S Q\n", $slotX + 18.0, $lineY, $slotX + $slotW - 18.0, $lineY);
                $currentStream .= $this->drawAlignedText($sig['name'], $slotX + 4.0, $slotW - 8.0, $y + 11.0, 8.0, 'F2', 'center', [0.08, 0.11, 0.18]);
                $currentStream .= $this->drawAlignedText($sig['title'], $slotX + 4.0, $slotW - 8.0, $y + 1.0, 7.0, 'F1', 'center', [0.35, 0.42, 0.50]);
            }
        }

        if ($currentStream !== '') {
            $pages[] = $currentStream;
        }

        // Stamp page footers across all pages
        $totalPages = count($pages);
        for ($p = 0; $p < $totalPages; $p++) {
            $footer = $document->footerText !== null ? $document->footerText.' | ' : '';
            $footer .= 'Page '.($p + 1).' of '.$totalPages;
            $pages[$p] .= $this->drawAlignedText($footer, self::MARGIN, $contentWidth, self::MARGIN + 6.0, 7.0, 'F1', 'center', [0.42, 0.47, 0.55]);
        }

        return $this->assemblePdf(array_values($pages), $images, $pageWidth, $pageHeight);
    }

    /**
     * @return array{0: float, 1: float}
     */
    private function pageDimensions(string $paper, string $orientation): array
    {
        [$w, $h] = $paper === 'letter' ? [612.0, 792.0] : [595.28, 841.89];

        return $orientation === 'landscape' ? [$h, $w] : [$w, $h];
    }

    private function drawSecurityBorder(float $pageWidth, float $pageHeight, ?string $theme = null): string
    {
        $outer = self::MARGIN - 12.0;
        $inner = self::MARGIN - 7.0;

        [$outerR, $outerG, $outerB] = $theme === 'teal_slate' ? [0.06, 0.46, 0.43] : [0.12, 0.23, 0.54];
        [$innerR, $innerG, $innerB] = $theme === 'teal_slate' ? [0.28, 0.36, 0.44] : [0.68, 0.54, 0.18];

        return sprintf(
            "q 1.6 w %.2F %.2F %.2F RG %.2F %.2F %.2F %.2F re S Q\n",
            $outerR,
            $outerG,
            $outerB,
            $outer,
            $outer,
            $pageWidth - ($outer * 2),
            $pageHeight - ($outer * 2),
        ).sprintf(
            "q 0.5 w %.2F %.2F %.2F RG %.2F %.2F %.2F %.2F re S Q\n",
            $innerR,
            $innerG,
            $innerB,
            $inner,
            $inner,
            $pageWidth - ($inner * 2),
            $pageHeight - ($inner * 2),
        );
    }

    private function drawWatermark(float $pageWidth, float $pageHeight, string $text): string
    {
        $cx = $pageWidth / 2.0 - 140.0;
        $cy = $pageHeight / 2.0 - 40.0;
        $cos = 0.866;
        $sin = 0.5;

        return sprintf(
            "q 0.90 0.92 0.95 rg BT /F2 34 Tf %.3F %.3F %.3F %.3F %.2F %.2F Tm (%s) Tj ET Q\n",
            $cos,
            $sin,
            -$sin,
            $cos,
            $cx,
            $cy,
            $this->escapePdfText($text),
        );
    }

    private function drawQrCode(string $payload, float $x, float $y, float $boxSize): string
    {
        $matrix = $this->qrGenerator->matrix($payload);
        $count = count($matrix);
        $quiet = 2;
        $totalModules = $count + ($quiet * 2);
        $cell = $boxSize / $totalModules;

        $out = sprintf("q 1 1 1 rg %.2F %.2F %.2F %.2F re f Q\n", $x, $y, $boxSize, $boxSize);
        $out .= sprintf("q 0.4 w 0.78 0.82 0.88 RG %.2F %.2F %.2F %.2F re S Q\n", $x, $y, $boxSize, $boxSize);
        $out .= "q 0.06 0.09 0.16 rg\n";

        foreach ($matrix as $rIdx => $row) {
            foreach ($row as $cIdx => $dark) {
                if (! $dark) {
                    continue;
                }
                $rx = $x + (($cIdx + $quiet) * $cell);
                $ry = $y + $boxSize - (($rIdx + $quiet + 1) * $cell);
                $out .= sprintf("%.2F %.2F %.2F %.2F re f\n", $rx, $ry, $cell, $cell);
            }
        }

        return $out."Q\n";
    }

    /**
     * @param  array{0: float, 1: float, 2: float}  $rgb
     */
    private function drawAlignedText(
        string $text,
        float $boxX,
        float $boxWidth,
        float $y,
        float $fontSize,
        string $font,
        string $align,
        array $rgb,
    ): string {
        $clean = $this->toPdfSafeText($text);
        $approxWidth = $this->estimateWidth($clean, $fontSize, $font === 'F2');
        $x = match ($align) {
            'center' => $boxX + max(0.0, ($boxWidth - $approxWidth) / 2.0),
            'right' => $boxX + max(0.0, $boxWidth - $approxWidth),
            default => $boxX,
        };

        return sprintf(
            "q %.3F %.3F %.3F rg BT /%s %.2F Tf %.2F %.2F Td (%s) Tj ET Q\n",
            $rgb[0],
            $rgb[1],
            $rgb[2],
            $font,
            $fontSize,
            $x,
            $y,
            $this->escapePdfText($clean),
        );
    }

    /**
     * @param  array{0: float, 1: float, 2: float}  $rgb
     */
    private function drawClippedText(
        string $text,
        float $x,
        float $y,
        float $maxWidth,
        float $fontSize,
        string $font,
        array $rgb,
    ): string {
        $lines = $this->wrapText($text, $maxWidth, $fontSize);

        return $this->drawAlignedText($lines[0] ?? '', $x, $maxWidth, $y, $fontSize, $font, 'left', $rgb);
    }

    /**
     * @return list<string>
     */
    public function wrapText(string $text, float $maxWidth, float $fontSize): array
    {
        $clean = $this->toPdfSafeText(trim($text));
        if ($clean === '') {
            return [''];
        }

        $maxChars = max(4, (int) floor($maxWidth / ($fontSize * 0.50)));
        $wrapped = wordwrap($clean, $maxChars, "\n", true);

        return explode("\n", $wrapped);
    }

    private function estimateWidth(string $text, float $fontSize, bool $bold): float
    {
        $factor = $bold ? 0.53 : 0.49;

        return strlen($text) * $fontSize * $factor;
    }

    private function toPdfSafeText(string $text): string
    {
        if (function_exists('iconv')) {
            $converted = @iconv('UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $text);
            if ($converted !== false) {
                return $converted;
            }
        }

        return preg_replace('/[^\x20-\x7E]/', '?', $text) ?? $text;
    }

    private function escapePdfText(string $text): string
    {
        return str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $text);
    }

    /**
     * @return ?array{0: float, 1: float, 2: float}
     */
    private function hexToRgb(?string $hex): ?array
    {
        if ($hex === null || $hex === '') {
            return null;
        }
        $clean = ltrim(trim($hex), '#');
        if (strlen($clean) !== 6) {
            return null;
        }

        return [
            hexdec(substr($clean, 0, 2)) / 255.0,
            hexdec(substr($clean, 2, 2)) / 255.0,
            hexdec(substr($clean, 4, 2)) / 255.0,
        ];
    }

    /**
     * Load any PNG/JPEG/GIF image via GD and normalize into Baseline JPEG bytes for PDF DCTDecode embedding.
     *
     * @param  list<array{name: string, width: int, height: int, data: string}>  $images
     * @param  array<string, array{name: string, width: int, height: int, data: string}>  $cache
     * @return ?array{name: string, width: int, height: int, data: string}
     */
    private function loadJpegImage(string $path, array &$images, array &$cache): ?array
    {
        if (isset($cache[$path])) {
            return $cache[$path];
        }

        if (! extension_loaded('gd')) {
            return null;
        }

        $raw = @file_get_contents($path);
        if ($raw === false) {
            return null;
        }

        $src = @imagecreatefromstring($raw);
        if ($src === false) {
            return null;
        }

        $width = max(1, imagesx($src));
        $height = max(1, imagesy($src));
        $canvas = imagecreatetruecolor($width, $height);
        if ($canvas === false) {
            return null;
        }

        $white = imagecolorallocate($canvas, 255, 255, 255);
        if ($white !== false) {
            imagefilledrectangle($canvas, 0, 0, $width - 1, $height - 1, $white);
        }
        imagecopy($canvas, $src, 0, 0, 0, 0, $width, $height);

        ob_start();
        imagejpeg($canvas, null, 88);
        $jpegBytes = ob_get_clean();

        if (! is_string($jpegBytes) || $jpegBytes === '') {
            return null;
        }

        $entry = [
            'name' => 'Im'.(count($images) + 1),
            'width' => $width,
            'height' => $height,
            'data' => $jpegBytes,
        ];
        $images[] = $entry;
        $cache[$path] = $entry;

        return $entry;
    }

    /**
     * @param  list<string>  $pages
     * @param  list<array{name: string, width: int, height: int, data: string}>  $images
     */
    private function assemblePdf(array $pages, array $images, float $pageWidth, float $pageHeight): string
    {
        $objects = [];
        $nextId = 1;

        $catalogId = $nextId++;
        $pagesId = $nextId++;
        $fontRegularId = $nextId++;
        $fontBoldId = $nextId++;

        $objects[$fontRegularId] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';
        $objects[$fontBoldId] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>';

        $imageXObjectEntries = [];
        foreach ($images as $img) {
            $imgId = $nextId++;
            $len = strlen($img['data']);
            $objects[$imgId] = "<< /Type /XObject /Subtype /Image /Width {$img['width']} /Height {$img['height']} /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length {$len} >>\nstream\n{$img['data']}\nendstream";
            $imageXObjectEntries[] = "/{$img['name']} {$imgId} 0 R";
        }

        $xObjectDict = $imageXObjectEntries !== [] ? ' /XObject << '.implode(' ', $imageXObjectEntries).' >>' : '';
        $resourcesDict = "<< /Font << /F1 {$fontRegularId} 0 R /F2 {$fontBoldId} 0 R >>{$xObjectDict} >>";

        $pageIds = [];
        foreach ($pages as $stream) {
            $contentId = $nextId++;
            $len = strlen($stream);
            $objects[$contentId] = "<< /Length {$len} >>\nstream\n{$stream}\nendstream";

            $pageId = $nextId++;
            $pageIds[] = $pageId;
            $objects[$pageId] = sprintf(
                '<< /Type /Page /Parent %d 0 R /MediaBox [0 0 %.2F %.2F] /Resources %s /Contents %d 0 R >>',
                $pagesId,
                $pageWidth,
                $pageHeight,
                $resourcesDict,
                $contentId,
            );
        }

        $kidsRefs = implode(' ', array_map(static fn (int $id): string => "{$id} 0 R", $pageIds));
        $objects[$pagesId] = sprintf('<< /Type /Pages /Kids [%s] /Count %d >>', $kidsRefs, count($pageIds));
        $objects[$catalogId] = sprintf('<< /Type /Catalog /Pages %d 0 R >>', $pagesId);

        ksort($objects);

        $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $offsets = [0];
        foreach ($objects as $id => $body) {
            $offsets[$id] = strlen($pdf);
            $pdf .= "{$id} 0 obj\n{$body}\nendobj\n";
        }

        $xrefOffset = strlen($pdf);
        $count = count($objects) + 1;
        $pdf .= "xref\n0 {$count}\n0000000000 65535 f \n";
        for ($i = 1; $i < $count; $i++) {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$i] ?? 0);
        }

        $pdf .= "trailer\n<< /Size {$count} /Root {$catalogId} 0 R >>\nstartxref\n{$xrefOffset}\n%%EOF\n";

        return $pdf;
    }
}
