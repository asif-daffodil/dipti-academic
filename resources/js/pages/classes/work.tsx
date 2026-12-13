import { Head, router, useForm } from '@inertiajs/react';
import { Pencil, Plus, Save, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { ClassHeader } from '@/components/class-header';
import { EmptyState } from '@/components/data-table';
import InputError from '@/components/input-error';
import { MarkInput } from '@/components/mark-input';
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
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { classBreadcrumbs } from '@/lib/class-breadcrumbs';
import {
    demo as workDemo,
    exportMethod as workExport,
    importMethod as workImport,
    print as workPrint,
    save as saveMarks,
} from '@/routes/class-work';
import {
    destroy as destroyItem,
    store as storeItem,
    update as updateItem,
} from '@/routes/class-work/items';
import type { ClassHeaderData } from '@/types/classes';

type WorkItem = { id: number; title: string; date: string | null; max: number };

type WorkRow = {
    enrollment_id: number;
    student_code: string;
    student_name: string;
    left_as: string | null;
    marks: Array<number | string | null>;
    final: number | null;
};

type ClassWorkProps = {
    classHeader: ClassHeaderData;
    kind: {
        value: 'class-tests' | 'assignments';
        label: string;
        singular: string;
    };
    sheet: {
        items: WorkItem[];
        rows: WorkRow[];
        final_label: string | null;
        final_max: number | null;
    };
    isOpen: boolean;
    canEdit: boolean;
};

const cellKey = (itemId: number, enrollmentId: number) =>
    `${itemId}:${enrollmentId}`;

const isInvalid = (value: string, max: number) => {
    const text = value.trim().toUpperCase();

    return (
        text !== '' &&
        text !== 'A' &&
        !(Number(text) >= 0 && Number(text) <= max)
    );
};

export default function ClassWork({
    classHeader,
    kind,
    sheet,
    isOpen,
    canEdit,
}: ClassWorkProps) {
    const { items, rows } = sheet;
    const route: [number, ClassWorkProps['kind']['value']] = [
        classHeader.id,
        kind.value,
    ];
    const [editing, setEditing] = useState<WorkItem | 'new' | null>(null);
    const [typed, setTyped] = useState<Record<string, string>>({});
    const [error, setError] = useState<string>();
    const [processing, setProcessing] = useState(false);

    const savedValue = (row: WorkRow, column: number) =>
        String(row.marks[column] ?? '');
    const valueOf = (row: WorkRow, column: number) =>
        typed[cellKey(items[column].id, row.enrollment_id)] ??
        savedValue(row, column);

    const changes = rows.flatMap((row) =>
        items.flatMap((item, column) => {
            const value = valueOf(row, column).trim();

            return value === savedValue(row, column)
                ? []
                : [{ item, enrollmentId: row.enrollment_id, value }];
        }),
    );
    const invalidCount = changes.filter(({ item, value }) =>
        isInvalid(value, item.max),
    ).length;

    const save = () => {
        const marks: Record<number, Record<number, string | null>> = {};
        changes.forEach(({ item, enrollmentId, value }) => {
            marks[item.id] = {
                ...marks[item.id],
                [enrollmentId]: value || null,
            };
        });
        router.post(
            saveMarks.url(route),
            { marks },
            {
                preserveScroll: true,
                onStart: () => setProcessing(true),
                onFinish: () => setProcessing(false),
                onSuccess: () => {
                    setTyped({});
                    setError(undefined);
                },
                onError: (errors) => setError(Object.values(errors)[0]),
            },
        );
    };

    const pasteAt = (rowIndex: number, column: number, block: string[][]) =>
        setTyped((current) => {
            const next = { ...current };
            block.forEach((values, down) =>
                values.forEach((value, right) => {
                    const row = rows[rowIndex + down];
                    const item = items[column + right];

                    if (row && item && row.left_as === null) {
                        next[cellKey(item.id, row.enrollment_id)] = value;
                    }
                }),
            );

            return next;
        });

    return (
        <>
            <Head title={`${classHeader.title} ${kind.label.toLowerCase()}`} />
            <div className="flex flex-1 flex-col gap-5 p-4 md:p-6">
                <ClassHeader
                    data={classHeader}
                    active={kind.value}
                    actions={
                        <SheetTools
                            demoUrl={canEdit ? workDemo.url(route) : null}
                            importUrl={canEdit ? workImport.url(route) : null}
                            importTitle={`Import ${kind.label.toLowerCase()}`}
                            importHint={`One column for each ${kind.singular.toLowerCase()}. A new column in the file is added here too.`}
                            exportUrl={workExport.url(route)}
                            printUrl={workPrint.url(route)}
                        >
                            {canEdit && (
                                <Button
                                    size="sm"
                                    onClick={() => setEditing('new')}
                                >
                                    <Plus /> New {kind.singular.toLowerCase()}
                                </Button>
                            )}
                        </SheetTools>
                    }
                />

                {!isOpen && (
                    <p role="status" className="text-sm text-muted-foreground">
                        The Final sheet is already submitted, so these marks
                        cannot change now.
                    </p>
                )}

                {items.length === 0 ? (
                    <EmptyState title={`No ${kind.label.toLowerCase()} yet`}>
                        {canEdit &&
                            `Add the first ${kind.singular.toLowerCase()}, then type the marks in its column.`}
                    </EmptyState>
                ) : rows.length === 0 ? (
                    <EmptyState title="No students in this class">
                        Add students to {classHeader.batch_label} first.
                    </EmptyState>
                ) : (
                    <>
                        {sheet.final_label && (
                            <p className="text-sm text-muted-foreground">
                                {canEdit && (
                                    <>
                                        Write{' '}
                                        <strong className="text-foreground">
                                            A
                                        </strong>{' '}
                                        for absent or not submitted.{' '}
                                    </>
                                )}
                                The last column goes to {sheet.final_label} on
                                the Final sheet by itself.
                            </p>
                        )}
                        <div className="overflow-x-auto rounded-lg border">
                            <table className="w-full text-sm">
                                <thead className="bg-muted/60 text-xs">
                                    <tr>
                                        <th
                                            scope="col"
                                            className="sticky left-0 z-10 min-w-44 bg-muted px-3 py-2 text-left font-medium"
                                        >
                                            Student
                                        </th>
                                        {items.map((item) => (
                                            <th
                                                key={item.id}
                                                scope="col"
                                                className="min-w-28 px-2 py-2 text-center font-medium"
                                            >
                                                {item.title}
                                                {canEdit && (
                                                    <Button
                                                        size="icon"
                                                        variant="ghost"
                                                        className="ml-1 size-6"
                                                        aria-label={`Change ${item.title}`}
                                                        onClick={() =>
                                                            setEditing(item)
                                                        }
                                                    >
                                                        <Pencil className="size-3.5" />
                                                    </Button>
                                                )}
                                                <span className="block font-normal text-muted-foreground">
                                                    out of {item.max}
                                                    {item.date &&
                                                        ` · ${new Date(`${item.date}T00:00`).toLocaleDateString('en-GB', { day: 'numeric', month: 'short' })}`}
                                                </span>
                                            </th>
                                        ))}
                                        {sheet.final_max !== null && (
                                            <th
                                                scope="col"
                                                className="min-w-24 px-3 py-2 text-center font-medium"
                                            >
                                                {sheet.final_label}
                                                <span className="block font-normal text-muted-foreground">
                                                    out of {sheet.final_max}
                                                </span>
                                            </th>
                                        )}
                                    </tr>
                                </thead>
                                <tbody className="divide-y">
                                    {rows.map((row, rowIndex) => (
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
                                            {items.map((item, column) => {
                                                const value = valueOf(
                                                    row,
                                                    column,
                                                );

                                                return canEdit &&
                                                    row.left_as === null ? (
                                                    <td
                                                        key={item.id}
                                                        className="p-1"
                                                    >
                                                        <MarkInput
                                                            label={`${item.title} of ${row.student_name}`}
                                                            row={rowIndex}
                                                            column={column}
                                                            value={value}
                                                            invalid={isInvalid(
                                                                value,
                                                                item.max,
                                                            )}
                                                            onChange={(text) =>
                                                                setTyped(
                                                                    (
                                                                        current,
                                                                    ) => ({
                                                                        ...current,
                                                                        [cellKey(
                                                                            item.id,
                                                                            row.enrollment_id,
                                                                        )]:
                                                                            text,
                                                                    }),
                                                                )
                                                            }
                                                            onPasteBlock={(
                                                                block,
                                                            ) =>
                                                                pasteAt(
                                                                    rowIndex,
                                                                    column,
                                                                    block,
                                                                )
                                                            }
                                                        />
                                                    </td>
                                                ) : (
                                                    <td
                                                        key={item.id}
                                                        className="px-2 text-center tabular-nums"
                                                    >
                                                        {value || '—'}
                                                    </td>
                                                );
                                            })}
                                            {sheet.final_max !== null && (
                                                <td className="px-3 text-center font-semibold tabular-nums">
                                                    {row.final ?? '—'}
                                                </td>
                                            )}
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>

                        {error && (
                            <p
                                role="alert"
                                className="rounded-md border border-destructive/40 bg-destructive/5 p-3 text-sm whitespace-pre-line"
                            >
                                {error}
                            </p>
                        )}

                        {canEdit && (
                            <div className="sticky bottom-0 z-20 -mx-4 flex flex-wrap items-center gap-3 border-t bg-background px-4 py-3 md:-mx-6 md:px-6">
                                <Button
                                    onClick={save}
                                    disabled={
                                        processing ||
                                        changes.length === 0 ||
                                        invalidCount > 0
                                    }
                                >
                                    <Save />{' '}
                                    {changes.length > 0
                                        ? 'Save marks'
                                        : 'Saved'}
                                </Button>
                                {invalidCount > 0 && (
                                    <p
                                        className="text-sm text-muted-foreground"
                                        aria-live="polite"
                                    >
                                        {invalidCount} mark(s) in red need
                                        correcting
                                    </p>
                                )}
                            </div>
                        )}
                    </>
                )}
            </div>

            {editing && (
                <ItemDialog
                    route={route}
                    kind={kind}
                    item={editing === 'new' ? null : editing}
                    suggestedTitle={`${kind.singular} ${items.length + 1}`}
                    onClose={() => setEditing(null)}
                />
            )}
        </>
    );
}

function ItemDialog({
    route,
    kind,
    item,
    suggestedTitle,
    onClose,
}: {
    route: [number, ClassWorkProps['kind']['value']];
    kind: ClassWorkProps['kind'];
    item: WorkItem | null;
    suggestedTitle: string;
    onClose: () => void;
}) {
    const form = useForm({
        title: item?.title ?? suggestedTitle,
        date: item?.date ?? '',
        max: String(item?.max ?? 10),
    });
    const [deleteError, setDeleteError] = useState<string>();
    const options = { preserveScroll: true, onSuccess: onClose };
    // The sheet may have been submitted meanwhile, which is not about one field
    const sheetError = (form.errors as Record<string, string>).marks;

    const submit = (event: React.FormEvent) => {
        event.preventDefault();

        if (item) {
            form.patch(updateItem.url([...route, item.id]), options);
        } else {
            form.post(storeItem.url(route), options);
        }
    };

    const remove = () => {
        if (
            item &&
            window.confirm(`Delete ${item.title} with all of its marks?`)
        ) {
            router.delete(destroyItem.url([...route, item.id]), {
                ...options,
                onError: (errors) => setDeleteError(Object.values(errors)[0]),
            });
        }
    };

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>
                        {item
                            ? `Change ${item.title}`
                            : `New ${kind.singular.toLowerCase()}`}
                    </DialogTitle>
                    <DialogDescription>
                        It becomes a column on the mark sheet.
                    </DialogDescription>
                </DialogHeader>
                <form onSubmit={submit} className="space-y-4">
                    <div className="space-y-2">
                        <Label htmlFor="item-title">Name</Label>
                        <Input
                            id="item-title"
                            value={form.data.title}
                            maxLength={100}
                            required
                            onChange={(event) =>
                                form.setData('title', event.target.value)
                            }
                        />
                        <InputError message={form.errors.title} />
                    </div>
                    <div className="grid gap-4 sm:grid-cols-2">
                        <div className="space-y-2">
                            <Label htmlFor="item-max">Full marks</Label>
                            <Input
                                id="item-max"
                                type="number"
                                min={1}
                                max={1000}
                                step="any"
                                value={form.data.max}
                                required
                                onChange={(event) =>
                                    form.setData('max', event.target.value)
                                }
                            />
                            <InputError message={form.errors.max} />
                        </div>
                        <div className="space-y-2">
                            <Label htmlFor="item-date">
                                {kind.value === 'assignments'
                                    ? 'Last date (optional)'
                                    : 'Test date (optional)'}
                            </Label>
                            <Input
                                id="item-date"
                                type="date"
                                value={form.data.date}
                                onChange={(event) =>
                                    form.setData('date', event.target.value)
                                }
                            />
                            <InputError message={form.errors.date} />
                        </div>
                    </div>
                    <InputError message={sheetError ?? deleteError} />
                    <DialogFooter className="gap-2">
                        {item && (
                            <Button
                                type="button"
                                variant="ghost"
                                className="text-destructive"
                                onClick={remove}
                            >
                                <Trash2 /> Delete
                            </Button>
                        )}
                        <Button type="submit" disabled={form.processing}>
                            {item ? 'Save' : 'Add'}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

ClassWork.layout = classBreadcrumbs;
