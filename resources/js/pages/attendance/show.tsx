import { Head, Link, router } from '@inertiajs/react';
import {
    AlertTriangle,
    ArrowLeft,
    CalendarCheck2,
    CheckCheck,
    Clock,
    Lock,
    Plus,
    RefreshCw,
    Save,
    Settings2,
    Unlock,
    Upload,
} from 'lucide-react';
import { useState } from 'react';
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
import { Label } from '@/components/ui/label';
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
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import {
    index as attendanceIndex,
    show as attendanceShow,
} from '@/routes/attendance';
import { update as updateConfigRoute } from '@/routes/attendance/config';
import { index as attendanceImportsIndex } from '@/routes/attendance-imports';
import {
    submit as submitMonthlyRoute,
    unlock as unlockMonthlyRoute,
} from '@/routes/attendance/monthly';
import {
    save as saveSessionRoute,
    store as storeSessionRoute,
} from '@/routes/attendance/sessions';
import { syncAttendance as syncAttendanceMarksRoute } from '@/routes/marks';

type ChecklistEntry = {
    enrollment_id: number;
    student_id: number;
    student_code: string;
    student_name: string;
    enrollment_status: string;
    enrollment_status_label: string;
    status: 'present' | 'absent' | 'late' | 'excused';
    credit: number;
    remarks: string;
    late_credit_default: number;
    excused_credit_default: number;
};

type SessionSummary = {
    id: number;
    session_date: string;
    year_month: string;
    session_number: number;
    duration_minutes: number;
    topic: string | null;
    status: string;
    status_label: string;
    counts_as_held: boolean;
    session_credit: number;
    marked_at: string | null;
    outside_edit_window: boolean;
    month_locked: boolean;
    present_count: number;
    absent_count: number;
    late_count: number;
    excused_count: number;
};

type SelectedSession = {
    id: number;
    session_date: string;
    year_month: string;
    session_number: number;
    duration_minutes: number;
    topic: string | null;
    status: string;
    session_credit: number;
    marked_at: string | null;
    outside_edit_window: boolean;
    month_locked: boolean;
    checklist: ChecklistEntry[];
};

type MonthlyRow = {
    id: number | null;
    year_month: string;
    due_date: string;
    status: string;
    is_locked: boolean;
    is_late: boolean;
    days_late: number;
    is_overdue: boolean;
    sessions_count: number;
    held_credit_total: number;
    submitted_by: string | null;
    submitted_at: string | null;
    unlock_reason: string | null;
};

type StudentSummary = {
    enrollment_id: number;
    student_code: string;
    student_name: string;
    enrollment_status: string;
    attended_credit: number;
    held_credit: number;
    percentage: number;
    projected_score: number;
};

type OfferingMeta = {
    id: number;
    batch_label: string;
    subject_code: string;
    subject_name: string;
    semester_name: string;
    shift_label: string;
    schedule: string | null;
    teacher_name: string;
    component_max: number | null;
    has_marks_component: boolean;
};

type AttendanceConfig = {
    formula: string;
    target_held_credit: number | null;
    round_precision: number;
    round_mode: string;
    default_session_credit: number;
    default_duration_minutes: number;
    late_credit_factor: number;
    excused_credit_factor: number;
};

const STATUS_OPTIONS: Array<{
    value: ChecklistEntry['status'];
    label: string;
}> = [
    { value: 'present', label: 'Present' },
    { value: 'absent', label: 'Absent' },
    { value: 'late', label: 'Late' },
    { value: 'excused', label: 'Excused' },
];

export default function AttendanceShow({
    offering,
    counters,
    sessions,
    selectedSession,
    todaySessionId,
    studentSummaries,
    monthlySubmissions,
    attendanceConfig,
    editWindowSettings,
    abilities,
}: {
    offering: OfferingMeta;
    counters: {
        total: number;
        active: number;
        completed: number;
        bt: number;
        bt_to: number;
        bt_from: number;
        dout: number;
    };
    sessions: SessionSummary[];
    selectedSession: SelectedSession | null;
    todaySessionId: number | null;
    studentSummaries: StudentSummary[];
    monthlySubmissions: MonthlyRow[];
    attendanceConfig: AttendanceConfig;
    editWindowSettings: {
        edit_window_hours: number;
        lock_teacher_after_edit_window: boolean;
        accounts_submission_due_day: number;
    };
    abilities: {
        canManage: boolean;
        canSubmitMonthly: boolean;
        canUnlockMonthly: boolean;
        isTeacher: boolean;
    };
}) {
    const [entries, setEntries] = useState<ChecklistEntry[]>(
        selectedSession?.checklist ?? [],
    );
    const [sessionTopic, setSessionTopic] = useState(
        selectedSession?.topic ?? '',
    );
    const [sessionStatus, setSessionStatus] = useState(
        selectedSession?.status ?? 'held',
    );
    const [sessionCredit, setSessionCredit] = useState(
        String(
            selectedSession?.session_credit ??
                attendanceConfig.default_session_credit,
        ),
    );
    const [editReason, setEditReason] = useState('');
    const [saving, setSaving] = useState(false);

    const [newSessionOpen, setNewSessionOpen] = useState(false);
    const [newDate, setNewDate] = useState(
        new Date().toISOString().slice(0, 10),
    );
    const [newNumber, setNewNumber] = useState(
        String((sessions[0]?.session_number ?? 0) + 1),
    );
    const [newDuration, setNewDuration] = useState(
        String(attendanceConfig.default_duration_minutes),
    );
    const [newTopic, setNewTopic] = useState('');
    const [newStatus, setNewStatus] = useState('held');
    const [newCredit, setNewCredit] = useState(
        String(attendanceConfig.default_session_credit),
    );

    const [configOpen, setConfigOpen] = useState(false);
    const [cfgState, setCfgState] =
        useState<AttendanceConfig>(attendanceConfig);

    const [unlockTarget, setUnlockTarget] = useState<MonthlyRow | null>(null);
    const [unlockReason, setUnlockReason] = useState('');

    const isSessionEditable =
        abilities.canManage &&
        selectedSession !== null &&
        !selectedSession.month_locked &&
        !(
            selectedSession.outside_edit_window &&
            editWindowSettings.lock_teacher_after_edit_window &&
            abilities.isTeacher
        );

    const defaultCreditFor = (
        status: ChecklistEntry['status'],
        baseCredit: number,
    ): number => {
        if (sessionStatus === 'cancelled') {
            return 0;
        }
        if (status === 'absent') {
            return 0;
        }
        if (status === 'late') {
            return Number(
                (baseCredit * attendanceConfig.late_credit_factor).toFixed(2),
            );
        }
        if (status === 'excused') {
            return Number(
                (baseCredit * attendanceConfig.excused_credit_factor).toFixed(
                    2,
                ),
            );
        }

        return Number(baseCredit.toFixed(2));
    };

    const updateStudentStatus = (
        enrollmentId: number,
        status: ChecklistEntry['status'],
    ) => {
        const baseCredit = Number(sessionCredit) || 0;
        setEntries((prev) =>
            prev.map((row) =>
                row.enrollment_id === enrollmentId
                    ? {
                          ...row,
                          status,
                          credit: defaultCreditFor(status, baseCredit),
                      }
                    : row,
            ),
        );
    };

    const applyBulkStatus = (status: ChecklistEntry['status']) => {
        const baseCredit = Number(sessionCredit) || 0;
        setEntries((prev) =>
            prev.map((row) => ({
                ...row,
                status,
                credit: defaultCreditFor(status, baseCredit),
            })),
        );
    };

    const handleSaveAttendance = () => {
        if (!selectedSession) {
            return;
        }
        if (selectedSession.outside_edit_window && editReason.trim() === '') {
            toast.error(
                `An audit reason is required past the ${editWindowSettings.edit_window_hours}-hour edit window.`,
            );
            return;
        }
        setSaving(true);
        router.post(
            saveSessionRoute.url(selectedSession.id),
            {
                entries: entries.map((e) => ({
                    enrollment_id: e.enrollment_id,
                    status: e.status,
                    credit: e.credit,
                    remarks: e.remarks || null,
                })),
                edit_reason: editReason.trim() || null,
                session: {
                    topic: sessionTopic || null,
                    status: sessionStatus,
                    session_credit: Number(sessionCredit) || 0,
                },
            },
            {
                preserveScroll: true,
                onFinish: () => setSaving(false),
            },
        );
    };

    const handleQuickToday = () => {
        if (todaySessionId) {
            router.get(
                attendanceShow.url(offering.id, {
                    query: { session: todaySessionId },
                }),
            );
            return;
        }
        router.post(storeSessionRoute.url(offering.id), {
            session_date: new Date().toISOString().slice(0, 10),
            status: 'held',
            session_credit: attendanceConfig.default_session_credit,
            duration_minutes: attendanceConfig.default_duration_minutes,
        });
    };

    const handleCreateSession = (e: React.FormEvent) => {
        e.preventDefault();
        router.post(
            storeSessionRoute.url(offering.id),
            {
                session_date: newDate,
                session_number: Number(newNumber) || null,
                duration_minutes: Number(newDuration) || 120,
                topic: newTopic || null,
                status: newStatus,
                session_credit: Number(newCredit) || 1,
            },
            {
                onSuccess: () => setNewSessionOpen(false),
            },
        );
    };

    const handleSaveConfig = (e: React.FormEvent) => {
        e.preventDefault();
        router.post(updateConfigRoute.url(offering.id), cfgState, {
            onSuccess: () => setConfigOpen(false),
        });
    };

    return (
        <>
            <Head title={`Attendance — ${offering.subject_name}`} />
            <div className="flex flex-1 flex-col gap-5 p-4 md:p-6">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <div>
                        <Button
                            asChild
                            variant="ghost"
                            size="sm"
                            className="mb-1 px-0"
                        >
                            <Link href={attendanceIndex()}>
                                <ArrowLeft className="mr-1.5 h-4 w-4" />
                                All Offerings
                            </Link>
                        </Button>
                        <h1 className="text-2xl font-semibold">
                            {offering.subject_name} ({offering.subject_code})
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            {offering.batch_label} • {offering.semester_name} •{' '}
                            {offering.shift_label} • Teacher:{' '}
                            {offering.teacher_name}
                        </p>
                    </div>

                    <div className="flex flex-wrap items-center gap-2">
                        {abilities.canManage && (
                            <>
                                <Button size="sm" onClick={handleQuickToday}>
                                    <CalendarCheck2 className="mr-1.5 h-4 w-4" />
                                    {todaySessionId
                                        ? "Open Today's Session"
                                        : "Start Today's Session"}
                                </Button>
                                <Button
                                    size="sm"
                                    variant="outline"
                                    onClick={() => setNewSessionOpen(true)}
                                >
                                    <Plus className="mr-1.5 h-4 w-4" />
                                    New Session
                                </Button>
                                <Button
                                    size="sm"
                                    variant="outline"
                                    onClick={() => setConfigOpen(true)}
                                >
                                    <Settings2 className="mr-1.5 h-4 w-4" />
                                    Formula Rules
                                </Button>
                                <Button size="sm" variant="outline" asChild>
                                    <Link href={attendanceImportsIndex()}>
                                        <Upload className="mr-1.5 h-4 w-4" />
                                        Import XLSX
                                    </Link>
                                </Button>
                            </>
                        )}
                        {abilities.canManage &&
                            offering.has_marks_component && (
                                <Button
                                    size="sm"
                                    variant="secondary"
                                    onClick={() =>
                                        router.post(
                                            syncAttendanceMarksRoute.url(
                                                offering.id,
                                            ),
                                        )
                                    }
                                >
                                    <RefreshCw className="mr-1.5 h-4 w-4" />
                                    Sync Marks ({offering.component_max})
                                </Button>
                            )}
                    </div>
                </div>

                {/* Derived Student Status Counters */}
                <div className="grid gap-3 sm:grid-cols-2 md:grid-cols-5">
                    <Card>
                        <CardHeader className="py-3">
                            <CardDescription>Total Students</CardDescription>
                            <CardTitle className="text-xl">
                                {counters.total}
                            </CardTitle>
                        </CardHeader>
                    </Card>
                    <Card>
                        <CardHeader className="py-3">
                            <CardDescription>
                                Active / Completed
                            </CardDescription>
                            <CardTitle className="text-xl">
                                {counters.active + counters.completed}
                            </CardTitle>
                        </CardHeader>
                    </Card>
                    <Card>
                        <CardHeader className="py-3">
                            <CardDescription>
                                BT (Transferred Out)
                            </CardDescription>
                            <CardTitle className="text-xl">
                                {counters.bt}
                            </CardTitle>
                        </CardHeader>
                    </Card>
                    <Card>
                        <CardHeader className="py-3">
                            <CardDescription>
                                BT From (Transferred In)
                            </CardDescription>
                            <CardTitle className="text-xl">
                                {counters.bt_from}
                            </CardTitle>
                        </CardHeader>
                    </Card>
                    <Card>
                        <CardHeader className="py-3">
                            <CardDescription>Dout (Drop Out)</CardDescription>
                            <CardTitle className="text-xl">
                                {counters.dout}
                            </CardTitle>
                        </CardHeader>
                    </Card>
                </div>

                <Tabs defaultValue="session" className="space-y-4">
                    <TabsList>
                        <TabsTrigger value="session">
                            Session Capture ({sessions.length})
                        </TabsTrigger>
                        <TabsTrigger value="marks">
                            Student Summary &amp; Marks (
                            {studentSummaries.length})
                        </TabsTrigger>
                        <TabsTrigger value="monthly">
                            Accounts Monthly Submission (
                            {monthlySubmissions.length})
                        </TabsTrigger>
                    </TabsList>

                    <TabsContent value="session" className="space-y-4">
                        <div className="grid gap-4 lg:grid-cols-4">
                            <Card className="lg:col-span-1">
                                <CardHeader>
                                    <CardTitle className="text-base">
                                        Class Sessions
                                    </CardTitle>
                                </CardHeader>
                                <CardContent className="space-y-2">
                                    {sessions.length === 0 && (
                                        <p className="text-sm text-muted-foreground">
                                            No sessions recorded yet. Start
                                            Today&apos;s Session or import from
                                            XLSX.
                                        </p>
                                    )}
                                    {sessions.map((s) => (
                                        <button
                                            key={s.id}
                                            type="button"
                                            onClick={() =>
                                                router.get(
                                                    attendanceShow.url(
                                                        offering.id,
                                                        {
                                                            query: {
                                                                session: s.id,
                                                            },
                                                        },
                                                    ),
                                                )
                                            }
                                            className={`w-full rounded-md border p-2.5 text-left transition ${
                                                selectedSession?.id === s.id
                                                    ? 'border-primary bg-primary/5'
                                                    : 'hover:bg-muted/50'
                                            }`}
                                        >
                                            <div className="flex items-center justify-between text-sm font-medium">
                                                <span>
                                                    Class #{s.session_number}
                                                </span>
                                                <Badge
                                                    variant={
                                                        s.counts_as_held
                                                            ? 'secondary'
                                                            : 'outline'
                                                    }
                                                >
                                                    {s.status_label}
                                                </Badge>
                                            </div>
                                            <div className="mt-0.5 flex items-center justify-between text-xs text-muted-foreground">
                                                <span>{s.session_date}</span>
                                                <span>
                                                    {s.session_credit} cr •{' '}
                                                    {s.duration_minutes}m
                                                </span>
                                            </div>
                                            <div className="mt-1 flex items-center gap-1.5 text-xs">
                                                <span>P:{s.present_count}</span>
                                                <span>A:{s.absent_count}</span>
                                                {s.month_locked && (
                                                    <Lock className="ml-auto h-3 w-3 text-amber-600" />
                                                )}
                                                {!s.month_locked &&
                                                    s.outside_edit_window && (
                                                        <Clock className="ml-auto h-3 w-3 text-amber-600" />
                                                    )}
                                            </div>
                                        </button>
                                    ))}
                                </CardContent>
                            </Card>

                            <Card className="lg:col-span-3">
                                {selectedSession === null ? (
                                    <CardContent className="py-10 text-center text-muted-foreground">
                                        Select or create a class session to
                                        record attendance.
                                    </CardContent>
                                ) : (
                                    <>
                                        <CardHeader className="space-y-3">
                                            <div className="flex flex-wrap items-center justify-between gap-2">
                                                <div>
                                                    <CardTitle>
                                                        Class #
                                                        {
                                                            selectedSession.session_number
                                                        }{' '}
                                                        —{' '}
                                                        {
                                                            selectedSession.session_date
                                                        }
                                                    </CardTitle>
                                                    <CardDescription>
                                                        Duration:{' '}
                                                        {
                                                            selectedSession.duration_minutes
                                                        }{' '}
                                                        min • Edit window:{' '}
                                                        {
                                                            editWindowSettings.edit_window_hours
                                                        }
                                                        h
                                                    </CardDescription>
                                                </div>
                                                <div className="flex flex-wrap gap-2">
                                                    {selectedSession.month_locked && (
                                                        <Badge
                                                            variant="destructive"
                                                            className="gap-1"
                                                        >
                                                            <Lock className="h-3 w-3" />
                                                            Month Locked for
                                                            Accounts
                                                        </Badge>
                                                    )}
                                                    {!selectedSession.month_locked &&
                                                        selectedSession.outside_edit_window && (
                                                            <Badge
                                                                variant="secondary"
                                                                className="gap-1"
                                                            >
                                                                <AlertTriangle className="h-3 w-3" />
                                                                Past{' '}
                                                                {
                                                                    editWindowSettings.edit_window_hours
                                                                }
                                                                h Window (Audit
                                                                Reason Required)
                                                            </Badge>
                                                        )}
                                                </div>
                                            </div>

                                            <div className="grid gap-3 md:grid-cols-3">
                                                <div className="space-y-1">
                                                    <Label className="text-xs">
                                                        Session Status
                                                    </Label>
                                                    <Select
                                                        value={sessionStatus}
                                                        disabled={
                                                            !isSessionEditable
                                                        }
                                                        onValueChange={
                                                            setSessionStatus
                                                        }
                                                    >
                                                        <SelectTrigger>
                                                            <SelectValue />
                                                        </SelectTrigger>
                                                        <SelectContent>
                                                            <SelectItem value="held">
                                                                Held
                                                            </SelectItem>
                                                            <SelectItem value="makeup">
                                                                Makeup
                                                            </SelectItem>
                                                            <SelectItem value="cancelled">
                                                                Cancelled (0
                                                                credit)
                                                            </SelectItem>
                                                        </SelectContent>
                                                    </Select>
                                                </div>
                                                <div className="space-y-1">
                                                    <Label className="text-xs">
                                                        Class Credit
                                                    </Label>
                                                    <Input
                                                        type="number"
                                                        step="0.25"
                                                        min="0"
                                                        max="4"
                                                        disabled={
                                                            !isSessionEditable
                                                        }
                                                        value={sessionCredit}
                                                        onChange={(e) =>
                                                            setSessionCredit(
                                                                e.target.value,
                                                            )
                                                        }
                                                    />
                                                </div>
                                                <div className="space-y-1">
                                                    <Label className="text-xs">
                                                        Topic
                                                    </Label>
                                                    <Input
                                                        placeholder="Lesson / Lab topic"
                                                        disabled={
                                                            !isSessionEditable
                                                        }
                                                        value={sessionTopic}
                                                        onChange={(e) =>
                                                            setSessionTopic(
                                                                e.target.value,
                                                            )
                                                        }
                                                    />
                                                </div>
                                            </div>

                                            {isSessionEditable && (
                                                <div className="flex flex-wrap items-center justify-between gap-2 border-t pt-3">
                                                    <div className="flex flex-wrap gap-1.5">
                                                        <Button
                                                            type="button"
                                                            size="sm"
                                                            variant="outline"
                                                            onClick={() =>
                                                                applyBulkStatus(
                                                                    'present',
                                                                )
                                                            }
                                                        >
                                                            <CheckCheck className="mr-1 h-3.5 w-3.5" />
                                                            All Present
                                                        </Button>
                                                        <Button
                                                            type="button"
                                                            size="sm"
                                                            variant="outline"
                                                            onClick={() =>
                                                                applyBulkStatus(
                                                                    'absent',
                                                                )
                                                            }
                                                        >
                                                            All Absent
                                                        </Button>
                                                        <Button
                                                            type="button"
                                                            size="sm"
                                                            variant="outline"
                                                            onClick={() =>
                                                                applyBulkStatus(
                                                                    'late',
                                                                )
                                                            }
                                                        >
                                                            All Late
                                                        </Button>
                                                    </div>

                                                    <Button
                                                        type="button"
                                                        size="sm"
                                                        disabled={saving}
                                                        onClick={
                                                            handleSaveAttendance
                                                        }
                                                    >
                                                        <Save className="mr-1.5 h-4 w-4" />
                                                        {saving
                                                            ? 'Saving...'
                                                            : 'Save Attendance'}
                                                    </Button>
                                                </div>
                                            )}

                                            {selectedSession.outside_edit_window &&
                                                isSessionEditable && (
                                                    <Alert>
                                                        <AlertDescription className="space-y-2">
                                                            <span className="block text-xs font-medium">
                                                                This session is
                                                                outside the
                                                                configured{' '}
                                                                {
                                                                    editWindowSettings.edit_window_hours
                                                                }
                                                                h edit window.
                                                                Enter an audit
                                                                reason to record
                                                                post-window
                                                                changes:
                                                            </span>
                                                            <Input
                                                                placeholder="Reason for late correction (audited)"
                                                                value={
                                                                    editReason
                                                                }
                                                                onChange={(e) =>
                                                                    setEditReason(
                                                                        e.target
                                                                            .value,
                                                                    )
                                                                }
                                                            />
                                                        </AlertDescription>
                                                    </Alert>
                                                )}
                                        </CardHeader>

                                        <CardContent>
                                            <Table>
                                                <TableHeader>
                                                    <TableRow>
                                                        <TableHead>
                                                            ID
                                                        </TableHead>
                                                        <TableHead>
                                                            Student
                                                        </TableHead>
                                                        <TableHead>
                                                            One-Tap Status
                                                        </TableHead>
                                                        <TableHead className="w-24">
                                                            Credit
                                                        </TableHead>
                                                        <TableHead>
                                                            Remarks
                                                        </TableHead>
                                                    </TableRow>
                                                </TableHeader>
                                                <TableBody>
                                                    {entries.map((row) => (
                                                        <TableRow
                                                            key={
                                                                row.enrollment_id
                                                            }
                                                        >
                                                            <TableCell className="font-mono text-xs">
                                                                {
                                                                    row.student_code
                                                                }
                                                            </TableCell>
                                                            <TableCell>
                                                                <div className="font-medium">
                                                                    {
                                                                        row.student_name
                                                                    }
                                                                </div>
                                                                {row.enrollment_status !==
                                                                    'active' && (
                                                                    <Badge
                                                                        variant="outline"
                                                                        className="mt-0.5 text-[10px]"
                                                                    >
                                                                        {
                                                                            row.enrollment_status_label
                                                                        }
                                                                    </Badge>
                                                                )}
                                                            </TableCell>
                                                            <TableCell>
                                                                <div className="flex flex-wrap gap-1">
                                                                    {STATUS_OPTIONS.map(
                                                                        (
                                                                            opt,
                                                                        ) => (
                                                                            <Button
                                                                                key={
                                                                                    opt.value
                                                                                }
                                                                                type="button"
                                                                                size="sm"
                                                                                className="h-7 px-2 text-xs"
                                                                                disabled={
                                                                                    !isSessionEditable
                                                                                }
                                                                                variant={
                                                                                    row.status ===
                                                                                    opt.value
                                                                                        ? opt.value ===
                                                                                          'absent'
                                                                                            ? 'destructive'
                                                                                            : 'default'
                                                                                        : 'outline'
                                                                                }
                                                                                onClick={() =>
                                                                                    updateStudentStatus(
                                                                                        row.enrollment_id,
                                                                                        opt.value,
                                                                                    )
                                                                                }
                                                                            >
                                                                                {
                                                                                    opt.label
                                                                                }
                                                                            </Button>
                                                                        ),
                                                                    )}
                                                                </div>
                                                            </TableCell>
                                                            <TableCell>
                                                                <Input
                                                                    type="number"
                                                                    step="0.25"
                                                                    min="0"
                                                                    max={
                                                                        sessionCredit
                                                                    }
                                                                    disabled={
                                                                        !isSessionEditable ||
                                                                        sessionStatus ===
                                                                            'cancelled'
                                                                    }
                                                                    value={
                                                                        row.credit
                                                                    }
                                                                    onChange={(
                                                                        e,
                                                                    ) => {
                                                                        const val =
                                                                            Number(
                                                                                e
                                                                                    .target
                                                                                    .value,
                                                                            ) ||
                                                                            0;
                                                                        setEntries(
                                                                            (
                                                                                prev,
                                                                            ) =>
                                                                                prev.map(
                                                                                    (
                                                                                        item,
                                                                                    ) =>
                                                                                        item.enrollment_id ===
                                                                                        row.enrollment_id
                                                                                            ? {
                                                                                                  ...item,
                                                                                                  credit: val,
                                                                                              }
                                                                                            : item,
                                                                                ),
                                                                        );
                                                                    }}
                                                                />
                                                            </TableCell>
                                                            <TableCell>
                                                                <Input
                                                                    placeholder="Optional note"
                                                                    disabled={
                                                                        !isSessionEditable
                                                                    }
                                                                    value={
                                                                        row.remarks
                                                                    }
                                                                    onChange={(
                                                                        e,
                                                                    ) => {
                                                                        const val =
                                                                            e
                                                                                .target
                                                                                .value;
                                                                        setEntries(
                                                                            (
                                                                                prev,
                                                                            ) =>
                                                                                prev.map(
                                                                                    (
                                                                                        item,
                                                                                    ) =>
                                                                                        item.enrollment_id ===
                                                                                        row.enrollment_id
                                                                                            ? {
                                                                                                  ...item,
                                                                                                  remarks:
                                                                                                      val,
                                                                                              }
                                                                                            : item,
                                                                                ),
                                                                        );
                                                                    }}
                                                                />
                                                            </TableCell>
                                                        </TableRow>
                                                    ))}
                                                </TableBody>
                                            </Table>
                                        </CardContent>
                                    </>
                                )}
                            </Card>
                        </div>
                    </TabsContent>

                    <TabsContent value="marks">
                        <Card>
                            <CardHeader>
                                <CardTitle>
                                    Offering Attendance Credits &amp; Calculated
                                    Marks
                                </CardTitle>
                                <CardDescription>
                                    Formula: {attendanceConfig.formula} •
                                    Rounding: {attendanceConfig.round_mode} (
                                    {attendanceConfig.round_precision} dp) •
                                    Scheme Attendance Max:{' '}
                                    {offering.component_max ?? 'None'}
                                </CardDescription>
                            </CardHeader>
                            <CardContent>
                                <Table>
                                    <TableHeader>
                                        <TableRow>
                                            <TableHead>Student ID</TableHead>
                                            <TableHead>Name</TableHead>
                                            <TableHead>Enrollment</TableHead>
                                            <TableHead>
                                                Attended Credit
                                            </TableHead>
                                            <TableHead>Held Credit</TableHead>
                                            <TableHead>Percentage</TableHead>
                                            <TableHead>
                                                Attendance Mark
                                            </TableHead>
                                        </TableRow>
                                    </TableHeader>
                                    <TableBody>
                                        {studentSummaries.map((s) => (
                                            <TableRow key={s.enrollment_id}>
                                                <TableCell className="font-mono text-xs">
                                                    {s.student_code}
                                                </TableCell>
                                                <TableCell>
                                                    {s.student_name}
                                                </TableCell>
                                                <TableCell>
                                                    {s.enrollment_status}
                                                </TableCell>
                                                <TableCell>
                                                    {s.attended_credit}
                                                </TableCell>
                                                <TableCell>
                                                    {s.held_credit}
                                                </TableCell>
                                                <TableCell>
                                                    {s.percentage}%
                                                </TableCell>
                                                <TableCell className="font-semibold">
                                                    {s.projected_score}
                                                    {offering.component_max
                                                        ? ` / ${offering.component_max}`
                                                        : ''}
                                                </TableCell>
                                            </TableRow>
                                        ))}
                                    </TableBody>
                                </Table>
                            </CardContent>
                        </Card>
                    </TabsContent>

                    <TabsContent value="monthly">
                        <Card>
                            <CardHeader>
                                <CardTitle>
                                    Monthly Submission to Accounts (Due Day{' '}
                                    {
                                        editWindowSettings.accounts_submission_due_day
                                    }
                                    )
                                </CardTitle>
                                <CardDescription>
                                    Submitting a month locks its class sessions
                                    and attendance records. Submissions after
                                    the{' '}
                                    {
                                        editWindowSettings.accounts_submission_due_day
                                    }
                                    th are flagged Late.
                                </CardDescription>
                            </CardHeader>
                            <CardContent>
                                <Table>
                                    <TableHeader>
                                        <TableRow>
                                            <TableHead>Month</TableHead>
                                            <TableHead>Due Date</TableHead>
                                            <TableHead>
                                                Sessions / Credit
                                            </TableHead>
                                            <TableHead>Status</TableHead>
                                            <TableHead>Timeliness</TableHead>
                                            <TableHead className="text-right">
                                                Action
                                            </TableHead>
                                        </TableRow>
                                    </TableHeader>
                                    <TableBody>
                                        {monthlySubmissions.map((m) => (
                                            <TableRow key={m.year_month}>
                                                <TableCell className="font-medium">
                                                    {m.year_month}
                                                </TableCell>
                                                <TableCell>
                                                    {m.due_date}
                                                </TableCell>
                                                <TableCell>
                                                    {m.sessions_count} sessions
                                                    ({m.held_credit_total} cr)
                                                </TableCell>
                                                <TableCell>
                                                    <Badge
                                                        variant={
                                                            m.is_locked
                                                                ? 'default'
                                                                : 'outline'
                                                        }
                                                    >
                                                        {m.is_locked
                                                            ? 'Locked & Submitted'
                                                            : 'Open'}
                                                    </Badge>
                                                </TableCell>
                                                <TableCell>
                                                    {m.is_locked ? (
                                                        m.is_late ? (
                                                            <Badge variant="destructive">
                                                                Late (+
                                                                {m.days_late}d)
                                                            </Badge>
                                                        ) : (
                                                            <Badge variant="secondary">
                                                                On Time
                                                            </Badge>
                                                        )
                                                    ) : m.is_overdue ? (
                                                        <Badge variant="destructive">
                                                            Overdue
                                                        </Badge>
                                                    ) : (
                                                        <span className="text-xs text-muted-foreground">
                                                            Pending
                                                        </span>
                                                    )}
                                                </TableCell>
                                                <TableCell className="text-right">
                                                    {!m.is_locked &&
                                                        abilities.canSubmitMonthly && (
                                                            <Button
                                                                size="sm"
                                                                onClick={() =>
                                                                    router.post(
                                                                        submitMonthlyRoute.url(
                                                                            offering.id,
                                                                        ),
                                                                        {
                                                                            year_month:
                                                                                m.year_month,
                                                                        },
                                                                    )
                                                                }
                                                            >
                                                                <Lock className="mr-1.5 h-3.5 w-3.5" />
                                                                Submit to
                                                                Accounts
                                                            </Button>
                                                        )}
                                                    {m.is_locked &&
                                                        m.id !== null &&
                                                        abilities.canUnlockMonthly && (
                                                            <Button
                                                                size="sm"
                                                                variant="outline"
                                                                onClick={() =>
                                                                    setUnlockTarget(
                                                                        m,
                                                                    )
                                                                }
                                                            >
                                                                <Unlock className="mr-1.5 h-3.5 w-3.5" />
                                                                Unlock
                                                            </Button>
                                                        )}
                                                </TableCell>
                                            </TableRow>
                                        ))}
                                    </TableBody>
                                </Table>
                            </CardContent>
                        </Card>
                    </TabsContent>
                </Tabs>

                {/* New Session Dialog */}
                <Dialog open={newSessionOpen} onOpenChange={setNewSessionOpen}>
                    <DialogContent>
                        <DialogHeader>
                            <DialogTitle>Create Class Session</DialogTitle>
                            <DialogDescription>
                                Creates a session and initializes active
                                students as Present by default.
                            </DialogDescription>
                        </DialogHeader>
                        <form
                            onSubmit={handleCreateSession}
                            className="space-y-3"
                        >
                            <div className="grid grid-cols-2 gap-3">
                                <div className="space-y-1">
                                    <Label>Date</Label>
                                    <Input
                                        type="date"
                                        required
                                        value={newDate}
                                        onChange={(e) =>
                                            setNewDate(e.target.value)
                                        }
                                    />
                                </div>
                                <div className="space-y-1">
                                    <Label>Class #</Label>
                                    <Input
                                        type="number"
                                        min="1"
                                        value={newNumber}
                                        onChange={(e) =>
                                            setNewNumber(e.target.value)
                                        }
                                    />
                                </div>
                            </div>
                            <div className="grid grid-cols-3 gap-3">
                                <div className="space-y-1">
                                    <Label>Type</Label>
                                    <Select
                                        value={newStatus}
                                        onValueChange={setNewStatus}
                                    >
                                        <SelectTrigger>
                                            <SelectValue />
                                        </SelectTrigger>
                                        <SelectContent>
                                            <SelectItem value="held">
                                                Held
                                            </SelectItem>
                                            <SelectItem value="makeup">
                                                Makeup
                                            </SelectItem>
                                            <SelectItem value="cancelled">
                                                Cancelled
                                            </SelectItem>
                                        </SelectContent>
                                    </Select>
                                </div>
                                <div className="space-y-1">
                                    <Label>Credit</Label>
                                    <Input
                                        type="number"
                                        step="0.25"
                                        min="0"
                                        max="4"
                                        value={newCredit}
                                        onChange={(e) =>
                                            setNewCredit(e.target.value)
                                        }
                                    />
                                </div>
                                <div className="space-y-1">
                                    <Label>Minutes</Label>
                                    <Input
                                        type="number"
                                        min="15"
                                        max="600"
                                        value={newDuration}
                                        onChange={(e) =>
                                            setNewDuration(e.target.value)
                                        }
                                    />
                                </div>
                            </div>
                            <div className="space-y-1">
                                <Label>Topic</Label>
                                <Input
                                    placeholder="Optional class topic"
                                    value={newTopic}
                                    onChange={(e) =>
                                        setNewTopic(e.target.value)
                                    }
                                />
                            </div>
                            <DialogFooter>
                                <Button type="submit">Create Session</Button>
                            </DialogFooter>
                        </form>
                    </DialogContent>
                </Dialog>

                {/* Formula Config Dialog */}
                <Dialog open={configOpen} onOpenChange={setConfigOpen}>
                    <DialogContent>
                        <DialogHeader>
                            <DialogTitle>
                                Offering Attendance Formula Rules
                            </DialogTitle>
                            <DialogDescription>
                                Customize how attendance credits convert to the
                                scheme&apos;s Attendance mark component.
                            </DialogDescription>
                        </DialogHeader>
                        <form onSubmit={handleSaveConfig} className="space-y-3">
                            <div className="space-y-1">
                                <Label>Formula</Label>
                                <Select
                                    value={cfgState.formula}
                                    onValueChange={(v) =>
                                        setCfgState((p) => ({
                                            ...p,
                                            formula: v,
                                        }))
                                    }
                                >
                                    <SelectTrigger>
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="credit_ratio">
                                            (Attended / Held) x Component Max
                                        </SelectItem>
                                        <SelectItem value="fixed_target_credit">
                                            (Attended / Fixed Target) x
                                            Component Max
                                        </SelectItem>
                                    </SelectContent>
                                </Select>
                            </div>
                            {cfgState.formula === 'fixed_target_credit' && (
                                <div className="space-y-1">
                                    <Label>Target Held Credit</Label>
                                    <Input
                                        type="number"
                                        step="0.5"
                                        min="1"
                                        value={
                                            cfgState.target_held_credit ?? ''
                                        }
                                        onChange={(e) =>
                                            setCfgState((p) => ({
                                                ...p,
                                                target_held_credit:
                                                    e.target.value === ''
                                                        ? null
                                                        : Number(
                                                              e.target.value,
                                                          ),
                                            }))
                                        }
                                    />
                                </div>
                            )}
                            <div className="grid grid-cols-2 gap-3">
                                <div className="space-y-1">
                                    <Label>Rounding Mode</Label>
                                    <Select
                                        value={cfgState.round_mode}
                                        onValueChange={(v) =>
                                            setCfgState((p) => ({
                                                ...p,
                                                round_mode: v,
                                            }))
                                        }
                                    >
                                        <SelectTrigger>
                                            <SelectValue />
                                        </SelectTrigger>
                                        <SelectContent>
                                            <SelectItem value="half_up">
                                                Half Up (Standard)
                                            </SelectItem>
                                            <SelectItem value="half_even">
                                                Half Even
                                            </SelectItem>
                                            <SelectItem value="ceil">
                                                Ceil
                                            </SelectItem>
                                            <SelectItem value="floor">
                                                Floor
                                            </SelectItem>
                                            <SelectItem value="none">
                                                No Rounding
                                            </SelectItem>
                                        </SelectContent>
                                    </Select>
                                </div>
                                <div className="space-y-1">
                                    <Label>Rounding Precision</Label>
                                    <Input
                                        type="number"
                                        min="0"
                                        max="4"
                                        value={cfgState.round_precision}
                                        onChange={(e) =>
                                            setCfgState((p) => ({
                                                ...p,
                                                round_precision:
                                                    Number(e.target.value) || 0,
                                            }))
                                        }
                                    />
                                </div>
                            </div>
                            <div className="grid grid-cols-3 gap-3">
                                <div className="space-y-1">
                                    <Label>Session Credit</Label>
                                    <Input
                                        type="number"
                                        step="0.25"
                                        min="0.25"
                                        max="4"
                                        value={cfgState.default_session_credit}
                                        onChange={(e) =>
                                            setCfgState((p) => ({
                                                ...p,
                                                default_session_credit:
                                                    Number(e.target.value) || 1,
                                            }))
                                        }
                                    />
                                </div>
                                <div className="space-y-1">
                                    <Label>Late Factor</Label>
                                    <Input
                                        type="number"
                                        step="0.25"
                                        min="0"
                                        max="1"
                                        value={cfgState.late_credit_factor}
                                        onChange={(e) =>
                                            setCfgState((p) => ({
                                                ...p,
                                                late_credit_factor:
                                                    Number(e.target.value) || 0,
                                            }))
                                        }
                                    />
                                </div>
                                <div className="space-y-1">
                                    <Label>Excused Factor</Label>
                                    <Input
                                        type="number"
                                        step="0.25"
                                        min="0"
                                        max="1"
                                        value={cfgState.excused_credit_factor}
                                        onChange={(e) =>
                                            setCfgState((p) => ({
                                                ...p,
                                                excused_credit_factor:
                                                    Number(e.target.value) || 0,
                                            }))
                                        }
                                    />
                                </div>
                            </div>
                            <DialogFooter>
                                <Button type="submit">
                                    Save Formula Rules
                                </Button>
                            </DialogFooter>
                        </form>
                    </DialogContent>
                </Dialog>

                {/* Unlock Monthly Submission Dialog */}
                <Dialog
                    open={unlockTarget !== null}
                    onOpenChange={(open) => !open && setUnlockTarget(null)}
                >
                    <DialogContent>
                        <DialogHeader>
                            <DialogTitle>
                                Unlock Monthly Attendance (
                                {unlockTarget?.year_month})
                            </DialogTitle>
                            <DialogDescription>
                                Provide an audited reason before reopening
                                locked monthly attendance.
                            </DialogDescription>
                        </DialogHeader>
                        <div className="space-y-2">
                            <Label>Unlock Reason</Label>
                            <Input
                                required
                                placeholder="Reason for unlocking"
                                value={unlockReason}
                                onChange={(e) =>
                                    setUnlockReason(e.target.value)
                                }
                            />
                        </div>
                        <DialogFooter>
                            <Button
                                disabled={unlockReason.trim().length < 3}
                                onClick={() => {
                                    if (!unlockTarget?.id) {
                                        return;
                                    }
                                    router.post(
                                        unlockMonthlyRoute.url(unlockTarget.id),
                                        { unlock_reason: unlockReason },
                                        {
                                            onSuccess: () => {
                                                setUnlockTarget(null);
                                                setUnlockReason('');
                                            },
                                        },
                                    );
                                }}
                            >
                                Confirm Unlock
                            </Button>
                        </DialogFooter>
                    </DialogContent>
                </Dialog>
            </div>
        </>
    );
}
