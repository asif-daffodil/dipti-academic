<?php

use App\Domain\Grading\Data\SubjectResult;
use App\Domain\Grading\OverallResultCalculator;
use App\Domain\Grading\SubjectResultCalculator;
use App\Models\AssessmentScheme;
use Database\Seeders\AssessmentSchemeSeeder;
use Tests\Support\XlsxReader;

function resolveResultWorkbookPath(): string
{
    $candidates = [
        base_path('docs/samples/result-sheet.xlsx'),
        dirname(base_path()).DIRECTORY_SEPARATOR.'result-sheet.xlsx',
    ];

    foreach ($candidates as $candidate) {
        if (is_file($candidate)) {
            return $candidate;
        }
    }

    throw new RuntimeException('Sample workbook result-sheet.xlsx not found in docs/samples/ or parent workspace.');
}

function isStudentIdCell(mixed $value): bool
{
    return is_string($value) && (bool) preg_match('/^(DSE|DWEC|CWEC|DHNE|CHNE|06-|BTEB)/', trim($value));
}

/**
 * Index student rows from a worksheet by trimmed Student ID.
 *
 * @return array<string, array<string, int|float|string|bool|null>>
 */
function indexSheetByStudentId(XlsxReader $reader, string $sheetName, int $startRow): array
{
    $rows = $reader->readSheet($sheetName, 80);
    $indexed = [];

    foreach ($rows as $rowNum => $row) {
        if ($rowNum < $startRow) {
            continue;
        }

        $id = $row['A'] ?? null;
        if (! isStudentIdCell($id)) {
            continue;
        }

        $indexed[trim((string) $id)] = $row;
    }

    return $indexed;
}

describe('Golden tests against result-sheet.xlsx cached values', function () {
    beforeEach(function () {
        $this->seed(AssessmentSchemeSeeder::class);
        $this->reader = new XlsxReader(resolveResultWorkbookPath());
        $this->subjectCalculator = new SubjectResultCalculator;
        $this->overallCalculator = new OverallResultCalculator;
        $this->legacyScheme = AssessmentScheme::query()->where('code', 'legacy-2019')->firstOrFail();
    });

    it('reproduces total and grade for every student in Java script', function () {
        $rows = indexSheetByStudentId($this->reader, 'Java script', 11);
        expect(count($rows))->toBe(24);

        foreach ($rows as $studentId => $row) {
            $marks = [
                'attendance' => $row['C'] ?? 0,
                'viva' => $row['D'] ?? 0,
                'final_exam' => $row['G'] ?? 0,
                'assignment' => $row['H'] ?? 0,
            ];
            if (isset($row['M']) && is_string($row['M'])) {
                $marks['status'] = $row['M'];
            }

            $result = $this->subjectCalculator->calculate($this->legacyScheme, $marks);

            expect($result->groupTotals['cw']->percentage)->toBe((float) ($row['E'] ?? 0), "CW% mismatch for {$studentId}")
                ->and($result->groupTotals['cw']->weightedScore)->toBe((float) ($row['F'] ?? 0), "CW weighted mismatch for {$studentId}")
                ->and($result->groupTotals['se']->weightedScore)->toBe((float) ($row['J'] ?? 0), "SE weighted mismatch for {$studentId}")
                ->and($result->total)->toBe((float) ($row['K'] ?? 0), "Total mismatch for {$studentId}")
                ->and(strtolower($result->grade))->toBe(strtolower((string) $row['L']), "Grade mismatch for {$studentId}");
        }
    });

    it('reproduces total and grade for every student in Oracle', function () {
        $rows = indexSheetByStudentId($this->reader, 'Oracle', 12);
        expect(count($rows))->toBe(13);

        foreach ($rows as $studentId => $row) {
            $marks = [
                'attendance' => $row['C'] ?? 0,
                'viva' => $row['D'] ?? 0,
                'final_exam' => $row['G'] ?? 0,
                'assignment' => $row['H'] ?? 0,
            ];
            if (isset($row['M']) && is_string($row['M'])) {
                $marks['status'] = $row['M'];
            }

            $result = $this->subjectCalculator->calculate($this->legacyScheme, $marks);

            expect($result->groupTotals['cw']->percentage)->toBe((float) ($row['E'] ?? 0), "CW% mismatch for {$studentId}")
                ->and($result->groupTotals['cw']->weightedScore)->toBe((float) ($row['F'] ?? 0), "CW weighted mismatch for {$studentId}")
                ->and($result->groupTotals['se']->weightedScore)->toBe((float) ($row['J'] ?? 0), "SE weighted mismatch for {$studentId}")
                ->and($result->total)->toBe((float) ($row['K'] ?? 0), "Total mismatch for {$studentId}")
                ->and(strtolower($result->grade))->toBe(strtolower((string) $row['L']), "Grade mismatch for {$studentId}");
        }
    });

    it('reproduces total and grade for every student in Android Apps using java-android variant', function () {
        $androidScheme = AssessmentScheme::query()->where('code', 'legacy-2019-java-android')->firstOrFail();
        $rows = indexSheetByStudentId($this->reader, 'Android Apps', 12);
        expect(count($rows))->toBe(14);

        foreach ($rows as $studentId => $row) {
            $marks = [
                'attendance' => $row['C'] ?? 0,
                'viva' => $row['D'] ?? 0,
                'final_exam' => $row['G'] ?? 0,
                'assignment' => $row['H'] ?? 0,
            ];
            if (isset($row['M']) && is_string($row['M'])) {
                $marks['status'] = $row['M'];
            }

            $result = $this->subjectCalculator->calculate($androidScheme, $marks);

            expect($result->groupTotals['cw']->percentage)->toBe((float) ($row['E'] ?? 0), "CW% mismatch for {$studentId}")
                ->and($result->groupTotals['cw']->weightedScore)->toBe((float) ($row['F'] ?? 0), "CW weighted mismatch for {$studentId}")
                ->and($result->groupTotals['se']->weightedScore)->toBe((float) ($row['J'] ?? 0), "SE weighted mismatch for {$studentId}")
                ->and($result->total)->toBe((float) ($row['K'] ?? 0), "Total mismatch for {$studentId}")
                ->and(strtolower($result->grade))->toBe(strtolower((string) $row['L']), "Grade mismatch for {$studentId}");
        }
    });

    it('reproduces Grand Total, Average, and Grade for every student in Final Result-DSE (J)', function () {
        $subjectSheets = [
            'bac' => [
                'rows' => indexSheetByStudentId($this->reader, 'BAC', 12),
                'scheme' => $this->legacyScheme->variant('bac'),
                'type' => '3cw',
                'fallback_cols' => ['C', 'D', 'E', 'F'],
            ],
            'web_design' => [
                'rows' => indexSheetByStudentId($this->reader, 'Web Des', 12),
                'scheme' => $this->legacyScheme->variant('web-design'),
                'type' => '3cw',
                'fallback_cols' => ['G', 'H', 'I', 'J'],
            ],
            'oracle' => [
                'rows' => indexSheetByStudentId($this->reader, 'Oracle', 12),
                'scheme' => $this->legacyScheme,
                'type' => '2cw',
                'fallback_cols' => ['K', 'L', 'M', 'N'],
            ],
            'javascript' => [
                'rows' => indexSheetByStudentId($this->reader, 'Java script', 11),
                'scheme' => $this->legacyScheme,
                'type' => '2cw',
                'fallback_cols' => ['O', 'P', 'Q', 'R'],
            ],
            // Note: Final Result-DSE (J) row 9 labels Bootstrap 25/75, but underlying cached values use 35/65 (documented in LEGACY-DISCREPANCIES.md).
            'bootstrap' => [
                'rows' => indexSheetByStudentId($this->reader, 'Bootstrap', 11),
                'scheme' => $this->legacyScheme->variant('bootstrap-35-65'),
                'type' => '2cw',
                'fallback_cols' => ['S', 'T', 'U', 'V'],
            ],
            'java' => [
                'rows' => indexSheetByStudentId($this->reader, 'JAVA', 12),
                'scheme' => $this->legacyScheme->variant('java'),
                'type' => '2cw',
                'fallback_cols' => ['W', 'X', 'Y', 'Z'],
            ],
            'android' => [
                'rows' => indexSheetByStudentId($this->reader, 'Android Apps', 12),
                'scheme' => $this->legacyScheme->variant('java-android'),
                'type' => '2cw',
                'fallback_cols' => ['AA', 'AB', 'AC', 'AD'],
            ],
            'project' => [
                'rows' => indexSheetByStudentId($this->reader, 'Project -DSE (JAVA TRACK)', 10),
                'scheme' => $this->legacyScheme->variant('project'),
                'type' => 'project',
                'fallback_cols' => [null, null, 'AE', 'AF'],
            ],
        ];

        $tabRows = indexSheetByStudentId($this->reader, 'Final Result-DSE (J)', 10);
        expect(count($tabRows))->toBe(14);

        foreach ($tabRows as $studentId => $tabRow) {
            $subjectResults = [];

            foreach ($subjectSheets as $subKey => $cfg) {
                if (isset($cfg['rows'][$studentId])) {
                    $sRow = $cfg['rows'][$studentId];
                    $marks = match ($cfg['type']) {
                        '3cw' => [
                            'attendance' => $sRow['C'] ?? 0,
                            'mid' => $sRow['D'] ?? 0,
                            'viva' => $sRow['E'] ?? 0,
                            'final_exam' => $sRow['H'] ?? 0,
                            'assignment' => $sRow['I'] ?? 0,
                        ],
                        '2cw' => [
                            'attendance' => $sRow['C'] ?? 0,
                            'viva' => $sRow['D'] ?? 0,
                            'final_exam' => $sRow['G'] ?? 0,
                            'assignment' => $sRow['H'] ?? 0,
                        ],
                        'project' => [
                            'project' => $sRow['C'] ?? 0,
                        ],
                    };
                    if ($cfg['type'] === '3cw' && isset($sRow['N']) && is_string($sRow['N'])) {
                        $marks['status'] = $sRow['N'];
                    } elseif ($cfg['type'] === '2cw' && isset($sRow['M']) && is_string($sRow['M'])) {
                        $marks['status'] = $sRow['M'];
                    } elseif ($cfg['type'] === 'project' && isset($sRow['E']) && is_string($sRow['E'])) {
                        $marks['status'] = $sRow['E'];
                    }

                    $subjectResults[] = $this->subjectCalculator->calculate($cfg['scheme'], $marks);
                } else {
                    // Carryover student (DSE-181264-14(J)) completed 1st-semester subjects in Batch 64.
                    [, , $totCol, $grCol] = $cfg['fallback_cols'];
                    $tot = (float) ($tabRow[$totCol] ?? 0);
                    $gr = (string) ($tabRow[$grCol] ?? 'Fail');
                    $subjectResults[] = new SubjectResult([], [], $tot, $gr, strtolower($gr) !== 'fail', []);
                }
            }

            $overall = $this->overallCalculator->calculate($this->legacyScheme, $subjectResults);

            expect($overall->grandTotal)->toBe((float) ($tabRow['AG'] ?? 0), "Grand Total mismatch for {$studentId}")
                ->and(abs($overall->average - (float) ($tabRow['AH'] ?? 0)))->toBeLessThan(1e-9, "Average mismatch for {$studentId}")
                ->and(strtoupper($overall->grade))->toBe(strtoupper((string) $tabRow['AI']), "Grade mismatch for {$studentId}");
        }
    });

    it('reproduces Grand Total, Average, and Grade for every student in Final Result-DWEC, CWEC', function () {
        $subjectSheets = [
            'bac' => [
                'rows' => indexSheetByStudentId($this->reader, 'BAC', 12),
                'scheme' => $this->legacyScheme->variant('bac'),
                'type' => '3cw',
            ],
            'web_design' => [
                'rows' => indexSheetByStudentId($this->reader, 'Web Des', 12),
                'scheme' => $this->legacyScheme->variant('web-design'),
                'type' => '3cw',
            ],
            'javascript' => [
                'rows' => indexSheetByStudentId($this->reader, 'Java script', 11),
                'scheme' => $this->legacyScheme,
                'type' => '2cw',
            ],
            // Note: Final Result-DWEC, CWEC row 9 labels subjects 25/75, but underlying cached values use 35/65.
            'bootstrap' => [
                'rows' => indexSheetByStudentId($this->reader, 'Bootstrap', 11),
                'scheme' => $this->legacyScheme->variant('bootstrap-35-65'),
                'type' => '2cw',
            ],
            'web_dev' => [
                'rows' => indexSheetByStudentId($this->reader, 'Web Dev', 13),
                'scheme' => $this->legacyScheme->variant('web-dev-cms-gd'),
                'type' => '3cw',
            ],
            'cms' => [
                'rows' => indexSheetByStudentId($this->reader, 'CMS', 12),
                'scheme' => $this->legacyScheme->variant('web-dev-cms-gd'),
                'type' => '3cw',
            ],
            'graphic_design' => [
                'rows' => indexSheetByStudentId($this->reader, 'Graphic design', 12),
                'scheme' => $this->legacyScheme->variant('web-dev-cms-gd'),
                'type' => '3cw',
            ],
            'project' => [
                'rows' => indexSheetByStudentId($this->reader, 'Project -DWEC', 10),
                'scheme' => $this->legacyScheme->variant('project'),
                'type' => 'project',
            ],
        ];

        $tabRows = indexSheetByStudentId($this->reader, 'Final Result-DWEC, CWEC', 10);
        expect(count($tabRows))->toBe(11);

        foreach ($tabRows as $studentId => $tabRow) {
            $subjectResults = [];

            foreach ($subjectSheets as $cfg) {
                $sRow = $cfg['rows'][$studentId];
                $marks = match ($cfg['type']) {
                    '3cw' => [
                        'attendance' => $sRow['C'] ?? 0,
                        'mid' => $sRow['D'] ?? 0,
                        'viva' => $sRow['E'] ?? 0,
                        'final_exam' => $sRow['H'] ?? 0,
                        'assignment' => $sRow['I'] ?? 0,
                    ],
                    '2cw' => [
                        'attendance' => $sRow['C'] ?? 0,
                        'viva' => $sRow['D'] ?? 0,
                        'final_exam' => $sRow['G'] ?? 0,
                        'assignment' => $sRow['H'] ?? 0,
                    ],
                    'project' => [
                        'project' => $sRow['C'] ?? 0,
                    ],
                };
                if ($cfg['type'] === '3cw' && isset($sRow['N']) && is_string($sRow['N'])) {
                    $marks['status'] = $sRow['N'];
                } elseif ($cfg['type'] === '2cw' && isset($sRow['M']) && is_string($sRow['M'])) {
                    $marks['status'] = $sRow['M'];
                } elseif ($cfg['type'] === 'project' && isset($sRow['E']) && is_string($sRow['E'])) {
                    $marks['status'] = $sRow['E'];
                }

                $subjectResults[] = $this->subjectCalculator->calculate($cfg['scheme'], $marks);
            }

            $overall = $this->overallCalculator->calculate($this->legacyScheme, $subjectResults);

            expect($overall->grandTotal)->toBe((float) ($tabRow['AG'] ?? 0), "Grand Total mismatch for {$studentId}")
                ->and(abs($overall->average - (float) ($tabRow['AH'] ?? 0)))->toBeLessThan(1e-9, "Average mismatch for {$studentId}")
                ->and(strtoupper($overall->grade))->toBe(strtoupper((string) $tabRow['AI']), "Grade mismatch for {$studentId}");
        }
    });
});
