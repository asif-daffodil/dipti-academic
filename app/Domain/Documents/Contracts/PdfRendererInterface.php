<?php

namespace App\Domain\Documents\Contracts;

use App\Domain\Documents\Data\PdfDocumentSpec;

interface PdfRendererInterface
{
    /**
     * Render a structured document specification to raw PDF binary bytes.
     */
    public function render(PdfDocumentSpec $document): string;

    /**
     * Driver identifier (e.g. 'dompdf' or 'pure_php').
     */
    public function driverName(): string;
}
