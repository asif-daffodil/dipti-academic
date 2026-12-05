<?php

namespace App\Domain\Documents\Pdf;

use App\Domain\Documents\Contracts\PdfRendererInterface;
use App\Domain\Documents\Data\PdfDocumentSpec;
use RuntimeException;

/**
 * Dompdf PDF renderer adapter compatible with barryvdh/laravel-dompdf in Laravel 13.
 * Delegates cleanly to the bound "dompdf.wrapper" service when available, otherwise falls back
 * only if called directly without the package.
 */
final class DompdfPdfRenderer implements PdfRendererInterface
{
    public function __construct(
        private readonly PdfDocumentHtmlBuilder $htmlBuilder,
    ) {}

    public static function isAvailable(): bool
    {
        return app()->bound('dompdf.wrapper') || class_exists('Dompdf\\Dompdf');
    }

    public function driverName(): string
    {
        return 'dompdf';
    }

    public function render(PdfDocumentSpec $document): string
    {
        $html = $this->htmlBuilder->buildHtml($document);

        if (app()->bound('dompdf.wrapper')) {
            $wrapper = app('dompdf.wrapper');
            if (is_object($wrapper)) {
                $loadHtml = [$wrapper, 'loadHTML'];
                $setPaper = [$wrapper, 'setPaper'];
                $output = [$wrapper, 'output'];
                if (is_callable($loadHtml) && is_callable($setPaper) && is_callable($output)) {
                    $loadHtml($html);
                    $setPaper($document->paper, $document->orientation);

                    return (string) $output();
                }
            }
        }

        $dompdfClass = 'Dompdf\\Dompdf';
        if (class_exists($dompdfClass)) {
            $dompdf = new $dompdfClass;
            $dompdf->loadHtml($html);
            $dompdf->setPaper($document->paper, $document->orientation);
            $dompdf->render();

            return (string) $dompdf->output();
        }

        throw new RuntimeException('Dompdf driver requested, but barryvdh/laravel-dompdf is not installed.');
    }
}
