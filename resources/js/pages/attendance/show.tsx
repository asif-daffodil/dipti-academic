import { Head, Link, router, useForm } from '@inertiajs/react';
import { CalendarPlus } from 'lucide-react';
import { useState } from 'react';
import { AttendanceChecklist } from '@/components/attendance-checklist';
import type { AttendanceDay } from '@/components/attendance-checklist';
import { AttendanceImportDialog } from '@/components/attendance-import-dialog';
import { ClassHeader } from '@/components/class-header';
import { EmptyState } from '@/components/data-table';
import InputError from '@/components/input-error';
import { SelectField } from '@/components/select-field';
import { SheetTools } from '@/components/sheet-tools';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { cn, longDate } from '@/lib/utils';
import {
    exportMethod as attendanceExport,
    print as attendancePrint,
    show as attendanceShow,
} from '@/routes/attendance';
import { store as storeSession } from '@/routes/attendance/sessions';
import { demo as attendanceDemo } from '@/routes/attendance-imports';
import { index as classesIndex } from '@/routes/offerings';
import type { ClassHeaderData } from '@/types/classes';

type Register = {
    sessions: Array<{
        id: number;
        date: string;
        short_date: string;
        credit: number;
    }>;
    rows: Array<{
        enrollment_id: number;
        student_code: string;
        student_name: string;
        class_status: string;
        credits: Array<number | null>;
        total: number;
        mark: number | null;
    }>;
    held_credit: number;
    mark_max: number | null;
};

type AttendanceShowProps = {
    classHeader: ClassHeaderData;
    register: Register;
    selectedSession: AttendanceDay | null;
    today: string;
    defaultCredit: number;
    editWindowHours: number;
    abilities: { canManage: boolean };
};

export default function AttendanceShow({
    classHeader,
    register,
    selectedSession,
    today,
    defaultCredit,
    editWindowHours,
    abilities,
}: AttendanceShowProps) {
    const [importing, setImporting] = useState(false);
    const classId = classHeader.id;
    const demoUrl = attendanceDemo.url({ query: { offering_id: classId } });

    return (
        <>
            <Head title={`${classHeader.title} attendance`} />
            <div className="flex flex-1 flex-col gap-6 p-4 md:p-6">
                <ClassHeader
                    data={classHeader}
                    active="attendance"
                    actions={
                        <SheetTools
                            demoUrl={abilities.canManage ? demoUrl : null}
                            onImportClick={
                                abilities.canManage
                                    ? () => setImporting(true)
                                    : undefined
                            }
                            exportUrl={attendanceExport.url(classId)}
                            printUrl={attendancePrint.url(classId)}
                        />
                    }
                />

                {abilities.canManage && (
                    <DayPicker
                        key={selectedSession?.id ?? 'new'}
                        classId={classId}
                        sessions={register.sessions}
                        today={today}
                        selectedDate={selectedSession?.session_date ?? null}
                        defaultCredit={defaultCredit}
                    />
                )}

                {selectedSession && (
                    <AttendanceChecklist
                        key={selectedSession.id}
                        session={selectedSession}
                        classId={classId}
                        canManage={abilities.canManage}
                        editWindowHours={editWindowHours}
                    />
                )}

                <RegisterGrid
                    register={register}
                    classId={classId}
                    selectedId={selectedSession?.id ?? null}
                />
            </div>
            {importing && (
                <AttendanceImportDialog
                    classId={classId}
                    demoUrl={demoUrl}
                    onClose={() => setImporting(false)}
                />
            )}
        </>
    );
}

function DayPicker({
    classId,
    sessions,
    today,
    selectedDate,
    defaultCredit,
}: {
    classId: number;
    sessions: Register['sessions'];
    today: string;
    selectedDate: string | null;
    defaultCredit: number;
}) {
    const form = useForm({
        session_date: selectedDate ?? today,
        session_credit: defaultCredit,
        status: 'held',
    });
    const existing = sessions.find(
        (session) => session.date === form.data.session_date,
    );
    const isOpen = existing !== undefined && existing.date === selectedDate;

    const open = (event: React.FormEvent) => {
        event.preventDefault();

        if (existing) {
            router.get(
                attendanceShow.url(classId, {
                    query: { session: existing.id },
                }),
            );
        } else {
            form.post(storeSession.url(classId));
        }
    };

    return (
        <form
            onSubmit={open}
            className="flex flex-wrap items-end gap-3 rounded-lg border bg-muted/30 p-4"
        >
            <div className="space-y-2">
                <Label htmlFor="attendance-date">Class date</Label>
                <Input
                    id="attendance-date"
                    type="date"
                    className="w-44 bg-background"
                    max={today}
                    required
                    value={form.data.session_date}
                    onChange={(event) =>
                        form.setData('session_date', event.target.value)
                    }
                />
                <InputError message={form.errors.session_date} />
            </div>
            {!existing && (
                <SelectField
                    className="w-44"
                    label="Counts as"
                    value={form.data.session_credit}
                    options={[
                        { value: 1, label: '1 class' },
                        { value: 2, label: '2 classes' },
                    ]}
                    onChange={(value) =>
                        form.setData('session_credit', Number(value))
                    }
                    error={form.errors.session_credit}
                />
            )}
            <Button type="submit" disabled={form.processing || isOpen}>
                <CalendarPlus />
                {existing ? 'Open this day' : 'Take attendance'}
            </Button>
        </form>
    );
}

function RegisterGrid({
    register,
    classId,
    selectedId,
}: {
    register: Register;
    classId: number;
    selectedId: number | null;
}) {
    if (register.sessions.length === 0) {
        return (
            <EmptyState title="No attendance yet">
                Choose the class date and press “Take attendance”. The full
                sheet builds up here day by day.
            </EmptyState>
        );
    }

    return (
        <section className="space-y-3" aria-labelledby="register-title">
            <div>
                <h2 id="register-title" className="text-base font-semibold">
                    Attendance sheet
                </h2>
                <p className="text-sm text-muted-foreground">
                    Press a date to open that day.
                    {register.mark_max !== null &&
                        ` The mark out of ${register.mark_max} goes to the Final sheet by itself.`}
                </p>
            </div>
            <div className="max-w-full overflow-x-auto rounded-lg border">
                <table className="text-sm">
                    <thead className="bg-muted/60 text-xs">
                        <tr>
                            <th
                                scope="col"
                                className="sticky left-0 z-10 min-w-44 bg-muted px-3 py-2 text-left font-medium"
                            >
                                Student
                            </th>
                            {register.sessions.map((session) => (
                                <th
                                    key={session.id}
                                    scope="col"
                                    className="px-1 py-1 font-medium"
                                >
                                    <Link
                                        href={attendanceShow(classId, {
                                            query: { session: session.id },
                                        })}
                                        aria-current={
                                            session.id === selectedId
                                                ? 'date'
                                                : undefined
                                        }
                                        title={longDate(session.date)}
                                        className={cn(
                                            'block rounded px-1.5 py-1 tabular-nums hover:bg-background',
                                            session.id === selectedId &&
                                                'bg-primary text-primary-foreground hover:bg-primary',
                                        )}
                                    >
                                        {session.short_date}
                                    </Link>
                                </th>
                            ))}
                            <th
                                scope="col"
                                className="px-3 py-2 font-medium whitespace-nowrap"
                            >
                                Total / {register.held_credit}
                            </th>
                            {register.mark_max !== null && (
                                <th
                                    scope="col"
                                    className="px-3 py-2 font-medium whitespace-nowrap"
                                >
                                    Mark / {register.mark_max}
                                </th>
                            )}
                        </tr>
                    </thead>
                    <tbody className="divide-y">
                        {register.rows.map((row) => (
                            <tr key={row.enrollment_id}>
                                <th
                                    scope="row"
                                    className="sticky left-0 z-10 bg-background px-3 py-2 text-left font-medium"
                                >
                                    {row.student_name}
                                    <span className="block text-xs font-normal text-muted-foreground tabular-nums">
                                        {row.student_code} · {row.class_status}
                                    </span>
                                </th>
                                {row.credits.map((credit, index) => (
                                    <td
                                        key={register.sessions[index].id}
                                        className={cn(
                                            'px-1 text-center tabular-nums',
                                            credit === 0 &&
                                                'font-semibold text-red-700 dark:text-red-400',
                                        )}
                                    >
                                        {credit === null
                                            ? '·'
                                            : credit === 0
                                              ? 'A'
                                              : credit}
                                    </td>
                                ))}
                                <td className="px-3 text-center font-medium tabular-nums">
                                    {row.total}
                                </td>
                                {register.mark_max !== null && (
                                    <td className="px-3 text-center font-medium tabular-nums">
                                        {row.mark ?? '—'}
                                    </td>
                                )}
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
        </section>
    );
}

AttendanceShow.layout = {
    breadcrumbs: [{ title: 'Classes', href: classesIndex() }],
};
