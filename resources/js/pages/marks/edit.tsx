import { Head, Link, router } from '@inertiajs/react';
import {
    Check,
    FileText,
    Lock,
    RefreshCw,
    RotateCcw,
    Save,
    Send,
    ShieldCheck,
    Unlock,
} from 'lucide-react';
import { useCallback, useEffect, useRef, useState } from 'react';
import { toast } from 'sonner';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { Textarea } from '@/components/ui/textarea';
import {
    index as marksIndex,
    save as saveMarksRoute,
    syncAttendance as syncAttendanceRoute,
    transition as transitionMarksRoute,
} from '@/routes/marks';
import { show as tabulationShow } from '@/routes/tabulations';

type SchemeComponent = {
    key: string;
    label: string;
    max: number;
    group: string;
    is_attendance: boolean;
};

type MarkRowState = {
    enrollment_id: number;
    student_id: number;
    student_code: string;
    student_name: string;
    enrollment_status: string;
    component_scores: Record<string, string | number | null>;
    status_code: string | null;
    attendance_auto_score: number | null;
    attendance_override_reason: string | null;
    total_score: number | null;
    grade: string | null;
    passed: boolean | null;
};

type OfferingMeta = {
    id: number;
    batch_label: string;
    subject_name: string;
    subject_code: string;
    semester_name: string;
    assessment_type_label: string;
    teacher_name: string;
    workflow_status: string;
    workflow_label: string;
    workflow_comment: string | null;
    scheme_name: string;
};

type WorkflowAbilities = {
    canEdit: boolean;
    canSubmit: boolean;
    canVerify: boolean;
    canApprove: boolean;
    canLock: boolean;
    canReturn: boolean;
    canUnlock: boolean;
    canExportTabulation: boolean;
};

type WorkflowLogEntry = {
    id: number;
    action: string;
    from_status: string;
    to_status: string;
    comment: string | null;
    actor_name: string;
    created_at: string | null;
};

function getXsrfToken(): string {
    const match = document.cookie
        .split('; ')
        .find((row) => row.startsWith('XSRF-TOKEN='));

    return match ? decodeURIComponent(match.split('=')[1] ?? '') : '';
}

export default function MarksEdit({
    offering,
    components,
    specialStatuses,
    hasAttendanceComponent,
    rows: initialRows,
    workflowLogs,
    abilities,
}: {
    offering: OfferingMeta;
    components: SchemeComponent[];
    specialStatuses: string[];
    hasAttendanceComponent: boolean;
    rows: MarkRowState[];
    workflowLogs: WorkflowLogEntry[];
    abilities: WorkflowAbilities;
}) {
    const [rows, setRows] = useState<MarkRowState[]>(initialRows);
    const [saving, setSaving] = useState(false);
    const [lastSavedAt, setLastSavedAt] = useState<string | null>(null);
    const [saveError, setSaveError] = useState<string | null>(null);
    const [transitionDialog, setTransitionDialog] = useState<
        'return' | 'unlock' | null
    >(null);
    const [transitionComment, setTransitionComment] = useState('');

    const inputRefs = useRef<Map<string, HTMLInputElement>>(new Map());
    const autosaveTimer = useRef<ReturnType<typeof setTimeout> | null>(null);

    useEffect(() => {
        setRows(initialRows);
    }, [initialRows]);

    const specialSet = new Set(specialStatuses.map((s) => s.toUpperCase()));

    const isCellValid = useCallback(
        (rawVal: string | number | null | undefined, max: number): boolean => {
            if (rawVal === null || rawVal === undefined || rawVal === '') {
                return true;
            }
            const str = String(rawVal).trim().toUpperCase();
            if (str === '' || specialSet.has(str)) {
                return true;
            }
            const num = Number(str);

            return !Number.isNaN(num) && num >= 0 && num <= max;
        },
        [specialSet],
    );

    const hasValidationErrors = rows.some((row) =>
        components.some(
            (comp) => !isCellValid(row.component_scores?.[comp.key], comp.max),
        ),
    );

    const persistRows = useCallback(
        async (currentRows: MarkRowState[], silent = false) => {
            if (!abilities.canEdit || hasValidationErrors) {
                return;
            }

            setSaving(true);
            setSaveError(null);
            try {
                const payload = {
                    entries: currentRows.map((r) => ({
                        enrollment_id: r.enrollment_id,
                        component_scores: r.component_scores ?? {},
                        status_code: r.status_code || null,
                        attendance_override_reason:
                            r.attendance_override_reason || null,
                    })),
                };

                const res = await fetch(saveMarksRoute.url(offering.id), {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        Accept: 'application/json',
                        'X-XSRF-TOKEN': getXsrfToken(),
                    },
                    credentials: 'same-origin',
                    body: JSON.stringify(payload),
                });

                const json = (await res.json()) as {
                    saved_at?: string;
                    message?: string;
                    errors?: Record<string, string[]>;
                    marks?: Array<{
                        enrollment_id: number;
                        total_score: number | null;
                        grade: string | null;
                        passed: boolean | null;
                        component_scores: Record<
                            string,
                            string | number | null
                        >;
                        status_code: string | null;
                    }>;
                };

                if (!res.ok) {
                    const firstErr = json.errors
                        ? Object.values(json.errors)[0]?.[0]
                        : undefined;
                    const msg =
                        firstErr ?? json.message ?? 'Failed saving marks.';
                    setSaveError(msg);
                    if (!silent) {
                        toast.error(msg);
                    }

                    return;
                }

                if (json.marks) {
                    const byId = new Map(
                        json.marks.map((m) => [m.enrollment_id, m]),
                    );
                    setRows((prev) =>
                        prev.map((row) => {
                            const updated = byId.get(row.enrollment_id);
                            if (!updated) {
                                return row;
                            }

                            return {
                                ...row,
                                total_score: updated.total_score,
                                grade: updated.grade,
                                passed: updated.passed,
                                status_code: updated.status_code,
                            };
                        }),
                    );
                }

                setLastSavedAt(json.saved_at ?? new Date().toISOString());
                if (!silent) {
                    toast.success('Draft marks saved and totals updated.');
                }
            } catch {
                setSaveError('Network error during marks save.');
            } finally {
                setSaving(false);
            }
        },
        [abilities.canEdit, hasValidationErrors, offering.id],
    );

    const scheduleAutosave = useCallback(
        (nextRows: MarkRowState[]) => {
            if (!abilities.canEdit) {
                return;
            }
            if (autosaveTimer.current) {
                clearTimeout(autosaveTimer.current);
            }
            autosaveTimer.current = setTimeout(() => {
                void persistRows(nextRows, true);
            }, 800);
        },
        [abilities.canEdit, persistRows],
    );

    const updateCell = (rowIndex: number, compKey: string, nextVal: string) => {
        setRows((prev) => {
            const updated = prev.map((r, idx) =>
                idx === rowIndex
                    ? {
                          ...r,
                          component_scores: {
                              ...r.component_scores,
                              [compKey]: nextVal === '' ? null : nextVal,
                          },
                      }
                    : r,
            );
            scheduleAutosave(updated);

            return updated;
        });
    };

    const handleCellPaste = (
        e: React.ClipboardEvent<HTMLInputElement>,
        startRow: number,
        startCol: number,
    ) => {
        const text = e.clipboardData.getData('text/plain');
        if (!text.includes('\t') && !text.includes('\n')) {
            return;
        }
        e.preventDefault();

        const pastedLines = text
            .replace(/\r\n/g, '\n')
            .replace(/\r/g, '\n')
            .split('\n')
            .filter((line, idx, arr) => line !== '' || idx < arr.length - 1);

        setRows((prev) => {
            const next = prev.map((r) => ({
                ...r,
                component_scores: { ...r.component_scores },
            }));

            pastedLines.forEach((line, rOffset) => {
                const targetRow = startRow + rOffset;
                if (targetRow >= next.length) {
                    return;
                }
                const cells = line.split('\t');
                cells.forEach((cellVal, cOffset) => {
                    const targetCol = startCol + cOffset;
                    const comp = components[targetCol];
                    if (!comp) {
                        return;
                    }
                    const trimmed = cellVal.trim();
                    next[targetRow].component_scores[comp.key] =
                        trimmed === '' ? null : trimmed;
                });
            });

            scheduleAutosave(next);

            return next;
        });
    };

    const handleKeyDown = (
        e: React.KeyboardEvent<HTMLInputElement>,
        rowIdx: number,
        colIdx: number,
    ) => {
        let nextR = rowIdx;
        let nextC = colIdx;

        if (e.key === 'ArrowDown' || e.key === 'Enter') {
            e.preventDefault();
            nextR = Math.min(rows.length - 1, rowIdx + 1);
        } else if (e.key === 'ArrowUp') {
            e.preventDefault();
            nextR = Math.max(0, rowIdx - 1);
        } else if (e.key === 'ArrowRight') {
            if (colIdx < components.length - 1) {
                nextC = colIdx + 1;
            }
        } else if (e.key === 'ArrowLeft') {
            if (colIdx > 0) {
                nextC = colIdx - 1;
            }
        } else {
            return;
        }

        const el = inputRefs.current.get(`${nextR}:${nextC}`);
        el?.focus();
        el?.select();
    };

    const runTransition = (action: string, comment?: string) => {
        router.post(
            transitionMarksRoute.url(offering.id),
            { action, comment: comment ?? null },
            {
                onSuccess: () => {
                    setTransitionDialog(null);
                    setTransitionComment('');
                },
            },
        );
    };

    return (
        <>
            <Head title={`Marks — ${offering.subject_name}`} />
            <div className="flex flex-1 flex-col gap-5 p-4 md:p-6">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <div>
                        <div className="flex flex-wrap items-center gap-2">
                            <h1 className="text-2xl font-semibold">
                                {offering.subject_name} ({offering.subject_code}
                                )
                            </h1>
                            <Badge variant="outline">
                                {offering.workflow_label}
                            </Badge>
                        </div>
                        <p className="text-sm text-muted-foreground">
                            {offering.batch_label} • {offering.semester_name} (
                            {offering.assessment_type_label}) • Scheme:{' '}
                            {offering.scheme_name} • Instructor:{' '}
                            {offering.teacher_name}
                        </p>
                    </div>

                    <div className="flex flex-wrap items-center gap-2">
                        {abilities.canExportTabulation && (
                            <Button asChild size="sm" variant="outline">
                                <Link href={tabulationShow(offering.id)}>
                                    <FileText className="mr-1.5 h-4 w-4" />
                                    Tabulation
                                </Link>
                            </Button>
                        )}
                        {abilities.canEdit && hasAttendanceComponent && (
                            <Button
                                size="sm"
                                variant="outline"
                                onClick={() =>
                                    router.post(
                                        syncAttendanceRoute.url(offering.id),
                                    )
                                }
                            >
                                <RefreshCw className="mr-1.5 h-4 w-4" />
                                Sync Attendance
                            </Button>
                        )}
                        {abilities.canEdit && (
                            <Button
                                size="sm"
                                disabled={saving || hasValidationErrors}
                                onClick={() => void persistRows(rows, false)}
                            >
                                <Save className="mr-1.5 h-4 w-4" />
                                {saving ? 'Saving...' : 'Save Draft'}
                            </Button>
                        )}
                        {abilities.canSubmit && (
                            <Button
                                size="sm"
                                variant="default"
                                onClick={() => runTransition('submit')}
                            >
                                <Send className="mr-1.5 h-4 w-4" /> Submit Marks
                            </Button>
                        )}
                        {abilities.canVerify && (
                            <Button
                                size="sm"
                                variant="default"
                                onClick={() => runTransition('verify')}
                            >
                                <Check className="mr-1.5 h-4 w-4" /> Verify
                            </Button>
                        )}
                        {abilities.canApprove && (
                            <Button
                                size="sm"
                                variant="default"
                                onClick={() => runTransition('approve')}
                            >
                                <ShieldCheck className="mr-1.5 h-4 w-4" />{' '}
                                Approve
                            </Button>
                        )}
                        {abilities.canLock && (
                            <Button
                                size="sm"
                                variant="secondary"
                                onClick={() => runTransition('lock')}
                            >
                                <Lock className="mr-1.5 h-4 w-4" /> Lock
                            </Button>
                        )}
                        {abilities.canReturn && (
                            <Button
                                size="sm"
                                variant="destructive"
                                onClick={() => setTransitionDialog('return')}
                            >
                                <RotateCcw className="mr-1.5 h-4 w-4" /> Return
                            </Button>
                        )}
                        {abilities.canUnlock && (
                            <Button
                                size="sm"
                                variant="destructive"
                                onClick={() => setTransitionDialog('unlock')}
                            >
                                <Unlock className="mr-1.5 h-4 w-4" /> Unlock
                            </Button>
                        )}
                    </div>
                </div>

                {offering.workflow_comment && (
                    <Alert>
                        <AlertDescription>
                            <strong>Latest Workflow Note:</strong>{' '}
                            {offering.workflow_comment}
                        </AlertDescription>
                    </Alert>
                )}

                {saveError && (
                    <Alert variant="destructive">
                        <AlertDescription>{saveError}</AlertDescription>
                    </Alert>
                )}

                <Card>
                    <CardHeader className="flex flex-row flex-wrap items-center justify-between gap-2 pb-3">
                        <div>
                            <CardTitle className="text-base">
                                Spreadsheet Marks Grid
                            </CardTitle>
                            <CardDescription>
                                Navigate with Arrow keys / Enter. Paste ranges
                                directly from Excel. Valid codes:{' '}
                                {specialStatuses.join(', ')} (or 0..max).
                            </CardDescription>
                        </div>
                        <span className="text-xs text-muted-foreground">
                            {saving
                                ? 'Autosaving...'
                                : lastSavedAt
                                  ? `Saved at ${new Date(lastSavedAt).toLocaleTimeString()}`
                                  : 'Server calculates authoritative totals'}
                        </span>
                    </CardHeader>
                    <CardContent>
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead className="w-12">SL</TableHead>
                                    <TableHead>Student ID</TableHead>
                                    <TableHead>Student Name</TableHead>
                                    {components.map((c) => (
                                        <TableHead
                                            key={c.key}
                                            className="min-w-[88px] text-center"
                                        >
                                            <div>{c.label}</div>
                                            <div className="text-[11px] font-normal text-muted-foreground">
                                                Max {c.max}
                                            </div>
                                        </TableHead>
                                    ))}
                                    <TableHead className="min-w-[95px]">
                                        Status Code
                                    </TableHead>
                                    {hasAttendanceComponent && (
                                        <TableHead className="min-w-[140px]">
                                            Att. Override Reason
                                        </TableHead>
                                    )}
                                    <TableHead className="text-center">
                                        Total
                                    </TableHead>
                                    <TableHead className="text-center">
                                        Grade
                                    </TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {rows.map((row, rowIdx) => {
                                    const attChanged =
                                        row.attendance_auto_score !== null &&
                                        components.some((c) => {
                                            if (!c.is_attendance) {
                                                return false;
                                            }
                                            const val =
                                                row.component_scores?.[c.key];
                                            if (
                                                val === null ||
                                                val === undefined ||
                                                val === ''
                                            ) {
                                                return true;
                                            }

                                            return (
                                                Math.abs(
                                                    Number(val) -
                                                        (row.attendance_auto_score ??
                                                            0),
                                                ) > 0.0001
                                            );
                                        });

                                    return (
                                        <TableRow key={row.enrollment_id}>
                                            <TableCell>{rowIdx + 1}</TableCell>
                                            <TableCell className="font-mono text-xs">
                                                {row.student_code}
                                            </TableCell>
                                            <TableCell className="font-medium">
                                                {row.student_name}
                                            </TableCell>
                                            {components.map((comp, colIdx) => {
                                                const raw =
                                                    row.component_scores?.[
                                                        comp.key
                                                    ] ?? '';
                                                const valid = isCellValid(
                                                    raw,
                                                    comp.max,
                                                );

                                                return (
                                                    <TableCell
                                                        key={comp.key}
                                                        className="p-1"
                                                    >
                                                        <Input
                                                            ref={(el) => {
                                                                const k = `${rowIdx}:${colIdx}`;
                                                                if (el) {
                                                                    inputRefs.current.set(
                                                                        k,
                                                                        el,
                                                                    );
                                                                } else {
                                                                    inputRefs.current.delete(
                                                                        k,
                                                                    );
                                                                }
                                                            }}
                                                            data-testid={`mark-cell-${rowIdx}-${comp.key}`}
                                                            value={String(raw)}
                                                            disabled={
                                                                !abilities.canEdit
                                                            }
                                                            aria-invalid={
                                                                !valid
                                                            }
                                                            className="h-8 text-center font-mono text-xs"
                                                            onChange={(e) =>
                                                                updateCell(
                                                                    rowIdx,
                                                                    comp.key,
                                                                    e.target
                                                                        .value,
                                                                )
                                                            }
                                                            onPaste={(e) =>
                                                                handleCellPaste(
                                                                    e,
                                                                    rowIdx,
                                                                    colIdx,
                                                                )
                                                            }
                                                            onKeyDown={(e) =>
                                                                handleKeyDown(
                                                                    e,
                                                                    rowIdx,
                                                                    colIdx,
                                                                )
                                                            }
                                                        />
                                                    </TableCell>
                                                );
                                            })}
                                            <TableCell className="p-1">
                                                <Select
                                                    disabled={
                                                        !abilities.canEdit
                                                    }
                                                    value={
                                                        row.status_code ??
                                                        'normal'
                                                    }
                                                    onValueChange={(v) => {
                                                        const nextCode =
                                                            v === 'normal'
                                                                ? null
                                                                : v;
                                                        setRows((prev) => {
                                                            const next =
                                                                prev.map(
                                                                    (r, i) =>
                                                                        i ===
                                                                        rowIdx
                                                                            ? {
                                                                                  ...r,
                                                                                  status_code:
                                                                                      nextCode,
                                                                              }
                                                                            : r,
                                                                );
                                                            scheduleAutosave(
                                                                next,
                                                            );

                                                            return next;
                                                        });
                                                    }}
                                                >
                                                    <SelectTrigger className="h-8 text-xs">
                                                        <SelectValue />
                                                    </SelectTrigger>
                                                    <SelectContent>
                                                        <SelectItem value="normal">
                                                            Normal
                                                        </SelectItem>
                                                        {specialStatuses.map(
                                                            (st) => (
                                                                <SelectItem
                                                                    key={st}
                                                                    value={st}
                                                                >
                                                                    {st}
                                                                </SelectItem>
                                                            ),
                                                        )}
                                                    </SelectContent>
                                                </Select>
                                            </TableCell>
                                            {hasAttendanceComponent && (
                                                <TableCell className="p-1">
                                                    <Input
                                                        disabled={
                                                            !abilities.canEdit
                                                        }
                                                        placeholder={
                                                            attChanged
                                                                ? 'Reason required...'
                                                                : 'Optional'
                                                        }
                                                        value={
                                                            row.attendance_override_reason ??
                                                            ''
                                                        }
                                                        className="h-8 text-xs"
                                                        onChange={(e) => {
                                                            const val =
                                                                e.target.value;
                                                            setRows((prev) => {
                                                                const next =
                                                                    prev.map(
                                                                        (
                                                                            r,
                                                                            i,
                                                                        ) =>
                                                                            i ===
                                                                            rowIdx
                                                                                ? {
                                                                                      ...r,
                                                                                      attendance_override_reason:
                                                                                          val,
                                                                                  }
                                                                                : r,
                                                                    );
                                                                scheduleAutosave(
                                                                    next,
                                                                );

                                                                return next;
                                                            });
                                                        }}
                                                    />
                                                </TableCell>
                                            )}
                                            <TableCell className="text-center font-mono font-semibold">
                                                {row.total_score ?? '-'}
                                            </TableCell>
                                            <TableCell className="text-center">
                                                {row.grade ? (
                                                    <Badge
                                                        variant={
                                                            row.passed
                                                                ? 'default'
                                                                : 'destructive'
                                                        }
                                                    >
                                                        {row.grade}
                                                    </Badge>
                                                ) : (
                                                    '-'
                                                )}
                                            </TableCell>
                                        </TableRow>
                                    );
                                })}
                            </TableBody>
                        </Table>
                    </CardContent>
                </Card>

                {workflowLogs.length > 0 && (
                    <Card>
                        <CardHeader>
                            <CardTitle className="text-base">
                                Approval Audit Log
                            </CardTitle>
                        </CardHeader>
                        <CardContent className="space-y-2 text-sm">
                            {workflowLogs.map((l) => (
                                <div
                                    key={l.id}
                                    className="flex flex-wrap items-center justify-between border-b pb-1.5 text-xs"
                                >
                                    <span>
                                        <strong className="uppercase">
                                            {l.action}
                                        </strong>
                                        : {l.from_status} → {l.to_status} by{' '}
                                        {l.actor_name}
                                        {l.comment ? ` — "${l.comment}"` : ''}
                                    </span>
                                    <span className="text-muted-foreground">
                                        {l.created_at}
                                    </span>
                                </div>
                            ))}
                        </CardContent>
                    </Card>
                )}

                <Dialog
                    open={transitionDialog !== null}
                    onOpenChange={(open) => !open && setTransitionDialog(null)}
                >
                    <DialogContent>
                        <DialogHeader>
                            <DialogTitle>
                                {transitionDialog === 'unlock'
                                    ? 'Unlock Approved/Locked Marks'
                                    : 'Return Marks for Correction'}
                            </DialogTitle>
                            <DialogDescription>
                                A reason / comment is required and recorded in
                                the audit log.
                            </DialogDescription>
                        </DialogHeader>
                        <Textarea
                            placeholder="Enter detailed reason..."
                            value={transitionComment}
                            onChange={(e) =>
                                setTransitionComment(e.target.value)
                            }
                            required
                        />
                        <DialogFooter>
                            <Button
                                variant="destructive"
                                disabled={transitionComment.trim() === ''}
                                onClick={() =>
                                    transitionDialog &&
                                    runTransition(
                                        transitionDialog,
                                        transitionComment,
                                    )
                                }
                            >
                                Confirm{' '}
                                {transitionDialog === 'unlock'
                                    ? 'Unlock'
                                    : 'Return'}
                            </Button>
                        </DialogFooter>
                    </DialogContent>
                </Dialog>
            </div>
        </>
    );
}

MarksEdit.layout = {
    breadcrumbs: [{ title: 'Marks & Workflow', href: marksIndex() }],
};
