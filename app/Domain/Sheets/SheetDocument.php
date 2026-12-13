<?php

namespace App\Domain\Sheets;

/**
 * One printable and exportable table. Every module builds this once, and the same content is used
 * for the Excel download and the paper print.
 */
final readonly class SheetDocument
{
    /**
     * @param  string  $name  Download name without extension; also the worksheet name.
     * @param  list<string>  $titles  Centered heading lines.
     * @param  list<array{label: string, align?: 'left'|'center'}>  $columns
     * @param  list<list<string|int|float|null>>  $rows
     * @param  list<string>  $details  Left-aligned lines between the heading and the table.
     * @param  list<array{label: string, span: int}>  $groups  Optional row above the column labels.
     * @param  list<list<string|int|float|null>>  $summaryRows  Emphasised rows directly under the column labels.
     * @param  list<string>  $notes  Lines printed under the table.
     * @param  list<string>  $signatures
     */
    public function __construct(
        public string $name,
        public array $titles,
        public array $columns,
        public array $rows,
        public array $details = [],
        public array $groups = [],
        public array $summaryRows = [],
        public array $notes = [],
        public array $signatures = [],
        public bool $landscape = false,
    ) {}
}
