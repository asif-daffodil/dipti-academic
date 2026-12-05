import { Head, Link, router } from '@inertiajs/react';
import {
    AlertTriangle,
    Download,
    FileSpreadsheet,
    FileText,
    RefreshCw,
} from 'lucide-react';
import { useState } from 'react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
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
import { show as followUpShow } from '@/routes/follow-ups';
import {
    index as reportsIndex,
    pdf as exportPdfRoute,
    syncFollowUps as syncFollowUpsRoute,
    xlsx as exportXlsxRoute,
} from '@/routes/reports/attendance';

type ReportPayload = {
    filters: {
        program_id: number | null;
        batch_id: number | null;
        offering_id: number | null;
        teacher_id: number | null;
        date_from: string | null;
        date_to: string | null;
        shift: string | null;
        low_attendance_percent: number;
        consecutive_absences: number;
        absent_min_classes: number;
        absent_grouping: 'day' | 'week';
    };
    class_sheet: {
        header: {
            institute_name: string;
            offering_id: number;
            teacher_name: string;
            courses: string;
            subject_name: string;
            subject_code: string;
            batch_label: string;
            semester_name: string;
            shift: string;
            schedule: string;
            component_max: number;
            held_credit_total: number;
            counters: {
                total: number;
                active: number;
                completed: number;
                bt: number;
                bt_to: number;
                bt_from: number;
                dout: number;
            };
        };
        sessions: Array<{
            id: number;
            session_number: number;
            session_date: string;
            session_credit: number;
            status: string;
        }>;
        rows: Array<{
            sl: number;
            enrollment_id: number;
            student_code: string;
            student_name: string;
            class_status: string;
            accounts_status: string;
            cells: Record<
                number,
                { status: string; short: string; credit: number | null }
            >;
            attended_credit: number;
            held_credit: number;
            attendance_percent: number;
            calculated_mark: number;
        }>;
    } | null;
    student_summary: Array<{
        enrollment_id: number;
        student_code: string;
        student_name: string;
        program_code: string;
        batch_label: string;
        offering_id: number;
        subject_name: string;
        enrollment_status_label: string;
        held_sessions: number;
        present_sessions: number;
        absent_sessions: number;
        late_sessions: number;
        excused_sessions: number;
        attended_credit: number;
        held_credit: number;
        attendance_percent: number;
        calculated_mark: number;
        component_max: number;
    }>;
    low_attendance: Array<{
        enrollment_id: number;
        student_code: string;
        student_name: string;
        batch_label: string;
        subject_name: string;
        attended_credit: number;
        held_credit: number;
        attendance_percent: number;
    }>;
    consecutive_absences: Array<{
        enrollment_id: number;
        student_code: string;
        student_name: string;
        offering_label: string;
        max_consecutive_absences: number;
        current_trailing_absences: number;
        last_absent_date: string | null;
        absent_dates: string[];
        open_case_id: number | null;
        open_case_status: string | null;
    }>;
    submission_compliance: Array<{
        offering_id: number;
        offering_label: string;
        teacher_name: string;
        shift_label: string;
        year_month: string;
        due_date: string;
        status: string;
        is_locked: boolean;
        is_late: boolean;
        days_late: number;
        is_overdue: boolean;
        compliance_state: string;
    }>;
    absent_report: Array<{
        period_key: string;
        period_label: string;
        offering_id: number;
        offering_label: string;
        enrollment_id: number;
        student_code: string;
        student_name: string;
        absent_count: number;
        absent_dates: string[];
        open_case_id: number | null;
        open_case_status: string | null;
        open_case_assignee: string | null;
    }>;
};

type FilterOptions = {
    programs: Array<{ id: number; code: string; name: string }>;
    batches: Array<{ id: number; batch_number: number; label: string }>;
    offerings: Array<{ id: number; label: string }>;
    teachers: Array<{ id: number; name: string }>;
    shifts: Array<{ value: string; label: string }>;
};

export default function ReportsIndex({
    report,
    filterOptions,
    canManageFollowUps,
}: {
    report: ReportPayload;
    filterOptions: FilterOptions;
    canManageFollowUps: boolean;
}) {
    const [programId, setProgramId] = useState(
        report.filters.program_id ? String(report.filters.program_id) : 'all',
    );
    const [batchId, setBatchId] = useState(
        report.filters.batch_id ? String(report.filters.batch_id) : 'all',
    );
    const [offeringId, setOfferingId] = useState(
        report.filters.offering_id ? String(report.filters.offering_id) : 'all',
    );
    const [teacherId, setTeacherId] = useState(
        report.filters.teacher_id ? String(report.filters.teacher_id) : 'all',
    );
    const [shift, setShift] = useState(report.filters.shift ?? 'all');
    const [dateFrom, setDateFrom] = useState(report.filters.date_from ?? '');
    const [dateTo, setDateTo] = useState(report.filters.date_to ?? '');
    const [lowPercent, setLowPercent] = useState(
        String(report.filters.low_attendance_percent),
    );
    const [consecN, setConsecN] = useState(
        String(report.filters.consecutive_absences),
    );
    const [absentMin, setAbsentMin] = useState(
        String(report.filters.absent_min_classes),
    );
    const [grouping, setGrouping] = useState<'day' | 'week'>(
        report.filters.absent_grouping,
    );

    const buildQuery = (): Record<string, string> => {
        const q: Record<string, string> = {};
        if (programId !== 'all') q.program_id = programId;
        if (batchId !== 'all') q.batch_id = batchId;
        if (offeringId !== 'all') q.offering_id = offeringId;
        if (teacherId !== 'all') q.teacher_id = teacherId;
        if (shift !== 'all') q.shift = shift;
        if (dateFrom !== '') q.date_from = dateFrom;
        if (dateTo !== '') q.date_to = dateTo;
        if (lowPercent !== '') q.low_attendance_percent = lowPercent;
        if (consecN !== '') q.consecutive_absences = consecN;
        if (absentMin !== '') q.absent_min_classes = absentMin;
        q.absent_grouping = grouping;

        return q;
    };

    const applyFilters = (e: React.FormEvent) => {
        e.preventDefault();
        router.get(
            reportsIndex.url({ query: buildQuery() }),
            {},
            {
                preserveState: true,
            },
        );
    };

    const queryParams = buildQuery();

    return (
        <>
            <Head title="Attendance Reports & Analytics" />
            <div className="flex flex-1 flex-col gap-6 p-4 md:p-6">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <div>
                        <h1 className="text-2xl font-semibold">
                            Attendance Reports &amp; Threshold Detection
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            Filter by program, batch, offering, teacher, shift,
                            or date range. Export class-wise grids and analytics
                            to XLSX or PDF.
                        </p>
                    </div>
                    <div className="flex flex-wrap gap-2">
                        <Button asChild variant="outline" size="sm">
                            <a
                                href={exportXlsxRoute.url({
                                    query: queryParams,
                                })}
                            >
                                <FileSpreadsheet className="mr-1.5 h-4 w-4" />
                                Export XLSX
                            </a>
                        </Button>
                        <Button asChild size="sm">
                            <a
                                href={exportPdfRoute.url({
                                    query: queryParams,
                                })}
                            >
                                <Download className="mr-1.5 h-4 w-4" />
                                Export PDF
                            </a>
                        </Button>
                    </div>
                </div>

                <Card>
                    <CardHeader>
                        <CardTitle className="text-base">
                            Report Filters &amp; Thresholds
                        </CardTitle>
                    </CardHeader>
                    <CardContent>
                        <form
                            onSubmit={applyFilters}
                            className="grid gap-3 sm:grid-cols-2 md:grid-cols-4 lg:grid-cols-6"
                        >
                            <div className="space-y-1">
                                <Label className="text-xs">Program</Label>
                                <Select
                                    value={programId}
                                    onValueChange={setProgramId}
                                >
                                    <SelectTrigger>
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="all">
                                            All Programs
                                        </SelectItem>
                                        {filterOptions.programs.map((p) => (
                                            <SelectItem
                                                key={p.id}
                                                value={String(p.id)}
                                            >
                                                {p.code}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            </div>

                            <div className="space-y-1">
                                <Label className="text-xs">Batch</Label>
                                <Select
                                    value={batchId}
                                    onValueChange={setBatchId}
                                >
                                    <SelectTrigger>
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="all">
                                            All Batches
                                        </SelectItem>
                                        {filterOptions.batches.map((b) => (
                                            <SelectItem
                                                key={b.id}
                                                value={String(b.id)}
                                            >
                                                {b.label}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            </div>

                            <div className="space-y-1">
                                <Label className="text-xs">Offering</Label>
                                <Select
                                    value={offeringId}
                                    onValueChange={setOfferingId}
                                >
                                    <SelectTrigger>
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="all">
                                            All Offerings
                                        </SelectItem>
                                        {filterOptions.offerings.map((o) => (
                                            <SelectItem
                                                key={o.id}
                                                value={String(o.id)}
                                            >
                                                {o.label}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            </div>

                            <div className="space-y-1">
                                <Label className="text-xs">Teacher</Label>
                                <Select
                                    value={teacherId}
                                    onValueChange={setTeacherId}
                                >
                                    <SelectTrigger>
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="all">
                                            All Teachers
                                        </SelectItem>
                                        {filterOptions.teachers.map((t) => (
                                            <SelectItem
                                                key={t.id}
                                                value={String(t.id)}
                                            >
                                                {t.name}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            </div>

                            <div className="space-y-1">
                                <Label className="text-xs">Shift</Label>
                                <Select value={shift} onValueChange={setShift}>
                                    <SelectTrigger>
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="all">
                                            All Shifts
                                        </SelectItem>
                                        {filterOptions.shifts.map((s) => (
                                            <SelectItem
                                                key={s.value}
                                                value={s.value}
                                            >
                                                {s.label}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            </div>

                            <div className="space-y-1">
                                <Label className="text-xs">
                                    Absent Grouping
                                </Label>
                                <Select
                                    value={grouping}
                                    onValueChange={(v) =>
                                        setGrouping(
                                            v === 'day' ? 'day' : 'week',
                                        )
                                    }
                                >
                                    <SelectTrigger>
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="week">
                                            By Week
                                        </SelectItem>
                                        <SelectItem value="day">
                                            By Day
                                        </SelectItem>
                                    </SelectContent>
                                </Select>
                            </div>

                            <div className="space-y-1">
                                <Label className="text-xs">Date From</Label>
                                <Input
                                    type="date"
                                    value={dateFrom}
                                    onChange={(e) =>
                                        setDateFrom(e.target.value)
                                    }
                                />
                            </div>

                            <div className="space-y-1">
                                <Label className="text-xs">Date To</Label>
                                <Input
                                    type="date"
                                    value={dateTo}
                                    onChange={(e) => setDateTo(e.target.value)}
                                />
                            </div>

                            <div className="space-y-1">
                                <Label className="text-xs">Low % &lt;</Label>
                                <Input
                                    type="number"
                                    min="0"
                                    max="100"
                                    value={lowPercent}
                                    onChange={(e) =>
                                        setLowPercent(e.target.value)
                                    }
                                />
                            </div>

                            <div className="space-y-1">
                                <Label className="text-xs">
                                    Consecutive &gt;= N
                                </Label>
                                <Input
                                    type="number"
                                    min="1"
                                    value={consecN}
                                    onChange={(e) => setConsecN(e.target.value)}
                                />
                            </div>

                            <div className="space-y-1">
                                <Label className="text-xs">
                                    Absent Classes &gt;= N
                                </Label>
                                <Input
                                    type="number"
                                    min="1"
                                    value={absentMin}
                                    onChange={(e) =>
                                        setAbsentMin(e.target.value)
                                    }
                                />
                            </div>

                            <div className="flex items-end">
                                <Button type="submit" className="w-full">
                                    Apply Filters
                                </Button>
                            </div>
                        </form>
                    </CardContent>
                </Card>

                <Tabs defaultValue="class_sheet" className="space-y-4">
                    <TabsList className="flex flex-wrap">
                        <TabsTrigger value="class_sheet">
                            Class-Wise Sheet
                        </TabsTrigger>
                        <TabsTrigger value="student_summary">
                            Student Summary ({report.student_summary.length})
                        </TabsTrigger>
                        <TabsTrigger value="low_attendance">
                            Low Attendance ({report.low_attendance.length})
                        </TabsTrigger>
                        <TabsTrigger value="consecutive">
                            Consecutive Absences (
                            {report.consecutive_absences.length})
                        </TabsTrigger>
                        <TabsTrigger value="absent_report">
                            Absent Report ({report.absent_report.length})
                        </TabsTrigger>
                        <TabsTrigger value="compliance">
                            Teacher Compliance (
                            {report.submission_compliance.length})
                        </TabsTrigger>
                    </TabsList>

                    <TabsContent value="class_sheet">
                        <Card>
                            {report.class_sheet === null ? (
                                <CardContent className="py-10 text-center text-muted-foreground">
                                    No class offerings matched your filters.
                                </CardContent>
                            ) : (
                                <>
                                    <CardHeader>
                                        <div className="flex flex-wrap items-start justify-between gap-4">
                                            <div>
                                                <CardTitle>
                                                    {
                                                        report.class_sheet
                                                            .header.subject_name
                                                    }{' '}
                                                    (
                                                    {
                                                        report.class_sheet
                                                            .header.subject_code
                                                    }
                                                    )
                                                </CardTitle>
                                                <CardDescription>
                                                    {
                                                        report.class_sheet
                                                            .header.batch_label
                                                    }{' '}
                                                    •{' '}
                                                    {
                                                        report.class_sheet
                                                            .header
                                                            .semester_name
                                                    }{' '}
                                                    • Teacher:{' '}
                                                    {
                                                        report.class_sheet
                                                            .header.teacher_name
                                                    }{' '}
                                                    • Shift:{' '}
                                                    {
                                                        report.class_sheet
                                                            .header.shift
                                                    }{' '}
                                                    • Courses:{' '}
                                                    {
                                                        report.class_sheet
                                                            .header.courses
                                                    }
                                                </CardDescription>
                                            </div>
                                            <div className="flex flex-wrap items-center gap-2">
                                                <Badge variant="outline">
                                                    Total:{' '}
                                                    {
                                                        report.class_sheet
                                                            .header.counters
                                                            .total
                                                    }
                                                </Badge>
                                                <Badge variant="secondary">
                                                    BT:{' '}
                                                    {
                                                        report.class_sheet
                                                            .header.counters.bt
                                                    }{' '}
                                                    (From:{' '}
                                                    {
                                                        report.class_sheet
                                                            .header.counters
                                                            .bt_from
                                                    }
                                                    )
                                                </Badge>
                                                <Badge variant="destructive">
                                                    Dout:{' '}
                                                    {
                                                        report.class_sheet
                                                            .header.counters
                                                            .dout
                                                    }
                                                </Badge>
                                                {canManageFollowUps && (
                                                    <Button
                                                        size="sm"
                                                        variant="outline"
                                                        onClick={() =>
                                                            router.post(
                                                                syncFollowUpsRoute.url(
                                                                    report
                                                                        .class_sheet!
                                                                        .header
                                                                        .offering_id,
                                                                ),
                                                            )
                                                        }
                                                    >
                                                        <RefreshCw className="mr-1.5 h-3.5 w-3.5" />
                                                        Evaluate Follow-Ups
                                                    </Button>
                                                )}
                                            </div>
                                        </div>
                                    </CardHeader>
                                    <CardContent className="overflow-x-auto">
                                        <Table>
                                            <TableHeader>
                                                <TableRow>
                                                    <TableHead>SL</TableHead>
                                                    <TableHead>ID</TableHead>
                                                    <TableHead>
                                                        Student Name
                                                    </TableHead>
                                                    <TableHead>
                                                        Status
                                                    </TableHead>
                                                    {report.class_sheet.sessions.map(
                                                        (s) => (
                                                            <TableHead
                                                                key={s.id}
                                                                className="text-center text-xs"
                                                            >
                                                                <div>
                                                                    #
                                                                    {
                                                                        s.session_number
                                                                    }
                                                                </div>
                                                                <div className="text-[10px] text-muted-foreground">
                                                                    {s.session_date.slice(
                                                                        5,
                                                                    )}
                                                                </div>
                                                            </TableHead>
                                                        ),
                                                    )}
                                                    <TableHead className="text-right">
                                                        Att
                                                    </TableHead>
                                                    <TableHead className="text-right">
                                                        Held
                                                    </TableHead>
                                                    <TableHead className="text-right">
                                                        %
                                                    </TableHead>
                                                    <TableHead className="text-right">
                                                        Mark
                                                    </TableHead>
                                                </TableRow>
                                            </TableHeader>
                                            <TableBody>
                                                {report.class_sheet.rows.map(
                                                    (r) => (
                                                        <TableRow
                                                            key={
                                                                r.enrollment_id
                                                            }
                                                        >
                                                            <TableCell>
                                                                {r.sl}
                                                            </TableCell>
                                                            <TableCell className="font-mono text-xs">
                                                                {r.student_code}
                                                            </TableCell>
                                                            <TableCell>
                                                                {r.student_name}
                                                            </TableCell>
                                                            <TableCell>
                                                                {r.class_status}
                                                            </TableCell>
                                                            {report.class_sheet!.sessions.map(
                                                                (s) => {
                                                                    const c =
                                                                        r.cells[
                                                                            s.id
                                                                        ];
                                                                    return (
                                                                        <TableCell
                                                                            key={
                                                                                s.id
                                                                            }
                                                                            className={`text-center text-xs ${
                                                                                c?.status ===
                                                                                'absent'
                                                                                    ? 'font-semibold text-destructive'
                                                                                    : ''
                                                                            }`}
                                                                        >
                                                                            {c?.credit ??
                                                                                '—'}
                                                                        </TableCell>
                                                                    );
                                                                },
                                                            )}
                                                            <TableCell className="text-right font-medium">
                                                                {
                                                                    r.attended_credit
                                                                }
                                                            </TableCell>
                                                            <TableCell className="text-right">
                                                                {r.held_credit}
                                                            </TableCell>
                                                            <TableCell className="text-right">
                                                                {
                                                                    r.attendance_percent
                                                                }
                                                                %
                                                            </TableCell>
                                                            <TableCell className="text-right font-semibold">
                                                                {
                                                                    r.calculated_mark
                                                                }
                                                            </TableCell>
                                                        </TableRow>
                                                    ),
                                                )}
                                            </TableBody>
                                        </Table>
                                    </CardContent>
                                </>
                            )}
                        </Card>
                    </TabsContent>

                    <TabsContent value="student_summary">
                        <Card>
                            <CardContent className="pt-4">
                                <Table>
                                    <TableHeader>
                                        <TableRow>
                                            <TableHead>ID</TableHead>
                                            <TableHead>Name</TableHead>
                                            <TableHead>
                                                Batch / Subject
                                            </TableHead>
                                            <TableHead>Held</TableHead>
                                            <TableHead>P / A / L / E</TableHead>
                                            <TableHead>Credits</TableHead>
                                            <TableHead>%</TableHead>
                                            <TableHead>Mark</TableHead>
                                        </TableRow>
                                    </TableHeader>
                                    <TableBody>
                                        {report.student_summary.map(
                                            (s, idx) => (
                                                <TableRow
                                                    key={`${s.offering_id}-${s.enrollment_id}-${idx}`}
                                                >
                                                    <TableCell className="font-mono text-xs">
                                                        {s.student_code}
                                                    </TableCell>
                                                    <TableCell>
                                                        {s.student_name}
                                                    </TableCell>
                                                    <TableCell>
                                                        {s.batch_label} —{' '}
                                                        {s.subject_name}
                                                    </TableCell>
                                                    <TableCell>
                                                        {s.held_sessions}
                                                    </TableCell>
                                                    <TableCell className="text-xs">
                                                        {s.present_sessions} /{' '}
                                                        {s.absent_sessions} /{' '}
                                                        {s.late_sessions} /{' '}
                                                        {s.excused_sessions}
                                                    </TableCell>
                                                    <TableCell>
                                                        {s.attended_credit} /{' '}
                                                        {s.held_credit}
                                                    </TableCell>
                                                    <TableCell>
                                                        {s.attendance_percent}%
                                                    </TableCell>
                                                    <TableCell className="font-semibold">
                                                        {s.calculated_mark}
                                                    </TableCell>
                                                </TableRow>
                                            ),
                                        )}
                                    </TableBody>
                                </Table>
                            </CardContent>
                        </Card>
                    </TabsContent>

                    <TabsContent value="low_attendance">
                        <Card>
                            <CardHeader>
                                <CardTitle>
                                    Students Below{' '}
                                    {report.filters.low_attendance_percent}%
                                    Attendance
                                </CardTitle>
                            </CardHeader>
                            <CardContent>
                                <Table>
                                    <TableHeader>
                                        <TableRow>
                                            <TableHead>Student ID</TableHead>
                                            <TableHead>Name</TableHead>
                                            <TableHead>Batch</TableHead>
                                            <TableHead>Subject</TableHead>
                                            <TableHead>
                                                Attended / Held
                                            </TableHead>
                                            <TableHead>Attendance %</TableHead>
                                        </TableRow>
                                    </TableHeader>
                                    <TableBody>
                                        {report.low_attendance.length === 0 && (
                                            <TableRow>
                                                <TableCell
                                                    colSpan={6}
                                                    className="text-center text-muted-foreground"
                                                >
                                                    No students below{' '}
                                                    {
                                                        report.filters
                                                            .low_attendance_percent
                                                    }
                                                    %.
                                                </TableCell>
                                            </TableRow>
                                        )}
                                        {report.low_attendance.map((r, idx) => (
                                            <TableRow key={idx}>
                                                <TableCell className="font-mono text-xs">
                                                    {r.student_code}
                                                </TableCell>
                                                <TableCell>
                                                    {r.student_name}
                                                </TableCell>
                                                <TableCell>
                                                    {r.batch_label}
                                                </TableCell>
                                                <TableCell>
                                                    {r.subject_name}
                                                </TableCell>
                                                <TableCell>
                                                    {r.attended_credit} /{' '}
                                                    {r.held_credit}
                                                </TableCell>
                                                <TableCell>
                                                    <Badge variant="destructive">
                                                        {r.attendance_percent}%
                                                    </Badge>
                                                </TableCell>
                                            </TableRow>
                                        ))}
                                    </TableBody>
                                </Table>
                            </CardContent>
                        </Card>
                    </TabsContent>

                    <TabsContent value="consecutive">
                        <Card>
                            <CardHeader>
                                <CardTitle>
                                    &gt;= {report.filters.consecutive_absences}{' '}
                                    Consecutive Absences
                                </CardTitle>
                            </CardHeader>
                            <CardContent>
                                <Table>
                                    <TableHeader>
                                        <TableRow>
                                            <TableHead>Student</TableHead>
                                            <TableHead>Offering</TableHead>
                                            <TableHead>Max Streak</TableHead>
                                            <TableHead>Trailing</TableHead>
                                            <TableHead>Dates</TableHead>
                                            <TableHead>
                                                Follow-Up Case
                                            </TableHead>
                                        </TableRow>
                                    </TableHeader>
                                    <TableBody>
                                        {report.consecutive_absences.length ===
                                            0 && (
                                            <TableRow>
                                                <TableCell
                                                    colSpan={6}
                                                    className="text-center text-muted-foreground"
                                                >
                                                    No students reached{' '}
                                                    {
                                                        report.filters
                                                            .consecutive_absences
                                                    }{' '}
                                                    consecutive absences.
                                                </TableCell>
                                            </TableRow>
                                        )}
                                        {report.consecutive_absences.map(
                                            (c, idx) => (
                                                <TableRow key={idx}>
                                                    <TableCell>
                                                        <div className="font-medium">
                                                            {c.student_name}
                                                        </div>
                                                        <div className="font-mono text-xs text-muted-foreground">
                                                            {c.student_code}
                                                        </div>
                                                    </TableCell>
                                                    <TableCell>
                                                        {c.offering_label}
                                                    </TableCell>
                                                    <TableCell className="font-semibold text-destructive">
                                                        {
                                                            c.max_consecutive_absences
                                                        }
                                                    </TableCell>
                                                    <TableCell>
                                                        {
                                                            c.current_trailing_absences
                                                        }
                                                    </TableCell>
                                                    <TableCell className="text-xs">
                                                        {c.absent_dates.join(
                                                            ', ',
                                                        )}
                                                    </TableCell>
                                                    <TableCell>
                                                        {c.open_case_id ? (
                                                            <Button
                                                                asChild
                                                                size="sm"
                                                                variant="outline"
                                                            >
                                                                <Link
                                                                    href={followUpShow(
                                                                        c.open_case_id,
                                                                    )}
                                                                >
                                                                    Case #
                                                                    {
                                                                        c.open_case_id
                                                                    }{' '}
                                                                    (
                                                                    {
                                                                        c.open_case_status
                                                                    }
                                                                    )
                                                                </Link>
                                                            </Button>
                                                        ) : (
                                                            <span className="text-xs text-muted-foreground">
                                                                None open
                                                            </span>
                                                        )}
                                                    </TableCell>
                                                </TableRow>
                                            ),
                                        )}
                                    </TableBody>
                                </Table>
                            </CardContent>
                        </Card>
                    </TabsContent>

                    <TabsContent value="absent_report">
                        <Card>
                            <CardHeader>
                                <CardTitle>
                                    Absent Report (Absent &gt;={' '}
                                    {report.filters.absent_min_classes} classes
                                    per {report.filters.absent_grouping})
                                </CardTitle>
                            </CardHeader>
                            <CardContent>
                                <Table>
                                    <TableHeader>
                                        <TableRow>
                                            <TableHead>Period</TableHead>
                                            <TableHead>Student</TableHead>
                                            <TableHead>Offering</TableHead>
                                            <TableHead>Absent Count</TableHead>
                                            <TableHead>Absent Dates</TableHead>
                                            <TableHead>
                                                Follow-Up Case
                                            </TableHead>
                                        </TableRow>
                                    </TableHeader>
                                    <TableBody>
                                        {report.absent_report.length === 0 && (
                                            <TableRow>
                                                <TableCell
                                                    colSpan={6}
                                                    className="text-center text-muted-foreground"
                                                >
                                                    No students matched absent
                                                    threshold criteria.
                                                </TableCell>
                                            </TableRow>
                                        )}
                                        {report.absent_report.map((a, idx) => (
                                            <TableRow key={idx}>
                                                <TableCell className="text-xs font-medium">
                                                    {a.period_label}
                                                </TableCell>
                                                <TableCell>
                                                    <div className="font-medium">
                                                        {a.student_name}
                                                    </div>
                                                    <div className="font-mono text-xs text-muted-foreground">
                                                        {a.student_code}
                                                    </div>
                                                </TableCell>
                                                <TableCell>
                                                    {a.offering_label}
                                                </TableCell>
                                                <TableCell>
                                                    <Badge variant="destructive">
                                                        {a.absent_count}
                                                    </Badge>
                                                </TableCell>
                                                <TableCell className="text-xs">
                                                    {a.absent_dates.join(', ')}
                                                </TableCell>
                                                <TableCell>
                                                    {a.open_case_id ? (
                                                        <Button
                                                            asChild
                                                            size="sm"
                                                            variant="outline"
                                                        >
                                                            <Link
                                                                href={followUpShow(
                                                                    a.open_case_id,
                                                                )}
                                                            >
                                                                <FileText className="mr-1 h-3.5 w-3.5" />
                                                                #
                                                                {a.open_case_id}{' '}
                                                                (
                                                                {
                                                                    a.open_case_status
                                                                }
                                                                )
                                                            </Link>
                                                        </Button>
                                                    ) : (
                                                        <Badge variant="outline">
                                                            Not opened
                                                        </Badge>
                                                    )}
                                                </TableCell>
                                            </TableRow>
                                        ))}
                                    </TableBody>
                                </Table>
                            </CardContent>
                        </Card>
                    </TabsContent>

                    <TabsContent value="compliance">
                        <Card>
                            <CardHeader>
                                <CardTitle>
                                    Teacher Monthly Submission Compliance (Due
                                    Day 10)
                                </CardTitle>
                            </CardHeader>
                            <CardContent>
                                <Table>
                                    <TableHeader>
                                        <TableRow>
                                            <TableHead>Offering</TableHead>
                                            <TableHead>Teacher</TableHead>
                                            <TableHead>Month</TableHead>
                                            <TableHead>Due Date</TableHead>
                                            <TableHead>Status</TableHead>
                                            <TableHead>Compliance</TableHead>
                                        </TableRow>
                                    </TableHeader>
                                    <TableBody>
                                        {report.submission_compliance.map(
                                            (c, idx) => (
                                                <TableRow key={idx}>
                                                    <TableCell className="font-medium">
                                                        {c.offering_label}
                                                    </TableCell>
                                                    <TableCell>
                                                        {c.teacher_name}
                                                    </TableCell>
                                                    <TableCell>
                                                        {c.year_month}
                                                    </TableCell>
                                                    <TableCell>
                                                        {c.due_date}
                                                    </TableCell>
                                                    <TableCell>
                                                        <Badge
                                                            variant={
                                                                c.is_locked
                                                                    ? 'default'
                                                                    : 'outline'
                                                            }
                                                        >
                                                            {c.is_locked
                                                                ? 'Locked'
                                                                : 'Open'}
                                                        </Badge>
                                                    </TableCell>
                                                    <TableCell>
                                                        <Badge
                                                            variant={
                                                                c.is_late ||
                                                                c.is_overdue
                                                                    ? 'destructive'
                                                                    : c.is_locked
                                                                      ? 'secondary'
                                                                      : 'outline'
                                                            }
                                                        >
                                                            {c.is_late ||
                                                            c.is_overdue ? (
                                                                <AlertTriangle className="mr-1 h-3 w-3" />
                                                            ) : null}
                                                            {c.compliance_state}
                                                            {c.is_late
                                                                ? ` (+${c.days_late}d)`
                                                                : ''}
                                                        </Badge>
                                                    </TableCell>
                                                </TableRow>
                                            ),
                                        )}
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
