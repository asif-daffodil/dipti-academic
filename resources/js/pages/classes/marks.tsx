import { Head, router } from '@inertiajs/react';
import { CheckCircle2, LockOpen, Save, Send, Undo2 } from 'lucide-react';
import { useRef, useState } from 'react';
import type { ClipboardEvent, KeyboardEvent } from 'react';
import { ClassHeader } from '@/components/class-header';
import { EmptyState } from '@/components/data-table';
import { SheetTools } from '@/components/sheet-tools';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { cn } from '@/lib/utils';
import {
    demo as marksDemo,
    importMethod as marksImport,
    save as saveMarks,
    transition as transitionMarks,
} from '@/routes/marks';
import { index as classesIndex } from '@/routes/offerings';
import { show as printSheet, xlsx as sheetXlsx } from '@/routes/tabulations';
import type { ClassHeaderData } from '@/types/classes';

type Component = {
    key: string;
    label: string;
    max: number;
    source: 'attendance' | 'mid' | null;
};

type MarkRow = {
    enrollment_id: number;
    student_code: string;
    student_name: string;
    left_as: string | null;
    status_code: string | null;
    scores: Record<string, number | string | null>;
    total: number | null;
    grade: string | null;
    passed: boolean | null;
};

type MarksPageProps = {
    classHeader: ClassHeaderData;
    sheet: {
        id: number;
        exam: 'mid' | 'final';
        status: string;
        label: string;
        note: string | null;
        last_change: string | null;
    };
    components: Component[];
    totalMax: number;
    totalIsSum: boolean;
    codes: string[];
    rows: MarkRow[];
    abilities: {
        canEdit: boolean;
        canSubmit: boolean;
        canAccept: boolean;
        canReturn: boolean;
        canUnlock: boolean;
    };
};

type Cells = Record<string, string>;
type Action = 'submit' | 'accept' | 'return' | 'unlock';

const cellKey = (enrollmentId: number, component: string) =>
    `${enrollmentId}:${component}`;

const cellsFrom = (rows: MarkRow[], components: Component[]): Cells =>
    Object.fromEntries(
        rows.flatMap((row) =>
            components.map((component) => [
                cellKey(row.enrollment_id, component.key),
                String(row.scores[component.key] ?? ''),
            ]),
        ),
    );

export default function ClassMarks(props: MarksPageProps) {
    const { classHeader, sheet, rows, components, abilities } = props;
    // Saved marks come back from the server, so a new save starts the sheet afresh.
    const version = JSON.stringify(
        rows.map((row) => [row.enrollment_id, row.scores, row.total]),
    );
    const exam = sheet.exam === 'mid' ? 'Mid' : 'Final';

    return (
        <>
            <Head title={`${classHeader.title} ${exam} marks`} />
            <div className="flex flex-1 flex-col gap-5 p-4 md:p-6">
                <ClassHeader
                    data={classHeader}
                    active={sheet.exam}
                    actions={
                        <SheetTools
                            demoUrl={
                                abilities.canEdit
                                    ? marksDemo.url(sheet.id)
                                    : null
                            }
                            importUrl={
                                abilities.canEdit
                                    ? marksImport.url(sheet.id)
                                    : null
                            }
                            importTitle={`Import ${exam} marks`}
                            importHint="Use the demo sheet, or your own Excel tabulation sheet. Students are matched by ID."
                            exportUrl={sheetXlsx.url(sheet.id)}
                            printUrl={printSheet.url(sheet.id)}
                        />
                    }
                />

                {sheet.note && (
                    <p
                        role="status"
                        className="rounded-md border border-amber-600/40 bg-amber-500/10 p-3 text-sm"
                    >
                        <strong>Sent back for correction:</strong> {sheet.note}
                    </p>
                )}

                {rows.length === 0 || components.length === 0 ? (
                    <EmptyState title="The mark sheet is empty">
                        {rows.length === 0
                            ? `Add students to ${classHeader.batch_label} first.`
                            : 'No mark format is set for this class.'}
                    </EmptyState>
                ) : (
                    <MarkSheet key={version} {...props} />
                )}
            </div>
        </>
    );
}

function MarkSheet({
    sheet,
    components,
    totalMax,
    totalIsSum,
    codes,
    rows,
    abilities,
}: MarksPageProps) {
    const [saved] = useState(() => cellsFrom(rows, components));
    const [cells, setCells] = useState(saved);
    const [errors, setErrors] = useState<string[]>([]);
    const [processing, setProcessing] = useState(false);
    const [commentFor, setCommentFor] = useState<'return' | 'unlock' | null>(
        null,
    );
    const table = useRef<HTMLTableElement>(null);

    const editable = components.filter(
        (component) => component.source === null,
    );
    const isDirty = Object.keys(cells).some((key) => cells[key] !== saved[key]);

    const isInvalid = (component: Component, value: string) => {
        const text = value.trim();

        if (text === '' || codes.includes(text.toUpperCase())) {
            return false;
        }

        const number = Number(text);

        return Number.isNaN(number) || number < 0 || number > component.max;
    };

    const invalidCount = rows.reduce(
        (count, row) =>
            count +
            components.filter((component) =>
                isInvalid(
                    component,
                    cells[cellKey(row.enrollment_id, component.key)],
                ),
            ).length,
        0,
    );
    const unfinished = rows.filter(
        (row) =>
            row.left_as === null &&
            components.some(
                (component) =>
                    cells[cellKey(row.enrollment_id, component.key)].trim() ===
                    '',
            ),
    ).length;

    const rowIsDirty = (row: MarkRow) =>
        components.some((component) => {
            const key = cellKey(row.enrollment_id, component.key);

            return cells[key] !== saved[key];
        });

    const isBlank = (row: MarkRow) =>
        components.every(
            (component) =>
                cells[cellKey(row.enrollment_id, component.key)].trim() === '',
        );

    const liveTotal = (row: MarkRow): number | null => {
        const values = components.map((component) =>
            cells[cellKey(row.enrollment_id, component.key)].trim(),
        );

        if (values.every((value) => value === '')) {
            return null;
        }

        const total = values.reduce(
            (sum, value) => sum + (Number(value) || 0),
            0,
        );

        return Math.round(total * 100) / 100;
    };

    const options = {
        preserveScroll: true,
        onStart: () => setProcessing(true),
        onFinish: () => setProcessing(false),
        onError: (messages: Record<string, string>) =>
            setErrors([...new Set(Object.values(messages))]),
    };

    const save = (onSuccess?: () => void) =>
        router.post(
            saveMarks.url(sheet.id),
            {
                entries: rows.map((row) => ({
                    enrollment_id: row.enrollment_id,
                    status_code: row.status_code,
                    component_scores: Object.fromEntries(
                        components.map((component) => [
                            component.key,
                            cells[
                                cellKey(row.enrollment_id, component.key)
                            ].trim() || null,
                        ]),
                    ),
                })),
            },
            { ...options, onSuccess: () => onSuccess?.() },
        );

    const transition = (action: Action, comment?: string) =>
        router.post(
            transitionMarks.url(sheet.id),
            { action, comment: comment || null },
            { ...options, onSuccess: () => setCommentFor(null) },
        );

    const submit = () => {
        const warning =
            unfinished > 0
                ? `${unfinished} student(s) still have an empty mark. `
                : '';

        if (
            !window.confirm(
                `${warning}Submit this sheet to the office? You cannot change it afterwards unless it is sent back.`,
            )
        ) {
            return;
        }

        if (isDirty) {
            save(() => transition('submit'));
        } else {
            transition('submit');
        }
    };

    const focusCell = (row: number, column: number) =>
        table.current
            ?.querySelector<HTMLInputElement>(`[data-cell="${row}-${column}"]`)
            ?.focus();

    const moveWithKeys = (
        event: KeyboardEvent<HTMLInputElement>,
        row: number,
        column: number,
    ) => {
        if (event.key === 'Enter' || event.key === 'ArrowDown') {
            event.preventDefault();
            focusCell(row + 1, column);
        } else if (event.key === 'ArrowUp') {
            event.preventDefault();
            focusCell(row - 1, column);
        }
    };

    /** Paste a block copied from Excel or Google Sheets, starting at this cell. */
    const pasteBlock = (
        event: ClipboardEvent<HTMLInputElement>,
        row: number,
        column: number,
    ) => {
        const text = event.clipboardData.getData('text/plain');

        if (!/[\t\n]/.test(text.trimEnd())) {
            return;
        }

        event.preventDefault();
        const changes: Cells = {};
        text.trimEnd()
            .split(/\r?\n/)
            .forEach((line, rowOffset) => {
                line.split('\t').forEach((value, columnOffset) => {
                    const target = rows[row + rowOffset];
                    const component = editable[column + columnOffset];

                    if (target && component) {
                        changes[cellKey(target.enrollment_id, component.key)] =
                            value.trim();
                    }
                });
            });
        setCells((current) => ({ ...current, ...changes }));
    };

    return (
        <>
            {abilities.canEdit && (
                <p className="text-sm text-muted-foreground">
                    Type the marks, or paste a column from Excel. Write{' '}
                    <strong className="text-foreground">A</strong> for an absent
                    student.
                    {components.some((component) => component.source) &&
                        ' Grey columns fill themselves in.'}
                </p>
            )}

            <div className="overflow-x-auto rounded-lg border">
                <table ref={table} className="w-full text-sm">
                    <thead className="bg-muted/60 text-xs">
                        <tr>
                            <th
                                scope="col"
                                className="sticky left-0 z-10 min-w-44 bg-muted px-3 py-2 text-left font-medium"
                            >
                                Student
                            </th>
                            {components.map((component) => (
                                <th
                                    key={component.key}
                                    scope="col"
                                    className="min-w-20 px-2 py-2 text-center font-medium"
                                >
                                    {component.label}
                                    <span className="block font-normal text-muted-foreground">
                                        out of {component.max}
                                    </span>
                                </th>
                            ))}
                            {components.length > 1 && (
                                <th
                                    scope="col"
                                    className="px-3 py-2 text-center font-medium"
                                >
                                    Total
                                    <span className="block font-normal text-muted-foreground">
                                        out of {totalMax}
                                    </span>
                                </th>
                            )}
                            {sheet.exam === 'final' && (
                                <th
                                    scope="col"
                                    className="px-3 py-2 text-center font-medium"
                                >
                                    Grade
                                </th>
                            )}
                        </tr>
                    </thead>
                    <tbody className="divide-y">
                        {rows.map((row, rowIndex) => {
                            const changed = rowIsDirty(row);
                            const total =
                                (changed && totalIsSum) || isBlank(row)
                                    ? liveTotal(row)
                                    : row.total;

                            return (
                                <tr key={row.enrollment_id}>
                                    <th
                                        scope="row"
                                        className="sticky left-0 z-10 bg-background px-3 py-1.5 text-left font-medium"
                                    >
                                        {row.student_name}
                                        <span className="block text-xs font-normal text-muted-foreground tabular-nums">
                                            {row.student_code}
                                            {row.left_as &&
                                                ` · ${row.left_as === 'DO' ? 'Drop out' : 'Batch transfer'}`}
                                        </span>
                                    </th>
                                    {components.map((component) => {
                                        const key = cellKey(
                                            row.enrollment_id,
                                            component.key,
                                        );
                                        const value = cells[key];

                                        if (
                                            !abilities.canEdit ||
                                            component.source !== null ||
                                            row.left_as !== null
                                        ) {
                                            return (
                                                <td
                                                    key={component.key}
                                                    title={
                                                        component.source ===
                                                        'attendance'
                                                            ? 'Comes from the attendance sheet'
                                                            : component.source ===
                                                                'mid'
                                                              ? 'Comes from the Mid sheet'
                                                              : undefined
                                                    }
                                                    className={cn(
                                                        'px-2 text-center tabular-nums',
                                                        abilities.canEdit &&
                                                            'bg-muted/50',
                                                    )}
                                                >
                                                    {value || '—'}
                                                </td>
                                            );
                                        }

                                        const column =
                                            editable.indexOf(component);
                                        const invalid = isInvalid(
                                            component,
                                            value,
                                        );

                                        return (
                                            <td
                                                key={component.key}
                                                className="p-1"
                                            >
                                                <input
                                                    data-cell={`${rowIndex}-${column}`}
                                                    aria-label={`${component.label} of ${row.student_name}`}
                                                    aria-invalid={invalid}
                                                    inputMode="decimal"
                                                    autoComplete="off"
                                                    value={value}
                                                    onFocus={(event) =>
                                                        event.target.select()
                                                    }
                                                    onChange={(event) =>
                                                        setCells({
                                                            ...cells,
                                                            [key]: event.target
                                                                .value,
                                                        })
                                                    }
                                                    onKeyDown={(event) =>
                                                        moveWithKeys(
                                                            event,
                                                            rowIndex,
                                                            column,
                                                        )
                                                    }
                                                    onPaste={(event) =>
                                                        pasteBlock(
                                                            event,
                                                            rowIndex,
                                                            column,
                                                        )
                                                    }
                                                    className={cn(
                                                        'h-9 w-full min-w-16 rounded-md border bg-background text-center tabular-nums outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50',
                                                        invalid &&
                                                            'border-red-600 bg-red-500/10',
                                                    )}
                                                />
                                            </td>
                                        );
                                    })}
                                    {components.length > 1 && (
                                        <td className="px-3 text-center font-semibold tabular-nums">
                                            {total ?? '—'}
                                        </td>
                                    )}
                                    {sheet.exam === 'final' && (
                                        <td
                                            className={cn(
                                                'px-3 text-center font-medium',
                                                !changed &&
                                                    row.passed === false &&
                                                    'text-red-700 dark:text-red-400',
                                            )}
                                        >
                                            {changed ? '…' : (row.grade ?? '—')}
                                        </td>
                                    )}
                                </tr>
                            );
                        })}
                    </tbody>
                </table>
            </div>

            {errors.length > 0 && (
                <div
                    role="alert"
                    className="rounded-md border border-destructive/40 bg-destructive/5 p-3 text-sm whitespace-pre-line"
                >
                    {errors.slice(0, 8).join('\n')}
                </div>
            )}

            <div className="sticky bottom-0 z-20 -mx-4 flex flex-wrap items-center gap-2 border-t bg-background px-4 py-3 md:-mx-6 md:px-6">
                {abilities.canEdit && (
                    <Button
                        variant={abilities.canSubmit ? 'outline' : 'default'}
                        onClick={() => save()}
                        disabled={processing || !isDirty || invalidCount > 0}
                    >
                        <Save /> {isDirty ? 'Save marks' : 'Saved'}
                    </Button>
                )}
                {abilities.canSubmit && (
                    <Button
                        onClick={submit}
                        disabled={processing || invalidCount > 0}
                    >
                        <Send /> Submit to office
                    </Button>
                )}
                {abilities.canAccept && (
                    <Button
                        onClick={() => transition('accept')}
                        disabled={processing}
                    >
                        <CheckCircle2 /> Accept sheet
                    </Button>
                )}
                {abilities.canReturn && (
                    <Button
                        variant="outline"
                        onClick={() => setCommentFor('return')}
                        disabled={processing}
                    >
                        <Undo2 /> Send back
                    </Button>
                )}
                {abilities.canUnlock && (
                    <Button
                        variant="outline"
                        onClick={() => setCommentFor('unlock')}
                        disabled={processing}
                    >
                        <LockOpen /> Unlock
                    </Button>
                )}
                <p
                    className="ml-auto text-sm text-muted-foreground"
                    aria-live="polite"
                >
                    {invalidCount > 0
                        ? `${invalidCount} mark(s) in red need correcting`
                        : sheet.status === 'draft'
                          ? unfinished > 0
                              ? `${unfinished} student(s) not finished`
                              : 'All students have marks'
                          : `${sheet.label}${sheet.last_change ? ` by ${sheet.last_change}` : ''}`}
                </p>
            </div>

            {commentFor && (
                <CommentDialog
                    action={commentFor}
                    processing={processing}
                    onClose={() => setCommentFor(null)}
                    onConfirm={(comment) => transition(commentFor, comment)}
                />
            )}
        </>
    );
}

function CommentDialog({
    action,
    processing,
    onClose,
    onConfirm,
}: {
    action: 'return' | 'unlock';
    processing: boolean;
    onClose: () => void;
    onConfirm: (comment: string) => void;
}) {
    const [comment, setComment] = useState('');
    const isReturn = action === 'return';

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>
                        {isReturn ? 'Send the sheet back' : 'Unlock the sheet'}
                    </DialogTitle>
                    <DialogDescription>
                        The teacher can change the marks again and sees your
                        note.
                    </DialogDescription>
                </DialogHeader>
                <div className="space-y-2">
                    <Label htmlFor="sheet-comment">
                        What needs correcting?
                    </Label>
                    <Textarea
                        id="sheet-comment"
                        value={comment}
                        maxLength={500}
                        onChange={(event) => setComment(event.target.value)}
                    />
                </div>
                <DialogFooter>
                    <Button
                        onClick={() => onConfirm(comment)}
                        disabled={processing || !comment.trim()}
                    >
                        {isReturn ? 'Send back' : 'Unlock'}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}

ClassMarks.layout = {
    breadcrumbs: [{ title: 'Classes', href: classesIndex() }],
};
