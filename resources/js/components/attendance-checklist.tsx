import { router } from '@inertiajs/react';
import { Check, Save, Trash2 } from 'lucide-react';
import { useState } from 'react';
import InputError from '@/components/input-error';
import { SelectField } from '@/components/select-field';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { formatEditWindow } from '@/lib/edit-window';
import { cn, longDate } from '@/lib/utils';
import { show as attendanceShow } from '@/routes/attendance';
import { save as saveSession } from '@/routes/attendance/sessions';

type Status = 'present' | 'absent' | 'late' | 'excused';

type ChecklistRow = {
    enrollment_id: number;
    student_code: string;
    student_name: string;
    enrollment_status: string;
    enrollment_status_label: string;
    status: Status;
    credit: number;
    remarks: string;
    late_credit_default: number;
    excused_credit_default: number;
};

export type AttendanceDay = {
    id: number;
    session_date: string;
    topic: string | null;
    session_credit: number;
    marked_at: string | null;
    outside_edit_window: boolean;
    edit_locked: boolean;
    checklist: ChecklistRow[];
};

const hasLeft = (row: ChecklistRow) =>
    ['do', 'bt'].includes(row.enrollment_status.toLowerCase());

/**
 * Present, Absent or Late for every student on one class day.
 */
export function AttendanceChecklist({
    session,
    classId,
    canManage,
    editWindowHours,
}: {
    session: AttendanceDay;
    classId: number;
    canManage: boolean;
    editWindowHours: number;
}) {
    const [rows, setRows] = useState(session.checklist);
    const [credit, setCredit] = useState(session.session_credit);
    const [topic, setTopic] = useState(session.topic ?? '');
    const [reason, setReason] = useState('');
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [processing, setProcessing] = useState(false);

    const readOnly = !canManage || session.edit_locked;
    const needsReason = session.outside_edit_window && !readOnly;
    const cannotSave = processing || (needsReason && !reason.trim());
    const presentCount = rows.filter((row) => row.status !== 'absent').length;

    const creditFor = (row: ChecklistRow, status: Status, full: number) => {
        const factor = full / (session.session_credit || 1);

        switch (status) {
            case 'present':
                return full;
            case 'late':
                return row.late_credit_default * factor;
            case 'excused':
                return row.excused_credit_default * factor;
            default:
                return 0;
        }
    };

    const mark = (enrollmentId: number, status: Status) =>
        setRows((current) =>
            current.map((row) =>
                row.enrollment_id === enrollmentId
                    ? { ...row, status, credit: creditFor(row, status, credit) }
                    : row,
            ),
        );

    const markAllPresent = () =>
        setRows((current) =>
            current.map((row) =>
                hasLeft(row) ? row : { ...row, status: 'present', credit },
            ),
        );

    const changeCredit = (value: number) => {
        setCredit(value);
        setRows((current) =>
            current.map((row) => ({
                ...row,
                credit: creditFor(row, row.status, value),
            })),
        );
    };

    const send = (status: 'held' | 'cancelled') => {
        router.post(
            saveSession.url(session.id),
            {
                entries: rows.map((row) => ({
                    enrollment_id: row.enrollment_id,
                    status: row.status,
                    credit: row.credit,
                    remarks: row.remarks,
                })),
                edit_reason: reason || null,
                session: { topic, status, session_credit: credit },
            },
            {
                preserveScroll: true,
                onStart: () => setProcessing(true),
                onFinish: () => setProcessing(false),
                onError: setErrors,
                onSuccess: () => {
                    setErrors({});

                    if (status === 'cancelled') {
                        router.get(
                            attendanceShow.url(classId),
                            {},
                            { replace: true },
                        );
                    }
                },
            },
        );
    };

    const removeDay = () => {
        if (
            window.confirm(
                `Remove ${longDate(session.session_date)} from the attendance sheet? It will no longer count for any student.`,
            )
        ) {
            send('cancelled');
        }
    };

    return (
        <section
            className="space-y-4 rounded-lg border p-4"
            aria-labelledby="checklist-title"
        >
            <div className="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h2
                        id="checklist-title"
                        className="text-base font-semibold"
                    >
                        {longDate(session.session_date)}
                    </h2>
                    <p
                        className="text-sm text-muted-foreground tabular-nums"
                        aria-live="polite"
                    >
                        {presentCount} present, {rows.length - presentCount}{' '}
                        absent
                        {session.marked_at === null && ' · not saved yet'}
                    </p>
                </div>
                {!readOnly && (
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        onClick={markAllPresent}
                    >
                        <Check /> All present
                    </Button>
                )}
            </div>

            {canManage && session.edit_locked && (
                <p className="rounded-md bg-muted p-3 text-sm">
                    Teachers can change attendance for{' '}
                    {formatEditWindow(editWindowHours)} after the class. Ask the
                    course coordinator or academic office to correct this day.
                </p>
            )}

            <ul className="divide-y rounded-md border">
                {rows.map((row, index) => (
                    <li
                        key={row.enrollment_id}
                        className="flex items-center gap-3 px-3 py-2"
                    >
                        <span className="w-6 text-right text-xs text-muted-foreground tabular-nums">
                            {index + 1}
                        </span>
                        <span className="min-w-0 flex-1">
                            <span className="block truncate text-sm font-medium">
                                {row.student_name}
                            </span>
                            <span className="text-xs text-muted-foreground tabular-nums">
                                {row.student_code}
                                {hasLeft(row) &&
                                    ` · ${row.enrollment_status_label}`}
                            </span>
                        </span>
                        <StatusButtons
                            row={row}
                            disabled={readOnly}
                            onChange={(status) =>
                                mark(row.enrollment_id, status)
                            }
                        />
                    </li>
                ))}
            </ul>

            {!readOnly && (
                <div className="flex flex-wrap items-end gap-3">
                    <div className="min-w-52 flex-1 space-y-2">
                        <Label htmlFor="attendance-topic">
                            Topic (optional)
                        </Label>
                        <Input
                            id="attendance-topic"
                            value={topic}
                            maxLength={255}
                            onChange={(event) => setTopic(event.target.value)}
                        />
                    </div>
                    <SelectField
                        className="w-36"
                        label="Counts as"
                        value={credit}
                        options={[
                            ...([1, 2].includes(credit)
                                ? []
                                : [
                                      {
                                          value: credit,
                                          label: `${credit} classes`,
                                      },
                                  ]),
                            { value: 1, label: '1 class' },
                            { value: 2, label: '2 classes' },
                        ]}
                        onChange={(value) => changeCredit(Number(value))}
                    />
                    {needsReason && (
                        <div className="min-w-52 flex-1 space-y-2">
                            <Label htmlFor="attendance-reason">
                                Why are you changing this old day?
                            </Label>
                            <Input
                                id="attendance-reason"
                                value={reason}
                                required
                                onChange={(event) =>
                                    setReason(event.target.value)
                                }
                            />
                        </div>
                    )}
                    <Button onClick={() => send('held')} disabled={cannotSave}>
                        <Save /> {processing ? 'Saving…' : 'Save attendance'}
                    </Button>
                    <Button
                        variant="ghost"
                        onClick={removeDay}
                        disabled={cannotSave}
                    >
                        <Trash2 /> Remove this day
                    </Button>
                </div>
            )}
            <InputError message={Object.values(errors)[0]} />
        </section>
    );
}

const STATUS_OPTIONS: Array<{
    value: Status;
    short: string;
    label: string;
    active: string;
}> = [
    {
        value: 'present',
        short: 'P',
        label: 'Present',
        active: 'border-emerald-700 bg-emerald-700 text-white',
    },
    {
        value: 'absent',
        short: 'A',
        label: 'Absent',
        active: 'border-red-700 bg-red-700 text-white',
    },
    {
        value: 'late',
        short: 'L',
        label: 'Late',
        active: 'border-amber-700 bg-amber-700 text-white',
    },
];

function StatusButtons({
    row,
    disabled,
    onChange,
}: {
    row: ChecklistRow;
    disabled: boolean;
    onChange: (status: Status) => void;
}) {
    return (
        <span
            role="group"
            aria-label={`Attendance of ${row.student_name}`}
            className="flex items-center gap-1.5"
        >
            {row.status === 'excused' && (
                <span className="text-xs text-muted-foreground">Excused</span>
            )}
            {STATUS_OPTIONS.map((option) => (
                <button
                    key={option.value}
                    type="button"
                    disabled={disabled}
                    aria-pressed={row.status === option.value}
                    aria-label={option.label}
                    title={option.label}
                    onClick={() => onChange(option.value)}
                    className={cn(
                        'size-10 rounded-md border text-sm font-semibold outline-none focus-visible:ring-[3px] focus-visible:ring-ring/50 disabled:cursor-not-allowed',
                        row.status === option.value
                            ? option.active
                            : 'text-muted-foreground enabled:hover:bg-muted disabled:opacity-40',
                    )}
                >
                    {option.short}
                </button>
            ))}
        </span>
    );
}
