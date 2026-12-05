<?php

namespace App\Domain\Documents\Data;

final readonly class PdfDocumentSpec
{
    /**
     * @param  'a4'|'letter'  $paper
     * @param  'portrait'|'landscape'  $orientation
     * @param  list<array{text: string, size?: int, bold?: bool, align?: 'left'|'center'|'right'}>  $headerLines
     * @param  list<array{text: string, size?: int, bold?: bool, align?: 'left'|'center'|'right'}>  $paragraphs
     * @param  list<list<array{label: string, value: string}>>  $metaRows
     * @param  list<array{
     *     title?: ?string,
     *     columns: list<array{label: string, width: float, align?: 'left'|'center'|'right'}>,
     *     rows: list<list<array{text: string, bold?: bool, fill?: ?string}>>,
     *     repeatHeader?: bool
     * }>  $sections
     * @param  list<array{title: string, items: list<array{label: string, value: string}>}>  $summaryBoxes
     * @param  list<array{name: string, title: string, image_path?: ?string}>  $signatures
     * @param  ?array{payload: string, caption?: string, label?: string}  $qrCode
     */
    public function __construct(
        public string $title,
        public string $paper = 'a4',
        public string $orientation = 'portrait',
        public bool $securityBorder = false,
        public ?string $watermark = null,
        public ?string $logoPath = null,
        public array $headerLines = [],
        public array $metaRows = [],
        public array $sections = [],
        public array $summaryBoxes = [],
        public array $signatures = [],
        public ?array $qrCode = null,
        public ?string $footerText = null,
        public array $paragraphs = [],
        public ?string $borderTheme = null,
    ) {}
}
