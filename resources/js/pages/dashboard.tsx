import { Head, Link, router, usePage } from '@inertiajs/react';
import {
    Activity,
    AlertTriangle,
    Award,
    CheckCircle2,
    ClipboardCheck,
    FileSpreadsheet,
    FolderKanban,
    Layers,
    School,
    TrendingDown,
    TrendingUp,
    Users,
} from 'lucide-react';
import { useState } from 'react';
import {
    Area,
    AreaChart,
    Bar,
    BarChart,
    CartesianGrid,
    XAxis,
    YAxis,
} from 'recharts';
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
    ChartContainer,
    ChartLegend,
    ChartLegendContent,
    ChartTooltip,
    ChartTooltipContent,
    type ChartConfig,
} from '@/components/ui/chart';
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
import { dashboard } from '@/routes';
import { index as activitiesIndex } from '@/routes/activities';
import { index as followUpsIndex } from '@/routes/follow-ups';
import { edit as marksEdit, index as marksIndex } from '@/routes/marks';
import { index as offeringsIndex } from '@/routes/offerings';
import { index as activityReportsIndex } from '@/routes/reports/activities';
import { index as resultsIndex } from '@/routes/results';
import { index as studentsIndex } from '@/routes/students';
import { index as transcriptsIndex } from '@/routes/transcripts';

type DashboardStats = {
    programs_count: number;
    batches_count: number;
    students_count: number | null;
    offerings_count: number;
    pending_verification_count: number;
    published_snapshots_count: number;
    transcripts_count: number;
    open_followup_cases_count?: number;
};

type RecentOffering = {
    id: number;
    batch_label: string;
    subject_name: string;
    semester_name: string;
    assessment_type: string;
    shift: string;
    marks_workflow_status: string;
    marks_workflow_label: string;
    teacher_name: string | null;
};

type AnalyticsPayload = {
    role_view: string;
    role_label: string;
    filters: {
        program_id: string;
        batch_id: string;
        offering_id: string;
    };
    kpis: {
        attendance_percent: number;
        activity_completion_percent: number;
        average_marks_percent: number;
        risk_flagged_count: number;
        open_followup_cases_count: number;
        ungraded_submissions_count: number;
    };
    thresholds: {
        low_attendance_percent: number;
        risk_min_missing_activities: number;
        risk_logic_mode: string;
        top_bottom_limit: number;
    };
    charts: {
        offering_performance: Array<{
            offering_id: number;
            label: string;
            attendance: number;
            completion: number;
            marks_avg: number;
        }>;
        marks_trend: Array<{
            offering_id: number;
            semester_seq: number;
            label: string;
            average_percent: number;
            pass_rate: number;
            graded_count: number;
        }>;
        activity_by_type: Array<{
            type: string;
            label: string;
            activities_count: number;
            completed_count: number;
            late_count: number;
            missing_count: number;
        }>;
        workflow_status: Array<{
            status: string;
            label: string;
            count: number;
        }>;
    };
    risk_flags: Array<{
        enrollment_id: number;
        student_id: number;
        student_code: string;
        student_name: string;
        batch_label: string;
        program_code: string;
        attendance_percent: number;
        has_attendance: boolean;
        missing_count: number;
        late_count: number;
        activity_score_percent: number | null;
        avg_mark_score: number | null;
        reasons: string[];
    }>;
    top_performers: Array<{
        enrollment_id: number;
        student_code: string;
        student_name: string;
        batch_label: string;
        attendance_percent: number;
        has_attendance: boolean;
        activity_score_percent: number | null;
        avg_mark_score: number | null;
        composite_score: number;
    }>;
    bottom_performers: Array<{
        enrollment_id: number;
        student_code: string;
        student_name: string;
        batch_label: string;
        attendance_percent: number;
        has_attendance: boolean;
        missing_count: number;
        activity_score_percent: number | null;
        avg_mark_score: number | null;
        composite_score: number;
    }>;
};

type FilterOptions = {
    programs: Array<{ id: number; code: string; name: string }>;
    batches: Array<{ id: number; batch_number: number; label: string }>;
    offerings: Array<{ id: number; label: string }>;
};

const attendanceActivityChartConfig = {
    attendance: {
        label: 'Attendance %',
        color: 'var(--chart-1)',
    },
    completion: {
        label: 'Activity Completion %',
        color: 'var(--chart-2)',
    },
} satisfies ChartConfig;

const marksTrendChartConfig = {
    average_percent: {
        label: 'Average Marks %',
        color: 'var(--chart-3)',
    },
    pass_rate: {
        label: 'Pass Rate %',
        color: 'var(--chart-2)',
    },
} satisfies ChartConfig;

const activityTypeChartConfig = {
    completed_count: {
        label: 'Completed',
        color: 'var(--chart-2)',
    },
    late_count: {
        label: 'Late',
        color: 'var(--chart-4)',
    },
    missing_count: {
        label: 'Missing / ANS',
        color: 'var(--chart-5)',
    },
} satisfies ChartConfig;

const workflowChartConfig = {
    count: {
        label: 'Offerings',
        color: 'var(--chart-1)',
    },
} satisfies ChartConfig;

export default function Dashboard({
    stats,
    recentOfferings = [],
    analytics,
    filterOptions,
}: {
    stats?: DashboardStats;
    recentOfferings?: RecentOffering[];
    analytics?: AnalyticsPayload;
    filterOptions?: FilterOptions;
}) {
    const { auth } = usePage().props;
    const can = auth.can;
    const roleView = analytics?.role_view ?? auth.user?.role ?? 'user';

    const [filters, setFilters] = useState({
        program_id: analytics?.filters.program_id ?? '',
        batch_id: analytics?.filters.batch_id ?? '',
        offering_id: analytics?.filters.offering_id ?? '',
    });

    const applyFilter = (key: keyof typeof filters, value: string) => {
        const next = {
            ...filters,
            [key]: value === 'all' ? '' : value,
        };
        setFilters(next);
        const query: Record<string, string> = {};
        for (const [k, v] of Object.entries(next)) {
            if (v !== '') {
                query[k] = v;
            }
        }
        router.get(dashboard.url({ query }), {}, { preserveState: true });
    };

    const kpis = analytics?.kpis;
    const thresholds = analytics?.thresholds;
    const offeringChartData = analytics?.charts.offering_performance ?? [];
    const marksTrendData = analytics?.charts.marks_trend ?? [];
    const activityTypeData = analytics?.charts.activity_by_type ?? [];
    const workflowData = analytics?.charts.workflow_status ?? [];
    const riskFlags = analytics?.risk_flags ?? [];
    const topPerformers = analytics?.top_performers ?? [];
    const bottomPerformers = analytics?.bottom_performers ?? [];

    return (
        <>
            <Head title="Dashboard" />
            <div className="flex flex-1 flex-col gap-6 p-4 md:p-6">
                <div className="flex flex-wrap items-center justify-between gap-4">
                    <div>
                        <h1 className="text-2xl font-semibold tracking-tight">
                            DIPTI Performance &amp; Operations Dashboard
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            Role: {auth.user?.role_label ?? 'User'} —
                            {roleView === 'teacher'
                                ? ' Your classes attendance, activities grading queue, marks trends, and student risk alerts.'
                                : roleView === 'course_coordinator'
                                  ? ' Cohort monitoring, marks verification status, activity completion, and at-risk learners.'
                                  : ' Institute-wide attendance, class activity participation, marks trends, and academic oversight.'}
                        </p>
                    </div>
                    <div className="flex flex-wrap gap-2">
                        <Button asChild size="sm">
                            <Link href={activitiesIndex()}>
                                <FolderKanban className="mr-1.5 h-3.5 w-3.5" />
                                Class Activities
                            </Link>
                        </Button>
                        <Button asChild size="sm" variant="outline">
                            <Link href={marksIndex()}>Open Marks Grid</Link>
                        </Button>
                        <Button asChild size="sm" variant="outline">
                            <Link href={activityReportsIndex()}>
                                Activity Report
                            </Link>
                        </Button>
                        {can?.viewResults && (
                            <Button asChild size="sm" variant="outline">
                                <Link href={resultsIndex()}>Results</Link>
                            </Button>
                        )}
                        {can?.viewTranscripts && (
                            <Button asChild size="sm" variant="outline">
                                <Link href={transcriptsIndex()}>
                                    Transcripts
                                </Link>
                            </Button>
                        )}
                    </div>
                </div>

                {filterOptions && (
                    <div className="flex flex-wrap items-center gap-3 rounded-lg border bg-card p-3">
                        <span className="text-xs font-medium text-muted-foreground">
                            Scope Filters:
                        </span>
                        <Select
                            value={filters.program_id || 'all'}
                            onValueChange={(v) => applyFilter('program_id', v)}
                        >
                            <SelectTrigger className="h-8 w-44 text-xs">
                                <SelectValue placeholder="All Programs" />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="all">
                                    All Programs
                                </SelectItem>
                                {filterOptions.programs.map((p) => (
                                    <SelectItem key={p.id} value={String(p.id)}>
                                        {p.code} — {p.name}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>

                        <Select
                            value={filters.batch_id || 'all'}
                            onValueChange={(v) => applyFilter('batch_id', v)}
                        >
                            <SelectTrigger className="h-8 w-40 text-xs">
                                <SelectValue placeholder="All Batches" />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="all">All Batches</SelectItem>
                                {filterOptions.batches.map((b) => (
                                    <SelectItem key={b.id} value={String(b.id)}>
                                        {b.label}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>

                        <Select
                            value={filters.offering_id || 'all'}
                            onValueChange={(v) => applyFilter('offering_id', v)}
                        >
                            <SelectTrigger className="h-8 w-64 text-xs">
                                <SelectValue placeholder="All Offerings" />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="all">
                                    All Offerings
                                </SelectItem>
                                {filterOptions.offerings.map((o) => (
                                    <SelectItem key={o.id} value={String(o.id)}>
                                        {o.label}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    </div>
                )}

                <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    <Card>
                        <CardHeader className="flex flex-row items-center justify-between pb-2">
                            <CardTitle className="text-sm font-medium">
                                Attendance Rate
                            </CardTitle>
                            <CheckCircle2 className="h-4 w-4 text-muted-foreground" />
                        </CardHeader>
                        <CardContent>
                            <div className="text-2xl font-bold">
                                {kpis?.attendance_percent ?? 0}%
                            </div>
                            <p className="text-xs text-muted-foreground">
                                Across {stats?.offerings_count ?? 0} scoped
                                offering(s)
                            </p>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader className="flex flex-row items-center justify-between pb-2">
                            <CardTitle className="text-sm font-medium">
                                Activity Completion
                            </CardTitle>
                            <Activity className="h-4 w-4 text-muted-foreground" />
                        </CardHeader>
                        <CardContent>
                            <div className="text-2xl font-bold">
                                {kpis?.activity_completion_percent ?? 0}%
                            </div>
                            <p className="text-xs text-muted-foreground">
                                {roleView === 'teacher'
                                    ? `${kpis?.ungraded_submissions_count ?? 0} submission(s) awaiting grading`
                                    : 'Submitted / graded vs active roster'}
                            </p>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader className="flex flex-row items-center justify-between pb-2">
                            <CardTitle className="text-sm font-medium">
                                Average Marks
                            </CardTitle>
                            <School className="h-4 w-4 text-muted-foreground" />
                        </CardHeader>
                        <CardContent>
                            <div className="text-2xl font-bold">
                                {kpis?.average_marks_percent ?? 0}%
                            </div>
                            <p className="text-xs text-muted-foreground">
                                {roleView === 'teacher'
                                    ? `${stats?.pending_verification_count ?? 0} offering(s) in Draft`
                                    : `${stats?.pending_verification_count ?? 0} awaiting verification/approval`}
                            </p>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader className="flex flex-row items-center justify-between pb-2">
                            <CardTitle className="text-sm font-medium">
                                Risk-Flagged Students
                            </CardTitle>
                            <AlertTriangle className="h-4 w-4 text-destructive" />
                        </CardHeader>
                        <CardContent>
                            <div className="text-2xl font-bold text-destructive">
                                {kpis?.risk_flagged_count ?? 0}
                            </div>
                            <p className="text-xs text-muted-foreground">
                                Att &lt;{' '}
                                {thresholds?.low_attendance_percent ?? 75}%{' '}
                                {thresholds?.risk_logic_mode === 'or'
                                    ? 'or'
                                    : '+'}{' '}
                                missing &ge;{' '}
                                {thresholds?.risk_min_missing_activities ?? 1}
                            </p>
                        </CardContent>
                    </Card>
                </div>

                {/* Secondary operational metrics row */}
                <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    {can?.viewStudents && stats?.students_count !== null && (
                        <Card>
                            <CardHeader className="flex flex-row items-center justify-between pb-2">
                                <CardTitle className="text-sm font-medium">
                                    Students Enrolled
                                </CardTitle>
                                <Users className="h-4 w-4 text-muted-foreground" />
                            </CardHeader>
                            <CardContent>
                                <div className="text-xl font-semibold">
                                    {stats?.students_count ?? 0}
                                </div>
                                <Link
                                    href={studentsIndex()}
                                    className="text-xs text-primary underline"
                                >
                                    View roster directory
                                </Link>
                            </CardContent>
                        </Card>
                    )}

                    <Card>
                        <CardHeader className="flex flex-row items-center justify-between pb-2">
                            <CardTitle className="text-sm font-medium">
                                Batches &amp; Programs
                            </CardTitle>
                            <Layers className="h-4 w-4 text-muted-foreground" />
                        </CardHeader>
                        <CardContent>
                            <div className="text-xl font-semibold">
                                {stats?.batches_count ?? 0} /{' '}
                                {stats?.programs_count ?? 0}
                            </div>
                            <p className="text-xs text-muted-foreground">
                                Configured batches / programs
                            </p>
                        </CardContent>
                    </Card>

                    {can?.viewFollowUps && (
                        <Card>
                            <CardHeader className="flex flex-row items-center justify-between pb-2">
                                <CardTitle className="text-sm font-medium">
                                    Open Follow-Up Cases
                                </CardTitle>
                                <AlertTriangle className="h-4 w-4 text-muted-foreground" />
                            </CardHeader>
                            <CardContent>
                                <div className="text-xl font-semibold">
                                    {kpis?.open_followup_cases_count ?? 0}
                                </div>
                                <Link
                                    href={followUpsIndex()}
                                    className="text-xs text-primary underline"
                                >
                                    Open Follow-Up Queue
                                </Link>
                            </CardContent>
                        </Card>
                    )}

                    {can?.viewResults && (
                        <Card>
                            <CardHeader className="flex flex-row items-center justify-between pb-2">
                                <CardTitle className="text-sm font-medium">
                                    Published &amp; Issued
                                </CardTitle>
                                <Award className="h-4 w-4 text-muted-foreground" />
                            </CardHeader>
                            <CardContent>
                                <div className="text-xl font-semibold">
                                    {stats?.published_snapshots_count ?? 0} /{' '}
                                    {stats?.transcripts_count ?? 0}
                                </div>
                                <p className="text-xs text-muted-foreground">
                                    Result snapshots / transcripts
                                </p>
                            </CardContent>
                        </Card>
                    )}
                </div>

                {/* Shadcn / Recharts Analytics Charts */}
                <div className="grid gap-4 lg:grid-cols-2">
                    <Card>
                        <CardHeader>
                            <CardTitle className="text-base">
                                Attendance % &amp; Activity Completion by
                                Offering
                            </CardTitle>
                            <CardDescription>
                                Comparing class attendance ratio against
                                submitted/graded class activities.
                            </CardDescription>
                        </CardHeader>
                        <CardContent>
                            {offeringChartData.length === 0 ? (
                                <p className="py-8 text-center text-sm text-muted-foreground">
                                    Record sessions or class activities to
                                    populate chart metrics.
                                </p>
                            ) : (
                                <ChartContainer
                                    config={attendanceActivityChartConfig}
                                    className="h-[260px] w-full"
                                >
                                    <BarChart
                                        accessibilityLayer
                                        data={offeringChartData}
                                    >
                                        <CartesianGrid vertical={false} />
                                        <XAxis
                                            dataKey="label"
                                            tickLine={false}
                                            tickMargin={8}
                                            axisLine={false}
                                        />
                                        <YAxis
                                            domain={[0, 100]}
                                            tickLine={false}
                                            axisLine={false}
                                        />
                                        <ChartTooltip
                                            content={<ChartTooltipContent />}
                                        />
                                        <ChartLegend
                                            content={<ChartLegendContent />}
                                        />
                                        <Bar
                                            dataKey="attendance"
                                            fill="var(--color-attendance)"
                                            radius={4}
                                        />
                                        <Bar
                                            dataKey="completion"
                                            fill="var(--color-completion)"
                                            radius={4}
                                        />
                                    </BarChart>
                                </ChartContainer>
                            )}
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader>
                            <CardTitle className="text-base">
                                Marks Trend &amp; Pass Rate %
                            </CardTitle>
                            <CardDescription>
                                Normalized average marks (%) and pass rate
                                across semesters and subjects.
                            </CardDescription>
                        </CardHeader>
                        <CardContent>
                            {marksTrendData.length === 0 ? (
                                <p className="py-8 text-center text-sm text-muted-foreground">
                                    No graded assessment marks recorded in this
                                    scope yet.
                                </p>
                            ) : (
                                <ChartContainer
                                    config={marksTrendChartConfig}
                                    className="h-[260px] w-full"
                                >
                                    <AreaChart
                                        accessibilityLayer
                                        data={marksTrendData}
                                    >
                                        <CartesianGrid vertical={false} />
                                        <XAxis
                                            dataKey="label"
                                            tickLine={false}
                                            tickMargin={8}
                                            axisLine={false}
                                        />
                                        <YAxis
                                            domain={[0, 100]}
                                            tickLine={false}
                                            axisLine={false}
                                        />
                                        <ChartTooltip
                                            content={<ChartTooltipContent />}
                                        />
                                        <ChartLegend
                                            content={<ChartLegendContent />}
                                        />
                                        <Area
                                            type="monotone"
                                            dataKey="average_percent"
                                            stroke="var(--color-average_percent)"
                                            fill="var(--color-average_percent)"
                                            fillOpacity={0.18}
                                        />
                                        <Area
                                            type="monotone"
                                            dataKey="pass_rate"
                                            stroke="var(--color-pass_rate)"
                                            fill="var(--color-pass_rate)"
                                            fillOpacity={0.12}
                                        />
                                    </AreaChart>
                                </ChartContainer>
                            )}
                        </CardContent>
                    </Card>
                </div>

                <div className="grid gap-4 lg:grid-cols-2">
                    <Card>
                        <CardHeader>
                            <CardTitle className="text-base">
                                Activity Submissions by Category
                            </CardTitle>
                            <CardDescription>
                                Completed, late, and missing/ANS submissions
                                across activity types.
                            </CardDescription>
                        </CardHeader>
                        <CardContent>
                            {activityTypeData.length === 0 ? (
                                <p className="py-8 text-center text-sm text-muted-foreground">
                                    No class activities recorded yet.
                                </p>
                            ) : (
                                <ChartContainer
                                    config={activityTypeChartConfig}
                                    className="h-[240px] w-full"
                                >
                                    <BarChart
                                        accessibilityLayer
                                        data={activityTypeData}
                                    >
                                        <CartesianGrid vertical={false} />
                                        <XAxis
                                            dataKey="label"
                                            tickLine={false}
                                            tickMargin={8}
                                            axisLine={false}
                                        />
                                        <YAxis
                                            tickLine={false}
                                            axisLine={false}
                                        />
                                        <ChartTooltip
                                            content={<ChartTooltipContent />}
                                        />
                                        <ChartLegend
                                            content={<ChartLegendContent />}
                                        />
                                        <Bar
                                            dataKey="completed_count"
                                            stackId="a"
                                            fill="var(--color-completed_count)"
                                        />
                                        <Bar
                                            dataKey="late_count"
                                            stackId="a"
                                            fill="var(--color-late_count)"
                                        />
                                        <Bar
                                            dataKey="missing_count"
                                            stackId="a"
                                            fill="var(--color-missing_count)"
                                            radius={[4, 4, 0, 0]}
                                        />
                                    </BarChart>
                                </ChartContainer>
                            )}
                        </CardContent>
                    </Card>

                    {roleView !== 'teacher' ? (
                        <Card>
                            <CardHeader>
                                <CardTitle className="text-base">
                                    {roleView === 'course_coordinator'
                                        ? 'Coordinator Verification & Workflow Pipeline'
                                        : 'Offering Marks Workflow Distribution'}
                                </CardTitle>
                                <CardDescription>
                                    Offerings grouped by Draft, Submitted,
                                    Verified, Approved, and Locked state.
                                </CardDescription>
                            </CardHeader>
                            <CardContent>
                                {workflowData.length === 0 ? (
                                    <p className="py-8 text-center text-sm text-muted-foreground">
                                        No offerings found.
                                    </p>
                                ) : (
                                    <ChartContainer
                                        config={workflowChartConfig}
                                        className="h-[240px] w-full"
                                    >
                                        <BarChart
                                            accessibilityLayer
                                            data={workflowData}
                                        >
                                            <CartesianGrid vertical={false} />
                                            <XAxis
                                                dataKey="label"
                                                tickLine={false}
                                                tickMargin={8}
                                                axisLine={false}
                                            />
                                            <YAxis
                                                allowDecimals={false}
                                                tickLine={false}
                                                axisLine={false}
                                            />
                                            <ChartTooltip
                                                content={
                                                    <ChartTooltipContent />
                                                }
                                            />
                                            <Bar
                                                dataKey="count"
                                                fill="var(--color-count)"
                                                radius={4}
                                            />
                                        </BarChart>
                                    </ChartContainer>
                                )}
                            </CardContent>
                        </Card>
                    ) : (
                        <Card>
                            <CardHeader>
                                <CardTitle className="flex items-center gap-2 text-base">
                                    <AlertTriangle className="h-4 w-4 text-destructive" />
                                    At-Risk Students in Your Offerings
                                </CardTitle>
                                <CardDescription>
                                    Flagged by low attendance (&lt;{' '}
                                    {thresholds?.low_attendance_percent ?? 75}%)
                                    and missing class work.
                                </CardDescription>
                            </CardHeader>
                            <CardContent>
                                {riskFlags.length === 0 ? (
                                    <p className="py-6 text-sm text-muted-foreground">
                                        No students currently triggered the risk
                                        rule.
                                    </p>
                                ) : (
                                    <Table>
                                        <TableHeader>
                                            <TableRow>
                                                <TableHead>Student</TableHead>
                                                <TableHead>Att %</TableHead>
                                                <TableHead>Missing</TableHead>
                                                <TableHead>Flags</TableHead>
                                            </TableRow>
                                        </TableHeader>
                                        <TableBody>
                                            {riskFlags.slice(0, 6).map((rf) => (
                                                <TableRow
                                                    key={rf.enrollment_id}
                                                >
                                                    <TableCell>
                                                        <div className="font-medium">
                                                            {rf.student_name}
                                                        </div>
                                                        <div className="font-mono text-xs text-muted-foreground">
                                                            {rf.student_code}
                                                        </div>
                                                    </TableCell>
                                                    <TableCell>
                                                        {rf.attendance_percent}%
                                                    </TableCell>
                                                    <TableCell>
                                                        <Badge variant="destructive">
                                                            {rf.missing_count}
                                                        </Badge>
                                                    </TableCell>
                                                    <TableCell className="text-xs">
                                                        {rf.reasons.join(' · ')}
                                                    </TableCell>
                                                </TableRow>
                                            ))}
                                        </TableBody>
                                    </Table>
                                )}
                            </CardContent>
                        </Card>
                    )}
                </div>

                {/* Full Risk Flags Panel (Non-teacher primary view + Top/Bottom Performers) */}
                {roleView !== 'teacher' && (
                    <Card>
                        <CardHeader className="flex flex-row items-center justify-between">
                            <div>
                                <CardTitle className="flex items-center gap-2 text-base">
                                    <AlertTriangle className="h-4 w-4 text-destructive" />
                                    Risk Flags — Low Attendance + Missing Work (
                                    {kpis?.risk_flagged_count ?? 0})
                                </CardTitle>
                                <CardDescription>
                                    Students with attendance below{' '}
                                    {thresholds?.low_attendance_percent ?? 75}%
                                    and at least{' '}
                                    {thresholds?.risk_min_missing_activities ??
                                        1}{' '}
                                    missing/ANS activity(ies).
                                </CardDescription>
                            </div>
                            <Button asChild size="sm" variant="outline">
                                <Link href={activityReportsIndex()}>
                                    Open Activity Report
                                </Link>
                            </Button>
                        </CardHeader>
                        <CardContent>
                            {riskFlags.length === 0 ? (
                                <p className="py-4 text-sm text-muted-foreground">
                                    No students currently match the risk
                                    criteria.
                                </p>
                            ) : (
                                <Table>
                                    <TableHeader>
                                        <TableRow>
                                            <TableHead>Student ID</TableHead>
                                            <TableHead>Name</TableHead>
                                            <TableHead>
                                                Batch / Program
                                            </TableHead>
                                            <TableHead className="text-center">
                                                Attendance %
                                            </TableHead>
                                            <TableHead className="text-center">
                                                Missing / ANS
                                            </TableHead>
                                            <TableHead className="text-center">
                                                Avg Marks
                                            </TableHead>
                                            <TableHead>Reasons</TableHead>
                                        </TableRow>
                                    </TableHeader>
                                    <TableBody>
                                        {riskFlags.map((rf) => (
                                            <TableRow key={rf.enrollment_id}>
                                                <TableCell className="font-mono text-xs">
                                                    {rf.student_code}
                                                </TableCell>
                                                <TableCell className="font-medium">
                                                    {rf.student_name}
                                                </TableCell>
                                                <TableCell className="text-xs">
                                                    {rf.batch_label} ·{' '}
                                                    {rf.program_code}
                                                </TableCell>
                                                <TableCell className="text-center">
                                                    {rf.has_attendance
                                                        ? `${rf.attendance_percent}%`
                                                        : '—'}
                                                </TableCell>
                                                <TableCell className="text-center">
                                                    <Badge variant="destructive">
                                                        {rf.missing_count}
                                                    </Badge>
                                                </TableCell>
                                                <TableCell className="text-center">
                                                    {rf.avg_mark_score ?? '—'}
                                                </TableCell>
                                                <TableCell className="text-xs text-muted-foreground">
                                                    {rf.reasons.join(' · ')}
                                                </TableCell>
                                            </TableRow>
                                        ))}
                                    </TableBody>
                                </Table>
                            )}
                        </CardContent>
                    </Card>
                )}

                <div className="grid gap-4 lg:grid-cols-2">
                    <Card>
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2 text-base">
                                <TrendingUp className="h-4 w-4 text-emerald-600" />
                                Top Performers (Top{' '}
                                {thresholds?.top_bottom_limit ?? 5})
                            </CardTitle>
                            <CardDescription>
                                Highest composite score combining assessment
                                marks, attendance %, and activity scores.
                            </CardDescription>
                        </CardHeader>
                        <CardContent>
                            {topPerformers.length === 0 ? (
                                <p className="py-4 text-sm text-muted-foreground">
                                    No student performance data yet.
                                </p>
                            ) : (
                                <Table>
                                    <TableHeader>
                                        <TableRow>
                                            <TableHead>Student</TableHead>
                                            <TableHead>Batch</TableHead>
                                            <TableHead className="text-center">
                                                Att %
                                            </TableHead>
                                            <TableHead className="text-center">
                                                Act %
                                            </TableHead>
                                            <TableHead className="text-center">
                                                Score
                                            </TableHead>
                                        </TableRow>
                                    </TableHeader>
                                    <TableBody>
                                        {topPerformers.map((p) => (
                                            <TableRow key={p.enrollment_id}>
                                                <TableCell>
                                                    <div className="font-medium">
                                                        {p.student_name}
                                                    </div>
                                                    <div className="font-mono text-xs text-muted-foreground">
                                                        {p.student_code}
                                                    </div>
                                                </TableCell>
                                                <TableCell className="text-xs">
                                                    {p.batch_label}
                                                </TableCell>
                                                <TableCell className="text-center">
                                                    {p.has_attendance
                                                        ? `${p.attendance_percent}%`
                                                        : '—'}
                                                </TableCell>
                                                <TableCell className="text-center">
                                                    {p.activity_score_percent !==
                                                    null
                                                        ? `${p.activity_score_percent}%`
                                                        : '—'}
                                                </TableCell>
                                                <TableCell className="text-center font-semibold">
                                                    {p.composite_score}
                                                </TableCell>
                                            </TableRow>
                                        ))}
                                    </TableBody>
                                </Table>
                            )}
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2 text-base">
                                <TrendingDown className="h-4 w-4 text-amber-600" />
                                Needs Attention (Bottom{' '}
                                {thresholds?.top_bottom_limit ?? 5})
                            </CardTitle>
                            <CardDescription>
                                Lowest composite performance students needing
                                coaching or follow-up.
                            </CardDescription>
                        </CardHeader>
                        <CardContent>
                            {bottomPerformers.length === 0 ? (
                                <p className="py-4 text-sm text-muted-foreground">
                                    No student performance data yet.
                                </p>
                            ) : (
                                <Table>
                                    <TableHeader>
                                        <TableRow>
                                            <TableHead>Student</TableHead>
                                            <TableHead>Batch</TableHead>
                                            <TableHead className="text-center">
                                                Att %
                                            </TableHead>
                                            <TableHead className="text-center">
                                                Missing
                                            </TableHead>
                                            <TableHead className="text-center">
                                                Score
                                            </TableHead>
                                        </TableRow>
                                    </TableHeader>
                                    <TableBody>
                                        {bottomPerformers.map((p) => (
                                            <TableRow key={p.enrollment_id}>
                                                <TableCell>
                                                    <div className="font-medium">
                                                        {p.student_name}
                                                    </div>
                                                    <div className="font-mono text-xs text-muted-foreground">
                                                        {p.student_code}
                                                    </div>
                                                </TableCell>
                                                <TableCell className="text-xs">
                                                    {p.batch_label}
                                                </TableCell>
                                                <TableCell className="text-center">
                                                    {p.has_attendance
                                                        ? `${p.attendance_percent}%`
                                                        : '—'}
                                                </TableCell>
                                                <TableCell className="text-center">
                                                    {p.missing_count > 0 ? (
                                                        <Badge variant="destructive">
                                                            {p.missing_count}
                                                        </Badge>
                                                    ) : (
                                                        0
                                                    )}
                                                </TableCell>
                                                <TableCell className="text-center font-semibold">
                                                    {p.composite_score}
                                                </TableCell>
                                            </TableRow>
                                        ))}
                                    </TableBody>
                                </Table>
                            )}
                        </CardContent>
                    </Card>
                </div>

                <Card>
                    <CardHeader className="flex flex-row items-center justify-between">
                        <div>
                            <CardTitle>
                                Course Offerings &amp; Marks Queue
                            </CardTitle>
                            <CardDescription>
                                Jump straight into marks entry, verification, or
                                tabulation sheets.
                            </CardDescription>
                        </div>
                        <Button asChild variant="outline" size="sm">
                            <Link href={offeringsIndex()}>All Offerings</Link>
                        </Button>
                    </CardHeader>
                    <CardContent>
                        {recentOfferings.length === 0 ? (
                            <p className="py-4 text-sm text-muted-foreground">
                                No course offerings assigned yet.
                            </p>
                        ) : (
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead>Batch</TableHead>
                                        <TableHead>Subject</TableHead>
                                        <TableHead>Semester / Type</TableHead>
                                        <TableHead>Instructor</TableHead>
                                        <TableHead>Status</TableHead>
                                        <TableHead className="text-right">
                                            Action
                                        </TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {recentOfferings.map((o) => (
                                        <TableRow key={o.id}>
                                            <TableCell className="font-medium">
                                                {o.batch_label}
                                            </TableCell>
                                            <TableCell>
                                                {o.subject_name}
                                            </TableCell>
                                            <TableCell>
                                                {o.semester_name} (
                                                {o.assessment_type})
                                            </TableCell>
                                            <TableCell>
                                                {o.teacher_name ?? 'Unassigned'}
                                            </TableCell>
                                            <TableCell>
                                                <Badge variant="outline">
                                                    {o.marks_workflow_label}
                                                </Badge>
                                            </TableCell>
                                            <TableCell className="text-right">
                                                <Button
                                                    asChild
                                                    size="sm"
                                                    variant="secondary"
                                                >
                                                    <Link
                                                        href={marksEdit(o.id)}
                                                    >
                                                        <ClipboardCheck className="mr-1.5 h-3.5 w-3.5" />
                                                        Open Grid
                                                    </Link>
                                                </Button>
                                            </TableCell>
                                        </TableRow>
                                    ))}
                                </TableBody>
                            </Table>
                        )}
                    </CardContent>
                </Card>

                {can?.viewResults && (
                    <div className="grid gap-4 md:grid-cols-2">
                        <Card>
                            <CardHeader>
                                <CardTitle className="flex items-center gap-2 text-base">
                                    <FileSpreadsheet className="h-4 w-4" />
                                    Result Generation Workflow
                                </CardTitle>
                                <CardDescription>
                                    Aggregate approved offerings into frozen,
                                    versioned semester snapshots and export
                                    XLSX/PDF sheets.
                                </CardDescription>
                            </CardHeader>
                            <CardContent>
                                <Button asChild variant="outline" size="sm">
                                    <Link href={resultsIndex()}>
                                        Go to Semester Results
                                    </Link>
                                </Button>
                            </CardContent>
                        </Card>

                        <Card>
                            <CardHeader>
                                <CardTitle className="flex items-center gap-2 text-base">
                                    <Award className="h-4 w-4" />
                                    Official Transcripts
                                </CardTitle>
                                <CardDescription>
                                    Issue QR-verified PDF transcripts from
                                    published snapshots individually or as bulk
                                    ZIP bundles.
                                </CardDescription>
                            </CardHeader>
                            <CardContent>
                                <Button asChild variant="outline" size="sm">
                                    <Link href={transcriptsIndex()}>
                                        Manage Transcripts
                                    </Link>
                                </Button>
                            </CardContent>
                        </Card>
                    </div>
                )}
            </div>
        </>
    );
}

Dashboard.layout = {
    breadcrumbs: [
        {
            title: 'Dashboard',
            href: dashboard(),
        },
    ],
};
