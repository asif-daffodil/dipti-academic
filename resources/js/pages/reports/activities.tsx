import { Head, router } from '@inertiajs/react';
import {
    AlertTriangle,
    Download,
    FileSpreadsheet,
    FileText,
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
import {
    index as activityReportsIndex,
    pdf as exportPdfRoute,
    xlsx as exportXlsxRoute,
} from '@/routes/reports/activities';

type ActivityReportPayload = {
    filters: {
        program_id: string;
        batch_id: string;
        offering_id: string;
        activity_type: string;
        date_from: string;
        date_to: string;
    };
    summary: {
        offerings_count: number;
        activities_count: number;
        students_count: number;
        overall_completion_rate: number;
        average_marks_percent: number;
        late_count: number;
        missing_ans_count: number;
        average_participation_score: number;
        risk_flagged_count: number;
    };
    thresholds: {
        low_attendance_percent: number;
        risk_min_missing_activities: number;
        risk_logic_mode: string;
    };
    activity_breakdown: Array<{
        id: number;
        offering_id: number;
        offering_label: string;
        type: string;
        type_label: string;
        title: string;
        due_at: string | null;
        max_marks: number;
        target_count: number;
        completed_count: number;
        graded_count: number;
        late_count: number;
        missing_count: number;
        ans_count: number;
        completion_rate: number;
        average_marks: number;
        average_percent: number;
    }>;
    student_rows: Array<{
        enrollment_id: number;
        student_code: string;
        student_name: string;
        program_code: string;
        batch_label: string;
        offering_id: number;
        offering_label: string;
        activities_total: number;
        completed_count: number;
        late_count: number;
        missing_count: number;
        ans_count: number;
        completion_rate: number;
        marks_earned: number;
        marks_possible: number;
        activity_average_percent: number;
        attendance_percent: number;
        has_attendance: boolean;
        participation_score: number;
        late_activities: string[];
        missing_activities: string[];
        is_at_risk: boolean;
    }>;
    late_missing_entries: Array<{
        student_code: string;
        student_name: string;
        batch_label: string;
        offering_label: string;
        activity_id: number;
        activity_title: string;
        activity_type_label: string;
        due_at: string | null;
        status_label: string;
        is_late: boolean;
        is_ans: boolean;
        submitted_at: string | null;
    }>;
    activity_type_options: Array<{ value: string; label: string }>;
};

type FilterOptions = {
    programs: Array<{ id: number; code: string; name: string }>;
    batches: Array<{ id: number; batch_number: number; label: string }>;
    offerings: Array<{ id: number; label: string }>;
};

export default function ActivityReportsIndex({
    report,
    filterOptions,
}: {
    report: ActivityReportPayload;
    filterOptions: FilterOptions;
}) {
    const [filters, setFilters] = useState(report.filters);

    const buildQuery = () => {
        const q: Record<string, string> = {};
        for (const [k, v] of Object.entries(filters)) {
            if (v !== '' && v !== null && v !== undefined) {
                q[k] = String(v);
            }
        }
        return q;
    };

    const applyFilters = (e: React.FormEvent) => {
        e.preventDefault();
        router.get(
            activityReportsIndex.url({ query: buildQuery() }),
            {},
            {
                preserveState: true,
            },
        );
    };

    const resetFilters = () => {
        const empty = {
            program_id: '',
            batch_id: '',
            offering_id: '',
            activity_type: '',
            date_from: '',
            date_to: '',
        };
        setFilters(empty);
        router.get(activityReportsIndex.url(), {}, { preserveState: true });
    };

    const xlsxUrl = exportXlsxRoute.url({ query: buildQuery() });
    const pdfUrl = exportPdfRoute.url({ query: buildQuery() });

    return (
        <>
            <Head title="Class Activity Report" />
            <div className="flex flex-1 flex-col gap-6 p-4 md:p-6">
                <div className="flex flex-wrap items-center justify-between gap-4">
                    <div>
                        <h1 className="text-2xl font-semibold tracking-tight">
                            Class Activity &amp; Participation Report
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            Completion rates, average marks, late/missing
                            submissions, and combined attendance + activity
                            participation per offering &amp; batch.
                        </p>
                    </div>
                    <div className="flex flex-wrap gap-2">
                        <Button asChild variant="outline" size="sm">
                            <a href={xlsxUrl}>
                                <FileSpreadsheet className="mr-1.5 h-4 w-4" />
                                Export XLSX
                            </a>
                        </Button>
                        <Button asChild size="sm">
                            <a href={pdfUrl}>
                                <FileText className="mr-1.5 h-4 w-4" />
                                <Download className="mr-1.5 h-4 w-4" />
                                Export PDF
                            </a>
                        </Button>
                    </div>
                </div>

                <Card>
                    <CardContent className="pt-6">
                        <form
                            onSubmit={applyFilters}
                            className="grid gap-4 md:grid-cols-3 lg:grid-cols-6"
                        >
                            <div className="space-y-1">
                                <Label>Program</Label>
                                <Select
                                    value={filters.program_id || 'all'}
                                    onValueChange={(v) =>
                                        setFilters((p) => ({
                                            ...p,
                                            program_id: v === 'all' ? '' : v,
                                        }))
                                    }
                                >
                                    <SelectTrigger>
                                        <SelectValue placeholder="All Programs" />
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
                                                {p.code} — {p.name}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            </div>

                            <div className="space-y-1">
                                <Label>Batch</Label>
                                <Select
                                    value={filters.batch_id || 'all'}
                                    onValueChange={(v) =>
                                        setFilters((p) => ({
                                            ...p,
                                            batch_id: v === 'all' ? '' : v,
                                        }))
                                    }
                                >
                                    <SelectTrigger>
                                        <SelectValue placeholder="All Batches" />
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
                                <Label>Offering</Label>
                                <Select
                                    value={filters.offering_id || 'all'}
                                    onValueChange={(v) =>
                                        setFilters((p) => ({
                                            ...p,
                                            offering_id: v === 'all' ? '' : v,
                                        }))
                                    }
                                >
                                    <SelectTrigger>
                                        <SelectValue placeholder="All Offerings" />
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
                                <Label>Activity Type</Label>
                                <Select
                                    value={filters.activity_type || 'all'}
                                    onValueChange={(v) =>
                                        setFilters((p) => ({
                                            ...p,
                                            activity_type: v === 'all' ? '' : v,
                                        }))
                                    }
                                >
                                    <SelectTrigger>
                                        <SelectValue placeholder="All Types" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="all">
                                            All Types
                                        </SelectItem>
                                        {report.activity_type_options.map(
                                            (t) => (
                                                <SelectItem
                                                    key={t.value}
                                                    value={t.value}
                                                >
                                                    {t.label}
                                                </SelectItem>
                                            ),
                                        )}
                                    </SelectContent>
                                </Select>
                            </div>

                            <div className="space-y-1">
                                <Label>Due From</Label>
                                <Input
                                    type="date"
                                    value={filters.date_from}
                                    onChange={(e) =>
                                        setFilters((p) => ({
                                            ...p,
                                            date_from: e.target.value,
                                        }))
                                    }
                                />
                            </div>

                            <div className="space-y-1">
                                <Label>Due To</Label>
                                <Input
                                    type="date"
                                    value={filters.date_to}
                                    onChange={(e) =>
                                        setFilters((p) => ({
                                            ...p,
                                            date_to: e.target.value,
                                        }))
                                    }
                                />
                            </div>

                            <div className="flex items-end gap-2 md:col-span-3 lg:col-span-6">
                                <Button type="submit" size="sm">
                                    Apply Filters
                                </Button>
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="sm"
                                    onClick={resetFilters}
                                >
                                    Reset
                                </Button>
                            </div>
                        </form>
                    </CardContent>
                </Card>

                <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-5">
                    <Card>
                        <CardHeader className="pb-2">
                            <CardTitle className="text-sm font-medium">
                                Completion Rate
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            <div className="text-2xl font-bold">
                                {report.summary.overall_completion_rate}%
                            </div>
                            <p className="text-xs text-muted-foreground">
                                Across {report.summary.activities_count}{' '}
                                activity(ies)
                            </p>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader className="pb-2">
                            <CardTitle className="text-sm font-medium">
                                Avg Activity Score
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            <div className="text-2xl font-bold">
                                {report.summary.average_marks_percent}%
                            </div>
                            <p className="text-xs text-muted-foreground">
                                Graded submissions average
                            </p>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader className="pb-2">
                            <CardTitle className="text-sm font-medium">
                                Combined Participation
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            <div className="text-2xl font-bold">
                                {report.summary.average_participation_score}%
                            </div>
                            <p className="text-xs text-muted-foreground">
                                Attendance + activity completion
                            </p>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader className="pb-2">
                            <CardTitle className="text-sm font-medium">
                                Late / Missing (ANS)
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            <div className="text-2xl font-bold">
                                {report.summary.late_count} /{' '}
                                {report.summary.missing_ans_count}
                            </div>
                            <p className="text-xs text-muted-foreground">
                                Late vs unsubmitted records
                            </p>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader className="pb-2">
                            <CardTitle className="text-sm font-medium">
                                Risk-Flagged
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            <div className="flex items-center gap-2 text-2xl font-bold text-destructive">
                                <AlertTriangle className="h-5 w-5" />
                                {report.summary.risk_flagged_count}
                            </div>
                            <p className="text-xs text-muted-foreground">
                                Att &lt;{' '}
                                {report.thresholds.low_attendance_percent}%
                                &amp; missing &ge;{' '}
                                {report.thresholds.risk_min_missing_activities}
                            </p>
                        </CardContent>
                    </Card>
                </div>

                <Tabs defaultValue="participation" className="space-y-4">
                    <TabsList>
                        <TabsTrigger value="participation">
                            Student Participation ({report.student_rows.length})
                        </TabsTrigger>
                        <TabsTrigger value="activities">
                            Activities Summary (
                            {report.activity_breakdown.length})
                        </TabsTrigger>
                        <TabsTrigger value="late-missing">
                            Late &amp; Missing List (
                            {report.late_missing_entries.length})
                        </TabsTrigger>
                    </TabsList>

                    <TabsContent value="participation">
                        <Card>
                            <CardHeader>
                                <CardTitle className="text-base">
                                    Student-Wise Participation (Attendance +
                                    Activities)
                                </CardTitle>
                                <CardDescription>
                                    Tracks each student&apos;s activity
                                    completion, average marks, attendance %,
                                    combined participation, and risk flags.
                                </CardDescription>
                            </CardHeader>
                            <CardContent>
                                <Table>
                                    <TableHeader>
                                        <TableRow>
                                            <TableHead>Student ID</TableHead>
                                            <TableHead>Name</TableHead>
                                            <TableHead>Offering</TableHead>
                                            <TableHead className="text-center">
                                                Completion
                                            </TableHead>
                                            <TableHead className="text-center">
                                                Activity Avg
                                            </TableHead>
                                            <TableHead className="text-center">
                                                Attendance %
                                            </TableHead>
                                            <TableHead className="text-center">
                                                Participation %
                                            </TableHead>
                                            <TableHead>
                                                Late / Missing
                                            </TableHead>
                                            <TableHead>Status</TableHead>
                                        </TableRow>
                                    </TableHeader>
                                    <TableBody>
                                        {report.student_rows.map((r, i) => (
                                            <TableRow
                                                key={`${r.enrollment_id}-${r.offering_id}-${i}`}
                                            >
                                                <TableCell className="font-mono text-xs">
                                                    {r.student_code}
                                                </TableCell>
                                                <TableCell className="font-medium">
                                                    {r.student_name}
                                                </TableCell>
                                                <TableCell className="text-xs">
                                                    {r.offering_label}
                                                </TableCell>
                                                <TableCell className="text-center">
                                                    {r.completed_count}/
                                                    {r.activities_total} (
                                                    {r.completion_rate}%)
                                                </TableCell>
                                                <TableCell className="text-center">
                                                    {r.marks_earned}/
                                                    {r.marks_possible} (
                                                    {r.activity_average_percent}
                                                    %)
                                                </TableCell>
                                                <TableCell className="text-center">
                                                    {r.has_attendance
                                                        ? `${r.attendance_percent}%`
                                                        : '—'}
                                                </TableCell>
                                                <TableCell className="text-center font-semibold">
                                                    {r.participation_score}%
                                                </TableCell>
                                                <TableCell className="text-xs">
                                                    L:{r.late_count} · M:
                                                    {r.missing_count} · ANS:
                                                    {r.ans_count}
                                                </TableCell>
                                                <TableCell>
                                                    {r.is_at_risk ? (
                                                        <Badge variant="destructive">
                                                            At Risk
                                                        </Badge>
                                                    ) : (
                                                        <Badge variant="outline">
                                                            OK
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

                    <TabsContent value="activities">
                        <Card>
                            <CardHeader>
                                <CardTitle className="text-base">
                                    Offering Activity Breakdown
                                </CardTitle>
                            </CardHeader>
                            <CardContent>
                                <Table>
                                    <TableHeader>
                                        <TableRow>
                                            <TableHead>Offering</TableHead>
                                            <TableHead>Type</TableHead>
                                            <TableHead>Title</TableHead>
                                            <TableHead>Due</TableHead>
                                            <TableHead className="text-center">
                                                Completion %
                                            </TableHead>
                                            <TableHead className="text-center">
                                                Avg Marks
                                            </TableHead>
                                            <TableHead className="text-center">
                                                Late / Missing
                                            </TableHead>
                                        </TableRow>
                                    </TableHeader>
                                    <TableBody>
                                        {report.activity_breakdown.map((a) => (
                                            <TableRow key={a.id}>
                                                <TableCell className="text-xs">
                                                    {a.offering_label}
                                                </TableCell>
                                                <TableCell>
                                                    <Badge variant="secondary">
                                                        {a.type_label}
                                                    </Badge>
                                                </TableCell>
                                                <TableCell className="font-medium">
                                                    {a.title}
                                                </TableCell>
                                                <TableCell className="text-xs">
                                                    {a.due_at ?? '—'}
                                                </TableCell>
                                                <TableCell className="text-center">
                                                    {a.completed_count}/
                                                    {a.target_count} (
                                                    {a.completion_rate}%)
                                                </TableCell>
                                                <TableCell className="text-center">
                                                    {a.average_marks}/
                                                    {a.max_marks} (
                                                    {a.average_percent}%)
                                                </TableCell>
                                                <TableCell className="text-center">
                                                    L:{a.late_count} · M:
                                                    {a.missing_count} · ANS:
                                                    {a.ans_count}
                                                </TableCell>
                                            </TableRow>
                                        ))}
                                    </TableBody>
                                </Table>
                            </CardContent>
                        </Card>
                    </TabsContent>

                    <TabsContent value="late-missing">
                        <Card>
                            <CardHeader>
                                <CardTitle className="text-base">
                                    Late &amp; Missing / ANS Submissions
                                </CardTitle>
                            </CardHeader>
                            <CardContent>
                                <Table>
                                    <TableHeader>
                                        <TableRow>
                                            <TableHead>Student ID</TableHead>
                                            <TableHead>Name</TableHead>
                                            <TableHead>Offering</TableHead>
                                            <TableHead>Type</TableHead>
                                            <TableHead>Activity</TableHead>
                                            <TableHead>Due</TableHead>
                                            <TableHead>Status</TableHead>
                                        </TableRow>
                                    </TableHeader>
                                    <TableBody>
                                        {report.late_missing_entries.map(
                                            (e, idx) => (
                                                <TableRow
                                                    key={`${e.student_code}-${e.activity_id}-${idx}`}
                                                >
                                                    <TableCell className="font-mono text-xs">
                                                        {e.student_code}
                                                    </TableCell>
                                                    <TableCell>
                                                        {e.student_name}
                                                    </TableCell>
                                                    <TableCell className="text-xs">
                                                        {e.offering_label}
                                                    </TableCell>
                                                    <TableCell>
                                                        <Badge variant="outline">
                                                            {
                                                                e.activity_type_label
                                                            }
                                                        </Badge>
                                                    </TableCell>
                                                    <TableCell>
                                                        {e.activity_title}
                                                    </TableCell>
                                                    <TableCell className="text-xs">
                                                        {e.due_at ?? '—'}
                                                    </TableCell>
                                                    <TableCell>
                                                        <Badge
                                                            variant={
                                                                e.is_late
                                                                    ? 'outline'
                                                                    : 'destructive'
                                                            }
                                                        >
                                                            {e.status_label}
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

ActivityReportsIndex.layout = {
    breadcrumbs: [
        {
            title: 'Activity Report',
            href: activityReportsIndex(),
        },
    ],
};
