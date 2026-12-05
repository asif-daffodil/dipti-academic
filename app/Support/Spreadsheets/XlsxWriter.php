<?php

namespace App\Support\Spreadsheets;

use RuntimeException;
use XMLWriter;
use ZipArchive;

/**
 * Zero-dependency OpenXML (.xlsx) workbook writer supporting multiple worksheets,
 * merged cells, styled header rows, explicit column widths, and numeric/string cells.
 */
final class XlsxWriter
{
    /**
     * Write an XLSX archive to binary string.
     *
     * @param  list<array{
     *     name: string,
     *     rows: list<list<array{value: int|float|string|bool|null, style?: int}|int|float|string|bool|null>>,
     *     merges?: list<string>,
     *     column_widths?: array<int, float>,
     *     landscape?: bool
     * }>  $sheets
     */
    public function toBinary(array $sheets): string
    {
        $tempFile = tempnam(sys_get_temp_dir(), 'dipti_xlsx_');
        if ($tempFile === false) {
            throw new RuntimeException('Unable to create temporary XLSX file.');
        }

        $zip = new ZipArchive;
        if ($zip->open($tempFile, ZipArchive::OVERWRITE | ZipArchive::CREATE) !== true) {
            @unlink($tempFile);
            throw new RuntimeException('Unable to open temporary XLSX archive for writing.');
        }

        $zip->addFromString('[Content_Types].xml', $this->buildContentTypesXml(count($sheets)));
        $zip->addFromString('_rels/.rels', $this->buildRootRelsXml());
        $zip->addFromString('xl/workbook.xml', $this->buildWorkbookXml($sheets));
        $zip->addFromString('xl/_rels/workbook.xml.rels', $this->buildWorkbookRelsXml(count($sheets)));
        $zip->addFromString('xl/styles.xml', $this->buildStylesXml());

        foreach ($sheets as $index => $sheet) {
            $sheetNumber = $index + 1;
            $zip->addFromString(
                "xl/worksheets/sheet{$sheetNumber}.xml",
                $this->buildWorksheetXml($sheet),
            );
        }

        $zip->close();

        $binary = file_get_contents($tempFile);
        @unlink($tempFile);

        if ($binary === false) {
            throw new RuntimeException('Unable to read generated XLSX binary.');
        }

        return $binary;
    }

    public static function columnIndexToLetter(int $index): string
    {
        $letter = '';
        $n = $index + 1;
        while ($n > 0) {
            $mod = max(0, min(25, ($n - 1) % 26));
            $letter = chr(65 + $mod).$letter;
            $n = intdiv($n - 1, 26);
        }

        return $letter;
    }

    private function buildContentTypesXml(int $sheetCount): string
    {
        $writer = new XMLWriter;
        $writer->openMemory();
        $writer->startDocument('1.0', 'UTF-8', 'yes');
        $writer->startElement('Types');
        $writer->writeAttribute('xmlns', 'http://schemas.openxmlformats.org/package/2006/content-types');

        $defaults = [
            'rels' => 'application/vnd.openxmlformats-package.relationships+xml',
            'xml' => 'application/xml',
        ];
        foreach ($defaults as $ext => $contentType) {
            $writer->startElement('Default');
            $writer->writeAttribute('Extension', $ext);
            $writer->writeAttribute('ContentType', $contentType);
            $writer->endElement();
        }

        $overrides = [
            '/xl/workbook.xml' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml',
            '/xl/styles.xml' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml',
        ];
        for ($i = 1; $i <= $sheetCount; $i++) {
            $overrides["/xl/worksheets/sheet{$i}.xml"] = 'application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml';
        }

        foreach ($overrides as $partName => $contentType) {
            $writer->startElement('Override');
            $writer->writeAttribute('PartName', $partName);
            $writer->writeAttribute('ContentType', $contentType);
            $writer->endElement();
        }

        $writer->endElement();

        return $writer->outputMemory();
    }

    private function buildRootRelsXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            .'</Relationships>';
    }

    /**
     * @param  list<array{name: string, rows: array<int, mixed>}>  $sheets
     */
    private function buildWorkbookXml(array $sheets): string
    {
        $writer = new XMLWriter;
        $writer->openMemory();
        $writer->startDocument('1.0', 'UTF-8', 'yes');
        $writer->startElement('workbook');
        $writer->writeAttribute('xmlns', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
        $writer->writeAttribute('xmlns:r', 'http://schemas.openxmlformats.org/officeDocument/2006/relationships');
        $writer->startElement('sheets');

        foreach ($sheets as $index => $sheet) {
            $sheetNumber = $index + 1;
            $safeName = $this->sanitizeSheetName($sheet['name']);
            $writer->startElement('sheet');
            $writer->writeAttribute('name', $safeName);
            $writer->writeAttribute('sheetId', (string) $sheetNumber);
            $writer->writeAttribute('r:id', "rId{$sheetNumber}");
            $writer->endElement();
        }

        $writer->endElement();
        $writer->endElement();

        return $writer->outputMemory();
    }

    private function buildWorkbookRelsXml(int $sheetCount): string
    {
        $writer = new XMLWriter;
        $writer->openMemory();
        $writer->startDocument('1.0', 'UTF-8', 'yes');
        $writer->startElement('Relationships');
        $writer->writeAttribute('xmlns', 'http://schemas.openxmlformats.org/package/2006/relationships');

        for ($i = 1; $i <= $sheetCount; $i++) {
            $writer->startElement('Relationship');
            $writer->writeAttribute('Id', "rId{$i}");
            $writer->writeAttribute('Type', 'http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet');
            $writer->writeAttribute('Target', "worksheets/sheet{$i}.xml");
            $writer->endElement();
        }

        $styleRelId = $sheetCount + 1;
        $writer->startElement('Relationship');
        $writer->writeAttribute('Id', "rId{$styleRelId}");
        $writer->writeAttribute('Type', 'http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles');
        $writer->writeAttribute('Target', 'styles.xml');
        $writer->endElement();

        $writer->endElement();

        return $writer->outputMemory();
    }

    /**
     * Style IDs:
     * 0 = Default body text
     * 1 = Centered bold title
     * 2 = Table header (bold, bordered, soft blue-gray fill, centered, wrapped)
     * 3 = Table body bordered (left)
     * 4 = Table body bordered (center)
     * 5 = Highlight / subheader (bold, bordered, light gray fill, center)
     * 6 = Fail highlight (reddish tint fill, bordered, center)
     */
    private function buildStylesXml(): string
    {
        return <<<'XML'
<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">
  <fonts count="3">
    <font><sz val="10"/><name val="Calibri"/></font>
    <font><b/><sz val="11"/><name val="Calibri"/></font>
    <font><b/><sz val="13"/><name val="Calibri"/></font>
  </fonts>
  <fills count="5">
    <fill><patternFill patternType="none"/></fill>
    <fill><patternFill patternType="gray125"/></fill>
    <fill><patternFill patternType="solid"><fgColor rgb="FFE2E8F0"/></patternFill></fill>
    <fill><patternFill patternType="solid"><fgColor rgb="FFF1F5F9"/></patternFill></fill>
    <fill><patternFill patternType="solid"><fgColor rgb="FFFEE2E2"/></patternFill></fill>
  </fills>
  <borders count="2">
    <border><left/><right/><top/><bottom/><diagonal/></border>
    <border>
      <left style="thin"><color rgb="FF94A3B8"/></left>
      <right style="thin"><color rgb="FF94A3B8"/></right>
      <top style="thin"><color rgb="FF94A3B8"/></top>
      <bottom style="thin"><color rgb="FF94A3B8"/></bottom>
      <diagonal/>
    </border>
  </borders>
  <cellStyleXfs count="1">
    <xf numFmtId="0" fontId="0" fillId="0" borderId="0"/>
  </cellStyleXfs>
  <cellXfs count="7">
    <xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>
    <xf numFmtId="0" fontId="2" fillId="0" borderId="0" xfId="0" applyFont="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>
    <xf numFmtId="0" fontId="1" fillId="2" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center" wrapText="1"/></xf>
    <xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyBorder="1" applyAlignment="1"><alignment horizontal="left" vertical="center"/></xf>
    <xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>
    <xf numFmtId="0" fontId="1" fillId="3" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>
    <xf numFmtId="0" fontId="1" fillId="4" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>
  </cellXfs>
</styleSheet>
XML;
    }

    /**
     * @param  array{
     *     name: string,
     *     rows: list<list<array{value: int|float|string|bool|null, style?: int}|int|float|string|bool|null>>,
     *     merges?: list<string>,
     *     column_widths?: array<int, float>,
     *     landscape?: bool
     * }  $sheet
     */
    private function buildWorksheetXml(array $sheet): string
    {
        $writer = new XMLWriter;
        $writer->openMemory();
        $writer->startDocument('1.0', 'UTF-8', 'yes');
        $writer->startElement('worksheet');
        $writer->writeAttribute('xmlns', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');

        if (($sheet['column_widths'] ?? []) !== []) {
            $writer->startElement('cols');
            foreach ($sheet['column_widths'] as $colIndex => $width) {
                $colNum = $colIndex + 1;
                $writer->startElement('col');
                $writer->writeAttribute('min', (string) $colNum);
                $writer->writeAttribute('max', (string) $colNum);
                $writer->writeAttribute('width', (string) $width);
                $writer->writeAttribute('customWidth', '1');
                $writer->endElement();
            }
            $writer->endElement();
        }

        $writer->startElement('sheetData');
        foreach ($sheet['rows'] as $rowIndex => $row) {
            $rowNumber = $rowIndex + 1;
            $writer->startElement('row');
            $writer->writeAttribute('r', (string) $rowNumber);

            foreach ($row as $colIndex => $cell) {
                $cellRef = self::columnIndexToLetter($colIndex).$rowNumber;
                $value = is_array($cell) ? ($cell['value'] ?? null) : $cell;
                $style = is_array($cell) ? ($cell['style'] ?? 0) : 0;

                if ($value === null && $style === 0) {
                    continue;
                }

                $writer->startElement('c');
                $writer->writeAttribute('r', $cellRef);
                if ($style > 0) {
                    $writer->writeAttribute('s', (string) $style);
                }

                if (is_bool($value)) {
                    $writer->writeAttribute('t', 'b');
                    $writer->writeElement('v', $value ? '1' : '0');
                } elseif (is_int($value) || is_float($value)) {
                    $writer->writeElement('v', (string) $value);
                } elseif ($value !== null) {
                    $writer->writeAttribute('t', 'inlineStr');
                    $writer->startElement('is');
                    $writer->writeElement('t', (string) $value);
                    $writer->endElement();
                }

                $writer->endElement();
            }

            $writer->endElement();
        }
        $writer->endElement();

        if (($sheet['merges'] ?? []) !== []) {
            $writer->startElement('mergeCells');
            $writer->writeAttribute('count', (string) count($sheet['merges']));
            foreach ($sheet['merges'] as $mergeRef) {
                $writer->startElement('mergeCell');
                $writer->writeAttribute('ref', $mergeRef);
                $writer->endElement();
            }
            $writer->endElement();
        }

        $writer->startElement('pageSetup');
        $writer->writeAttribute('paperSize', '9'); // A4
        $writer->writeAttribute('orientation', ($sheet['landscape'] ?? false) ? 'landscape' : 'portrait');
        $writer->endElement();

        $writer->endElement();

        return $writer->outputMemory();
    }

    private function sanitizeSheetName(string $name): string
    {
        $clean = str_replace(['\\', '/', '?', '*', ':', '[', ']'], '-', trim($name));
        if ($clean === '') {
            $clean = 'Sheet1';
        }

        return mb_substr($clean, 0, 31);
    }
}
