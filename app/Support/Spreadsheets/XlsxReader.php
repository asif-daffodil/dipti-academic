<?php

namespace App\Support\Spreadsheets;

use RuntimeException;
use SimpleXMLElement;
use ZipArchive;

class XlsxReader
{
    private ZipArchive $zip;

    /** @var list<string> */
    private array $sharedStrings = [];

    /** @var array<string, string> */
    private array $sheetTargets = [];

    public function __construct(string $path)
    {
        if (! is_file($path)) {
            throw new RuntimeException("XLSX file not found at [{$path}].");
        }

        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            throw new RuntimeException("Unable to open XLSX archive [{$path}].");
        }

        $this->zip = $zip;
        $this->loadSharedStrings();
        $this->loadWorkbookSheets();
    }

    public function __destruct()
    {
        $this->zip->close();
    }

    /**
     * @return list<string>
     */
    public function sheetNames(): array
    {
        return array_keys($this->sheetTargets);
    }

    /**
     * Read non-empty rows of a worksheet keyed by 1-based row index and column letter.
     *
     * @return array<int, array<string, int|float|string|bool|null>>
     */
    public function readSheet(string $sheetName, int $maxRow = 5000): array
    {
        if (! array_key_exists($sheetName, $this->sheetTargets)) {
            throw new RuntimeException("Worksheet [{$sheetName}] not found in workbook.");
        }

        $xmlContent = $this->zip->getFromName($this->sheetTargets[$sheetName]);
        if ($xmlContent === false) {
            throw new RuntimeException("Unable to read XML for worksheet [{$sheetName}].");
        }

        $xml = simplexml_load_string($xmlContent);
        if (! $xml instanceof SimpleXMLElement) {
            throw new RuntimeException("Invalid XML in worksheet [{$sheetName}].");
        }

        $rows = [];
        $sheetData = $xml->sheetData ?? null;
        if (! $sheetData instanceof SimpleXMLElement) {
            return [];
        }

        foreach ($sheetData->row as $rowNode) {
            $rowNumber = (int) ($rowNode['r'] ?? 0);
            if ($rowNumber <= 0 || $rowNumber > $maxRow) {
                continue;
            }

            $rowCells = [];
            foreach ($rowNode->c as $cellNode) {
                $ref = (string) ($cellNode['r'] ?? '');
                $col = preg_replace('/\d+/', '', $ref) ?? '';
                if ($col === '') {
                    continue;
                }

                $value = $this->extractCellValue($cellNode);
                if ($value !== null && $value !== '') {
                    $rowCells[$col] = $value;
                }
            }

            if ($rowCells !== []) {
                $rows[$rowNumber] = $rowCells;
            }
        }

        return $rows;
    }

    /**
     * Read rows as dense 0-indexed column arrays for header/column position analysis.
     *
     * @return array<int, list<int|float|string|bool|null>>
     */
    public function readSheetAsIndexedRows(string $sheetName, int $maxRow = 5000): array
    {
        $rows = $this->readSheet($sheetName, $maxRow);
        $indexed = [];

        foreach ($rows as $rowNumber => $cols) {
            $maxColIndex = 0;
            $colValues = [];
            foreach ($cols as $colLetters => $value) {
                $colIdx = self::columnLetterToIndex($colLetters);
                $maxColIndex = max($maxColIndex, $colIdx);
                $colValues[$colIdx] = $value;
            }

            $dense = [];
            for ($i = 0; $i <= $maxColIndex; $i++) {
                $dense[] = $colValues[$i] ?? null;
            }
            $indexed[$rowNumber] = $dense;
        }

        return $indexed;
    }

    public static function columnLetterToIndex(string $letters): int
    {
        $letters = strtoupper($letters);
        $index = 0;
        $length = strlen($letters);
        for ($i = 0; $i < $length; $i++) {
            $index = ($index * 26) + (ord($letters[$i]) - ord('A') + 1);
        }

        return $index - 1;
    }

    private function loadSharedStrings(): void
    {
        $xmlContent = $this->zip->getFromName('xl/sharedStrings.xml');
        if ($xmlContent === false) {
            return;
        }

        $xml = simplexml_load_string($xmlContent);
        if (! $xml instanceof SimpleXMLElement) {
            return;
        }

        foreach ($xml->si as $si) {
            if (isset($si->t)) {
                $this->sharedStrings[] = (string) $si->t;

                continue;
            }

            $combined = '';
            foreach ($si->r as $run) {
                $combined .= (string) ($run->t ?? '');
            }
            $this->sharedStrings[] = $combined;
        }
    }

    private function loadWorkbookSheets(): void
    {
        $wbContent = $this->zip->getFromName('xl/workbook.xml');
        $relsContent = $this->zip->getFromName('xl/_rels/workbook.xml.rels');

        if ($wbContent === false || $relsContent === false) {
            throw new RuntimeException('Workbook metadata missing from XLSX archive.');
        }

        $wbXml = simplexml_load_string($wbContent);
        $relsXml = simplexml_load_string($relsContent);

        if (! $wbXml instanceof SimpleXMLElement || ! $relsXml instanceof SimpleXMLElement) {
            throw new RuntimeException('Invalid workbook XML in XLSX archive.');
        }

        $rels = [];
        foreach ($relsXml->Relationship as $rel) {
            $id = (string) $rel['Id'];
            $target = ltrim((string) $rel['Target'], '/');
            if (! str_starts_with($target, 'xl/')) {
                $target = 'xl/'.$target;
            }
            $rels[$id] = $target;
        }

        $relNs = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
        foreach ($wbXml->sheets->sheet as $sheet) {
            $name = (string) $sheet['name'];
            $attrs = $sheet->attributes($relNs);
            $rId = (string) ($attrs['id'] ?? '');
            if ($name !== '' && isset($rels[$rId])) {
                $this->sheetTargets[$name] = $rels[$rId];
            }
        }
    }

    private function extractCellValue(SimpleXMLElement $cellNode): int|float|string|bool|null
    {
        $type = (string) ($cellNode['t'] ?? 'n');

        if ($type === 'inlineStr') {
            return isset($cellNode->is->t) ? (string) $cellNode->is->t : null;
        }

        if (! isset($cellNode->v)) {
            return null;
        }

        $raw = (string) $cellNode->v;

        return match ($type) {
            's' => $this->sharedStrings[(int) $raw] ?? null,
            'str', 'e' => $raw,
            'b' => $raw === '1',
            default => $this->castNumber($raw),
        };
    }

    private function castNumber(string $raw): int|float|string
    {
        if (! is_numeric($raw)) {
            return $raw;
        }

        $floatVal = (float) $raw;
        if ((float) ((int) $floatVal) === $floatVal && ! str_contains($raw, '.')) {
            return (int) $raw;
        }

        return $floatVal;
    }
}
