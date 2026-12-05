<?php

namespace App\Domain\Documents\Pdf;

use App\Domain\Documents\Data\PdfDocumentSpec;
use App\Domain\Transcripts\QrCodeMatrixGenerator;

final class PdfDocumentHtmlBuilder
{
    public function __construct(
        private readonly QrCodeMatrixGenerator $qrGenerator,
    ) {}

    public function buildHtml(PdfDocumentSpec $doc): string
    {
        $fontFamily = (string) config('academic.pdf.font_family', 'DejaVu Sans');
        $orientation = $doc->orientation === 'landscape' ? 'landscape' : 'portrait';
        $borderColor = $doc->borderTheme === 'teal_slate' ? '#0f766e' : '#1e3a8a';
        $borderCss = $doc->securityBorder
            ? "border: 3px double {$borderColor}; padding: 18px; min-height: 92%;"
            : '';

        $logoHtml = '';
        if ($doc->logoPath !== null && is_file($doc->logoPath)) {
            $dataUri = $this->imageToDataUri($doc->logoPath);
            if ($dataUri !== null) {
                $logoHtml = "<div style=\"text-align:center;margin-bottom:6px;\"><img src=\"{$dataUri}\" style=\"max-height:54px;\" alt=\"Logo\"/></div>";
            }
        }

        $headersHtml = '';
        foreach ($doc->headerLines as $line) {
            $align = $line['align'] ?? 'center';
            $size = $line['size'] ?? 12;
            $weight = ($line['bold'] ?? false) ? '700' : '400';
            $escaped = e($line['text']);
            $headersHtml .= "<div style=\"text-align:{$align};font-size:{$size}pt;font-weight:{$weight};margin-bottom:2px;\">{$escaped}</div>";
        }

        $paragraphsHtml = '';
        foreach ($doc->paragraphs as $para) {
            $align = $para['align'] ?? 'center';
            $size = $para['size'] ?? 10;
            $weight = ($para['bold'] ?? false) ? '700' : '400';
            $paragraphsHtml .= "<p style=\"text-align:{$align};font-size:{$size}pt;font-weight:{$weight};margin:8px 0;\">".e($para['text']).'</p>';
        }

        $metaHtml = '';
        if ($doc->metaRows !== []) {
            $metaHtml .= '<table style="width:100%;border-collapse:collapse;margin:10px 0 8px 0;font-size:9pt;">';
            foreach ($doc->metaRows as $pairRow) {
                $metaHtml .= '<tr>';
                foreach ($pairRow as $item) {
                    $label = e($item['label']);
                    $value = e($item['value']);
                    $metaHtml .= "<td style=\"padding:3px 6px;border:1px solid #cbd5e1;\"><strong>{$label}:</strong> {$value}</td>";
                }
                $metaHtml .= '</tr>';
            }
            $metaHtml .= '</table>';
        }

        $sectionsHtml = '';
        foreach ($doc->sections as $section) {
            if (($section['title'] ?? null) !== null && $section['title'] !== '') {
                $sectionsHtml .= '<div style="font-weight:700;font-size:10pt;margin:10px 0 4px 0;">'.e($section['title']).'</div>';
            }
            $sectionsHtml .= '<table style="width:100%;border-collapse:collapse;font-size:8.5pt;margin-bottom:8px;">';
            $sectionsHtml .= '<thead><tr>';
            foreach ($section['columns'] as $col) {
                $align = $col['align'] ?? 'center';
                $sectionsHtml .= '<th style="border:1px solid #64748b;background:#e2e8f0;padding:4px 5px;text-align:'.$align.';">'.e($col['label']).'</th>';
            }
            $sectionsHtml .= '</tr></thead><tbody>';
            foreach ($section['rows'] as $row) {
                $sectionsHtml .= '<tr>';
                foreach ($row as $colIndex => $cell) {
                    $align = $section['columns'][$colIndex]['align'] ?? 'center';
                    $bold = ($cell['bold'] ?? false) ? 'font-weight:700;' : '';
                    $fill = ($cell['fill'] ?? null) !== null ? 'background:'.e((string) $cell['fill']).';' : '';
                    $sectionsHtml .= "<td style=\"border:1px solid #94a3b8;padding:3px 5px;text-align:{$align};{$bold}{$fill}\">".e($cell['text']).'</td>';
                }
                $sectionsHtml .= '</tr>';
            }
            $sectionsHtml .= '</tbody></table>';
        }

        $summaryHtml = '';
        if ($doc->summaryBoxes !== []) {
            $summaryHtml .= '<div style="margin-top:8px;">';
            foreach ($doc->summaryBoxes as $box) {
                $summaryHtml .= '<div style="border:1px solid #cbd5e1;padding:6px 8px;margin-bottom:6px;font-size:8.5pt;background:#f8fafc;">';
                $summaryHtml .= '<div style="font-weight:700;margin-bottom:3px;">'.e($box['title']).'</div>';
                foreach ($box['items'] as $item) {
                    $summaryHtml .= '<span style="display:inline-block;margin-right:14px;"><strong>'.e($item['label']).':</strong> '.e($item['value']).'</span>';
                }
                $summaryHtml .= '</div>';
            }
            $summaryHtml .= '</div>';
        }

        $qrHtml = '';
        if ($doc->qrCode !== null) {
            $svg = $this->qrGenerator->toSvg($doc->qrCode['payload'], 88, 2);
            $svgDataUri = 'data:image/svg+xml;base64,'.base64_encode($svg);
            $caption = e($doc->qrCode['caption'] ?? '');
            $label = e($doc->qrCode['label'] ?? 'Scan to Verify');
            $qrHtml = "<div style=\"float:right;text-align:center;font-size:7.5pt;margin:6px 0 8px 12px;\"><img src=\"{$svgDataUri}\" width=\"88\" height=\"88\" alt=\"QR\"/><div style=\"font-weight:700;margin-top:2px;\">{$label}</div><div>{$caption}</div></div>";
        }

        $signaturesHtml = '';
        if ($doc->signatures !== []) {
            $signaturesHtml .= '<table style="width:100%;margin-top:24px;border-collapse:collapse;clear:both;"><tr>';
            foreach ($doc->signatures as $sig) {
                $sigImg = '';
                $path = $sig['image_path'] ?? null;
                if ($path !== null && is_file($path)) {
                    $dataUri = $this->imageToDataUri($path);
                    if ($dataUri !== null) {
                        $sigImg = "<div><img src=\"{$dataUri}\" style=\"max-height:36px;\" alt=\"Signature\"/></div>";
                    }
                }
                $name = e($sig['name']);
                $title = e($sig['title']);
                $signaturesHtml .= "<td style=\"text-align:center;vertical-align:bottom;font-size:8.5pt;padding-top:10px;\">{$sigImg}<div style=\"border-top:1px solid #334155;width:150px;margin:4px auto 2px auto;\"></div><strong>{$name}</strong><div style=\"color:#475569;font-size:8pt;\">{$title}</div></td>";
            }
            $signaturesHtml .= '</tr></table>';
        }

        $watermarkHtml = '';
        if ($doc->watermark !== null && $doc->watermark !== '') {
            $watermarkHtml = '<div style="position:fixed;top:42%;left:15%;font-size:44pt;color:rgba(148,163,184,0.16);transform:rotate(-28deg);font-weight:700;z-index:-1;">'.e($doc->watermark).'</div>';
        }

        $footerHtml = $doc->footerText !== null
            ? '<div style="margin-top:12px;font-size:7.5pt;color:#64748b;text-align:center;clear:both;">'.e($doc->footerText).'</div>'
            : '';

        $title = e($doc->title);

        return <<<HTML
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8"/>
<title>{$title}</title>
<style>
@page { size: {$doc->paper} {$orientation}; margin: 14mm; }
body { font-family: '{$fontFamily}', sans-serif; color: #0f172a; margin: 0; font-size: 9.5pt; }
</style>
</head>
<body>
{$watermarkHtml}
<div style="{$borderCss}">
{$logoHtml}
{$headersHtml}
{$paragraphsHtml}
{$metaHtml}
{$qrHtml}
{$sectionsHtml}
{$summaryHtml}
{$signaturesHtml}
{$footerHtml}
</div>
</body>
</html>
HTML;
    }

    private function imageToDataUri(string $path): ?string
    {
        $bytes = file_get_contents($path);
        if ($bytes === false) {
            return null;
        }

        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        $mime = match ($ext) {
            'jpg', 'jpeg' => 'image/jpeg',
            'png' => 'image/png',
            'gif' => 'image/gif',
            'svg' => 'image/svg+xml',
            default => 'application/octet-stream',
        };

        return "data:{$mime};base64,".base64_encode($bytes);
    }
}
