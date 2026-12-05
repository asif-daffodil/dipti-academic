import { Head, Link, usePage } from '@inertiajs/react';
import {
    AlertTriangle,
    CalendarCheck2,
    CheckCircle2,
    Clock,
    Download,
    Lock,
    Upload,
} from 'lucide-react';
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
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { show as attendanceShow } from '@/routes/attendance';
import {
    demo as attendanceImportDemo,
    index as attendanceImportsIndex,
} from '@/routes/attendance-imports';

type OfferingCounters = {
    total: number;
    active: number;
    completed: number;
    bt: number;
    bt_to: number;
    bt_from: number;
    dout: number;
};

type OfferingRow = {
    id: number;
    batch_label: string;
    subject_code: string;
    subject_name: string;
    semester_name: string;
    shift_label: string;
    teacher_name: string;
    sessions_count: number;
    held_sessions_count: number;
    held_credit_total: number;
    today_session_id: number | null;
    counters: OfferingCounters;
    latest_submission: {
        year_month: string;
        status: string;
        is_locked: boolean;
        is_late: boolean;
        days_late: number;
    } | null;
    overdue_months_count: number;
};

type MonthlySubmissionRow = {
    id: number;
    offering_id: number;
    offering_label: string;
    teacher_name: string;
    year_month: string;
    due_date: string;
    status: string;
    is_locked: boolean;
    is_late: boolean;
    days_late: number;
    submitted_by: string | null;
    submitted_at: string | null;
};

type AttendanceSettings = {
    edit_window_hours: number;
    accounts_submission_due_day: number;
    default_session_credit: number;
    round_mode: string;
    round_precision: number;
};

export default function AttendanceIndex({
    offerings,
    recentSubmissions,
    attendanceSettings,
}: {
    offerings: OfferingRow[];
    recentSubmissions: MonthlySubmissionRow[];
    attendanceSettings: AttendanceSettings;
}) {
    const { auth } = usePage().props;
    const canImport = auth.can?.importAttendance ?? false;

    return (
        <>
            <Head title="Attendance Capture" />
            <div className="flex flex-1 flex-col gap-6 p-4 md:p-6">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <div>
                        <h1 className="text-2xl font-semibold">
                            Attendance Capture &amp; Monthly Accounts
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            Record one-tap daily sessions (
                            {attendanceSettings.edit_window_hours}h edit
                            window), derive Total/BT/Dout counters, and submit
                            locked monthly sheets to Accounts by day{' '}
                            {attendanceSettings.accounts_submission_due_day}.
                        </p>
                    </div>
                    {canImport && (
                        <div className="flex flex-wrap gap-2">
                            <Button asChild variant="outline">
                                <a href={attendanceImportDemo.url()}>
                                    <Download className="mr-1.5 h-4 w-4" />
                                    Download Demo XLSX
                                </a>
                            </Button>
                            <Button asChild variant="outline">
                                <Link href={attendanceImportsIndex()}>
                                    <Upload className="mr-1.5 h-4 w-4" />
                                    Import Attendance XLSX
                                </Link>
                            </Button>
                        </div>
                    )}
                </div>

                <Tabs defaultValue="offerings" className="space-y-4">
                    <TabsList>
                        <TabsTrigger value="offerings">
                            Offerings ({offerings.length})
                        </TabsTrigger>
                        <TabsTrigger value="submissions">
                            Accounts Submissions ({recentSubmissions.length})
                        </TabsTrigger>
                    </TabsList>

                    <TabsContent value="offerings">
                        <Card>
                            <CardHeader>
                                <CardTitle>Class Offerings</CardTitle>
                                <CardDescription>
                                    Select an offering to open today&apos;s
                                    class session, start a new session, or
                                    submit the month to Accounts.
                                </CardDescription>
                            </CardHeader>
                            <CardContent>
                                <Table>
                                    <TableHeader>
                                        <TableRow>
                                            <TableHead>
                                                Batch &amp; Subject
                                            </TableHead>
                                            <TableHead>Teacher</TableHead>
                                            <TableHead>
                                                Sessions / Credit
                                            </TableHead>
                                            <TableHead>
                                                Student Counters
                                            </TableHead>
                                            <TableHead>
                                                Accounts Status
                                            </TableHead>
                                            <TableHead className="text-right">
                                                Action
                                            </TableHead>
                                        </TableRow>
                                    </TableHeader>
                                    <TableBody>
                                        {offerings.length === 0 && (
                                            <TableRow>
                                                <TableCell
                                                    colSpan={6}
                                                    className="text-center text-muted-foreground"
                                                >
                                                    No offerings available for
                                                    your role.
                                                </TableCell>
                                            </TableRow>
                                        )}
                                        {offerings.map((o) => (
                                            <TableRow key={o.id}>
                                                <TableCell>
                                                    <div className="font-medium">
                                                        {o.subject_name} (
                                                        {o.subject_code})
                                                    </div>
                                                    <div className="text-xs text-muted-foreground">
                                                        {o.batch_label} •{' '}
                                                        {o.semester_name} •{' '}
                                                        {o.shift_label}
                                                    </div>
                                                </TableCell>
                                                <TableCell>
                                                    {o.teacher_name}
                                                </TableCell>
                                                <TableCell>
                                                    <div className="text-sm font-medium">
                                                        {o.held_sessions_count}{' '}
                                                        / {o.sessions_count}{' '}
                                                        sessions
                                                    </div>
                                                    <div className="text-xs text-muted-foreground">
                                                        {o.held_credit_total}{' '}
                                                        held credits
                                                    </div>
                                                </TableCell>
                                                <TableCell>
                                                    <div className="flex flex-wrap gap-1.5 text-xs">
                                                        <Badge variant="outline">
                                                            Total:{' '}
                                                            {o.counters.total}
                                                        </Badge>
                                                        <Badge variant="secondary">
                                                            BT: {o.counters.bt}
                                                        </Badge>
                                                        <Badge variant="destructive">
                                                            Dout:{' '}
                                                            {o.counters.dout}
                                                        </Badge>
                                                    </div>
                                                </TableCell>
                                                <TableCell>
                                                    <div className="flex flex-col gap-1">
                                                        {o.overdue_months_count >
                                                            0 && (
                                                            <Badge
                                                                variant="destructive"
                                                                className="w-fit gap-1"
                                                            >
                                                                <AlertTriangle className="h-3 w-3" />
                                                                {
                                                                    o.overdue_months_count
                                                                }{' '}
                                                                overdue
                                                            </Badge>
                                                        )}
                                                        {o.latest_submission ? (
                                                            <Badge
                                                                variant={
                                                                    o
                                                                        .latest_submission
                                                                        .is_late
                                                                        ? 'destructive'
                                                                        : o
                                                                                .latest_submission
                                                                                .is_locked
                                                                          ? 'default'
                                                                          : 'outline'
                                                                }
                                                                className="w-fit gap-1"
                                                            >
                                                                {o
                                                                    .latest_submission
                                                                    .is_locked ? (
                                                                    <Lock className="h-3 w-3" />
                                                                ) : (
                                                                    <Clock className="h-3 w-3" />
                                                                )}
                                                                {
                                                                    o
                                                                        .latest_submission
                                                                        .year_month
                                                                }
                                                                :{' '}
                                                                {o
                                                                    .latest_submission
                                                                    .is_late
                                                                    ? `LATE (${o.latest_submission.days_late}d)`
                                                                    : o
                                                                            .latest_submission
                                                                            .is_locked
                                                                      ? 'Submitted'
                                                                      : 'Unlocked'}
                                                            </Badge>
                                                        ) : (
                                                            <span className="text-xs text-muted-foreground">
                                                                No monthly
                                                                submissions yet
                                                            </span>
                                                        )}
                                                    </div>
                                                </TableCell>
                                                <TableCell className="text-right">
                                                    <Button
                                                        asChild
                                                        size="sm"
                                                        variant={
                                                            o.today_session_id
                                                                ? 'default'
                                                                : 'outline'
                                                        }
                                                    >
                                                        <Link
                                                            href={
                                                                o.today_session_id
                                                                    ? attendanceShow.url(
                                                                          o.id,
                                                                          {
                                                                              query: {
                                                                                  session:
                                                                                      o.today_session_id,
                                                                              },
                                                                          },
                                                                      )
                                                                    : attendanceShow.url(
                                                                          o.id,
                                                                      )
                                                            }
                                                        >
                                                            <CalendarCheck2 className="mr-1.5 h-4 w-4" />
                                                            {o.today_session_id
                                                                ? "Today's Session"
                                                                : 'Open Attendance'}
                                                        </Link>
                                                    </Button>
                                                </TableCell>
                                            </TableRow>
                                        ))}
                                    </TableBody>
                                </Table>
                            </CardContent>
                        </Card>
                    </TabsContent>

                    <TabsContent value="submissions">
                        <Card>
                            <CardHeader>
                                <CardTitle>
                                    Monthly Accounts Submissions
                                </CardTitle>
                                <CardDescription>
                                    Tracking submissions locked for Accounts
                                    payroll &amp; fee reconciliation (due on day{' '}
                                    {
                                        attendanceSettings.accounts_submission_due_day
                                    }
                                    ).
                                </CardDescription>
                            </CardHeader>
                            <CardContent>
                                <Table>
                                    <TableHeader>
                                        <TableRow>
                                            <TableHead>Offering</TableHead>
                                            <TableHead>Month</TableHead>
                                            <TableHead>Due Date</TableHead>
                                            <TableHead>Status</TableHead>
                                            <TableHead>Timeliness</TableHead>
                                            <TableHead>Submitted By</TableHead>
                                        </TableRow>
                                    </TableHeader>
                                    <TableBody>
                                        {recentSubmissions.length === 0 && (
                                            <TableRow>
                                                <TableCell
                                                    colSpan={6}
                                                    className="text-center text-muted-foreground"
                                                >
                                                    No monthly submissions
                                                    recorded yet.
                                                </TableCell>
                                            </TableRow>
                                        )}
                                        {recentSubmissions.map((sub) => (
                                            <TableRow key={sub.id}>
                                                <TableCell className="font-medium">
                                                    <Link
                                                        href={attendanceShow.url(
                                                            sub.offering_id,
                                                        )}
                                                        className="hover:underline"
                                                    >
                                                        {sub.offering_label}
                                                    </Link>
                                                </TableCell>
                                                <TableCell>
                                                    {sub.year_month}
                                                </TableCell>
                                                <TableCell>
                                                    {sub.due_date}
                                                </TableCell>
                                                <TableCell>
                                                    <Badge
                                                        variant={
                                                            sub.is_locked
                                                                ? 'default'
                                                                : 'outline'
                                                        }
                                                    >
                                                        {sub.is_locked
                                                            ? 'Locked & Submitted'
                                                            : 'Unlocked / Open'}
                                                    </Badge>
                                                </TableCell>
                                                <TableCell>
                                                    {sub.is_late ? (
                                                        <Badge variant="destructive">
                                                            Late (+
                                                            {sub.days_late}d)
                                                        </Badge>
                                                    ) : (
                                                        <Badge
                                                            variant="secondary"
                                                            className="gap-1"
                                                        >
                                                            <CheckCircle2 className="h-3 w-3" />
                                                            On Time
                                                        </Badge>
                                                    )}
                                                </TableCell>
                                                <TableCell className="text-xs text-muted-foreground">
                                                    {sub.submitted_by ?? '—'}{' '}
                                                    {sub.submitted_at
                                                        ? `(${sub.submitted_at})`
                                                        : ''}
                                                </TableCell>
                                            </TableRow>
                                        ))}
                                    </TableBody>
                                </Table>
                            </CardContent>
                        </Card>
                    </TabsContent>
                </Tabs>
            </div>
        </>
    );
}
