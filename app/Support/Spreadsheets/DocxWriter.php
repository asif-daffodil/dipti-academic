<?php

namespace App\Support\Spreadsheets;

use RuntimeException;
use XMLWriter;
use ZipArchive;

/**
 * Zero-dependency OpenXML (.docx) writer for formal academic tabulation documents.
 * Supports A4 portrait/landscape orientation, centered headers, bordered tables, merged cells, and signatures.
 */
final class DocxWriter
{
    /**
     * @param  array{
     *     landscape?: bool,
     *     headers: list<array{text: string, align?: 'left'|'center'|'right', bold?: bool, size?: int}>,
     *     table: array{
     *         column_widths_twips: list<int>,
     *         rows: list<array{
     *             header?: bool,
     *             cells: list<array{text: string, bold?: bool, align?: 'left'|'center'|'right', fill?: ?string, grid_span?: int}>
     *         }>
     *     },
     *     signatures: list<string>
     * }  $spec
     */
    public function toBinary(array $spec): string
    {
        $tempFile = tempnam(sys_get_temp_dir(), 'dipti_docx_');
        if ($tempFile === false) {
            throw new RuntimeException('Unable to create temporary DOCX file.');
        }

        $zip = new ZipArchive;
        if ($zip->open($tempFile, ZipArchive::OVERWRITE | ZipArchive::CREATE) !== true) {
            @unlink($tempFile);
            throw new RuntimeException('Unable to open temporary DOCX archive for writing.');
        }

        $zip->addFromString('[Content_Types].xml', $this->contentTypesXml());
        $zip->addFromString('_rels/.rels', $this->rootRelsXml());
        $zip->addFromString('word/_rels/document.xml.rels', $this->documentRelsXml());
        $zip->addFromString('word/styles.xml', $this->stylesXml());
        $zip->addFromString('word/document.xml', $this->documentXml($spec));

        $zip->close();

        $binary = file_get_contents($tempFile);
        @unlink($tempFile);

        if ($binary === false) {
            throw new RuntimeException('Unable to read generated DOCX binary.');
        }

        return $binary;
    }

    private function contentTypesXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            .'<Default Extension="xml" ContentType="application/xml"/>'
            .'<Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/>'
            .'<Override PartName="/word/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.styles+xml"/>'
            .'</Types>';
    }

    private function rootRelsXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="word/document.xml"/>'
            .'</Relationships>';
    }

    private function documentRelsXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            .'</Relationships>';
    }

    private function stylesXml(): string
    {
        return <<<'XML'
<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<w:styles xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main">
  <w:style w:type="paragraph" w:default="1" w:styleId="Normal">
    <w:name w:val="Normal"/>
    <w:rPr><w:rFonts w:ascii="Calibri" w:hAnsi="Calibri"/><w:sz w:val="20"/></w:rPr>
  </w:style>
</w:styles>
XML;
    }

    /**
     * @param  array{
     *     landscape?: bool,
     *     headers: list<array{text: string, align?: 'left'|'center'|'right', bold?: bool, size?: int}>,
     *     table: array{
     *         column_widths_twips: list<int>,
     *         rows: list<array{
     *             header?: bool,
     *             cells: list<array{text: string, bold?: bool, align?: 'left'|'center'|'right', fill?: ?string, grid_span?: int}>
     *         }>
     *     },
     *     signatures: list<string>
     * }  $spec
     */
    private function documentXml(array $spec): string
    {
        $landscape = $spec['landscape'] ?? false;
        // A4 in twips: 11906 x 16838
        $pageWidth = $landscape ? 16838 : 11906;
        $pageHeight = $landscape ? 11906 : 16838;

        $writer = new XMLWriter;
        $writer->openMemory();
        $writer->startDocument('1.0', 'UTF-8', 'yes');
        $writer->startElementNS('w', 'document', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main');
        $writer->startElementNS('w', 'body', null);

        foreach ($spec['headers'] as $header) {
            $this->writeParagraph(
                $writer,
                $header['text'],
                $header['align'] ?? 'center',
                $header['bold'] ?? false,
                ($header['size'] ?? 11) * 2,
                60,
            );
        }

        // Empty spacing paragraph
        $this->writeParagraph($writer, '', 'left', false, 16, 40);

        // Main tabulation table
        $writer->startElementNS('w', 'tbl', null);
        $writer->startElementNS('w', 'tblPr', null);
        $writer->startElementNS('w', 'tblW', null);
        $writer->writeAttribute('w:w', '5000');
        $writer->writeAttribute('w:type', 'pct');
        $writer->endElement();
        $writer->startElementNS('w', 'tblBorders', null);
        foreach (['top', 'left', 'bottom', 'right', 'insideH', 'insideV'] as $edge) {
            $writer->startElementNS('w', $edge, null);
            $writer->writeAttribute('w:val', 'single');
            $writer->writeAttribute('w:sz', '6');
            $writer->writeAttribute('w:space', '0');
            $writer->writeAttribute('w:color', '475569');
            $writer->endElement();
        }
        $writer->endElement();
        $writer->endElement();

        $writer->startElementNS('w', 'tblGrid', null);
        foreach ($spec['table']['column_widths_twips'] as $colWidth) {
            $writer->startElementNS('w', 'gridCol', null);
            $writer->writeAttribute('w:w', (string) $colWidth);
            $writer->endElement();
        }
        $writer->endElement();

        foreach ($spec['table']['rows'] as $row) {
            $writer->startElementNS('w', 'tr', null);
            if ($row['header'] ?? false) {
                $writer->startElementNS('w', 'trPr', null);
                $writer->startElementNS('w', 'tblHeader', null);
                $writer->endElement();
                $writer->endElement();
            }

            foreach ($row['cells'] as $cell) {
                $writer->startElementNS('w', 'tc', null);
                $writer->startElementNS('w', 'tcPr', null);
                if (($cell['grid_span'] ?? 1) > 1) {
                    $writer->startElementNS('w', 'gridSpan', null);
                    $writer->writeAttribute('w:val', (string) $cell['grid_span']);
                    $writer->endElement();
                }
                if (($cell['fill'] ?? null) !== null) {
                    $writer->startElementNS('w', 'shd', null);
                    $writer->writeAttribute('w:val', 'clear');
                    $writer->writeAttribute('w:color', 'auto');
                    $writer->writeAttribute('w:fill', ltrim((string) $cell['fill'], '#'));
                    $writer->endElement();
                }
                $writer->startElementNS('w', 'vAlign', null);
                $writer->writeAttribute('w:val', 'center');
                $writer->endElement();
                $writer->endElement();

                $this->writeParagraph(
                    $writer,
                    $cell['text'],
                    $cell['align'] ?? 'center',
                    $cell['bold'] ?? false,
                    18,
                    30,
                );
                $writer->endElement();
            }

            $writer->endElement();
        }
        $writer->endElement();

        if ($spec['signatures'] !== []) {
            $this->writeParagraph($writer, '', 'left', false, 20, 200);
            $this->writeSignatureTable($writer, $spec['signatures']);
        }

        // Section properties (A4 + margins)
        $writer->startElementNS('w', 'sectPr', null);
        $writer->startElementNS('w', 'pgSz', null);
        $writer->writeAttribute('w:w', (string) $pageWidth);
        $writer->writeAttribute('w:h', (string) $pageHeight);
        if ($landscape) {
            $writer->writeAttribute('w:orient', 'landscape');
        }
        $writer->endElement();
        $writer->startElementNS('w', 'pgMar', null);
        $writer->writeAttribute('w:top', '720');
        $writer->writeAttribute('w:right', '720');
        $writer->writeAttribute('w:bottom', '720');
        $writer->writeAttribute('w:left', '720');
        $writer->endElement();
        $writer->endElement();

        $writer->endElement();
        $writer->endElement();

        return $writer->outputMemory();
    }

    private function writeParagraph(
        XMLWriter $writer,
        string $text,
        string $align,
        bool $bold,
        int $halfPoints,
        int $spacingAfter,
    ): void {
        $writer->startElementNS('w', 'p', null);
        $writer->startElementNS('w', 'pPr', null);
        $writer->startElementNS('w', 'jc', null);
        $writer->writeAttribute('w:val', $align);
        $writer->endElement();
        $writer->startElementNS('w', 'spacing', null);
        $writer->writeAttribute('w:before', '20');
        $writer->writeAttribute('w:after', (string) $spacingAfter);
        $writer->endElement();
        $writer->endElement();

        $writer->startElementNS('w', 'r', null);
        $writer->startElementNS('w', 'rPr', null);
        if ($bold) {
            $writer->startElementNS('w', 'b', null);
            $writer->endElement();
        }
        $writer->startElementNS('w', 'sz', null);
        $writer->writeAttribute('w:val', (string) $halfPoints);
        $writer->endElement();
        $writer->endElement();

        $writer->startElementNS('w', 't', null);
        $writer->writeAttribute('xml:space', 'preserve');
        $writer->text($text);
        $writer->endElement();

        $writer->endElement();
        $writer->endElement();
    }

    /**
     * @param  list<string>  $signatures
     */
    private function writeSignatureTable(XMLWriter $writer, array $signatures): void
    {
        $writer->startElementNS('w', 'tbl', null);
        $writer->startElementNS('w', 'tblPr', null);
        $writer->startElementNS('w', 'tblW', null);
        $writer->writeAttribute('w:w', '5000');
        $writer->writeAttribute('w:type', 'pct');
        $writer->endElement();
        $writer->startElementNS('w', 'tblBorders', null);
        foreach (['top', 'left', 'bottom', 'right', 'insideH', 'insideV'] as $edge) {
            $writer->startElementNS('w', $edge, null);
            $writer->writeAttribute('w:val', 'none');
            $writer->endElement();
        }
        $writer->endElement();
        $writer->endElement();

        $writer->startElementNS('w', 'tr', null);
        foreach ($signatures as $sig) {
            $writer->startElementNS('w', 'tc', null);
            $this->writeParagraph($writer, '_____________________', 'center', false, 18, 20);
            $this->writeParagraph($writer, $sig, 'center', true, 18, 20);
            $writer->endElement();
        }
        $writer->endElement();
        $writer->endElement();
    }
}
