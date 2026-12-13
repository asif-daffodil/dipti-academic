import type { ClipboardEvent, KeyboardEvent } from 'react';
import { cn } from '@/lib/utils';

/**
 * One cell of a mark sheet. Enter and the arrow keys move up and down the column, and a block copied
 * from Excel or Google Sheets is handed over as rows of values starting at this cell.
 */
export function MarkInput({
    label,
    row,
    column,
    value,
    invalid,
    onChange,
    onPasteBlock,
}: {
    label: string;
    row: number;
    column: number;
    value: string;
    invalid: boolean;
    onChange: (value: string) => void;
    onPasteBlock: (block: string[][]) => void;
}) {
    const move = (event: KeyboardEvent<HTMLInputElement>) => {
        const step = { Enter: 1, ArrowDown: 1, ArrowUp: -1 }[event.key];

        if (step) {
            event.preventDefault();
            event.currentTarget
                .closest('table')
                ?.querySelector<HTMLInputElement>(
                    `[data-cell="${row + step}-${column}"]`,
                )
                ?.focus();
        }
    };

    const paste = (event: ClipboardEvent<HTMLInputElement>) => {
        const text = event.clipboardData.getData('text/plain').trimEnd();

        if (/[\t\n]/.test(text)) {
            event.preventDefault();
            onPasteBlock(
                text
                    .split(/\r?\n/)
                    .map((line) =>
                        line.split('\t').map((value) => value.trim()),
                    ),
            );
        }
    };

    return (
        <input
            data-cell={`${row}-${column}`}
            aria-label={label}
            aria-invalid={invalid}
            inputMode="decimal"
            autoComplete="off"
            value={value}
            onFocus={(event) => event.target.select()}
            onChange={(event) => onChange(event.target.value)}
            onKeyDown={move}
            onPaste={paste}
            className={cn(
                'h-9 w-full min-w-16 rounded-md border bg-background text-center tabular-nums outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50',
                invalid && 'border-red-600 bg-red-500/10',
            )}
        />
    );
}
