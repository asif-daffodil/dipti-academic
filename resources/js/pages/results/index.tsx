import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import {
    AlertTriangle,
    CheckCircle2,
    Download,
    Play,
    ShieldCheck,
} from 'lucide-react';
import { useState } from 'react';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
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
import { Textarea } from '@/components/ui/textarea';
import {
    generate as generateResultRoute,
    publish as publishResultRoute,
    index as resultsIndex,
    student as studentResultRoute,
} from '@/routes/results';
import { pdf as runPdfRoute, xlsx as runXlsxRoute } from '@/routes/results/run';
import {
    pdf as snapshotPdfRoute,
    xlsx as snapshotXlsxRoute,
} from '@/routes/results/snapshot';
import type { EnumOption } from '@/types/academic';

type OfferingReadinessItem = {
    offering_id: number;
    subject_code: string;
    subject_name: string;
    teacher_name: string;
    workflow_status: string;
    workflow_label: string;
};

type StudentResultItem = {
    id: number;
    student_id: number;
    enrollment_id: number;
    grand_total: number;
    max_total: number;
    average: number;
    grade: string;
    passed: boolean;
    status_code: string | null;
    reasons: string[] | null;
    subject_results: Array<{
        subject_code: string;
        subject_name: string;
        total: number;
        grade: string;
        status_code?: string | null;
    }>;
    student: { id: number; student_code: string; name: string };
};

type ResultRunDetail = {
    id: number;
    batch_id: number;
    semester_id: number;
    program_id: number | null;
    assessment_type: string;
    status: string;
    missing_offerings: Array<{ subject_name?: string; reason: string }> | null;
    unapproved_offerings: OfferingReadinessItem[] | null;
    summary_stats: {
        total_students?: number;
        do_count?: number;
        bt_count?: number;
        ena_count?: number;
        appeared_count?: number;
        passed_count?: number;
        failed_count?: number;
        pass_rate?: number;
        fail_rate?: number;
        grade_distribution?: Record<string, number>;
    } | null;
    error_message: string | null;
    generated_at: string | null;
    batch: { label: string };
    semester: { name: string };
    program?: { code: string } | null;
    student_semester_results?: StudentResultItem[];
};

type SnapshotSummary = {
    id: number;
    result_run_id: number;
    version: number;
    is_current: boolean;
    republish_reason: string | null;
    published_at: string;
    assessment_type: string;
    batch: { label: string };
    semester: { name: string };
    program?: { code: string } | null;
    published_by?: { name: string } | null;
};

export default function ResultsIndex({
    filters,
    readiness,
    activeRun,
    snapshots,
    batches,
    semesters,
    programs,
    schemes,
    assessmentTypes,
}: {
    filters: {
        batch_id: number | null;
        semester_id: number | null;
        program_id: number | null;
        assessment_type: string;
        run_id: number | null;
    };
    readiness: {
        approved_offerings: OfferingReadinessItem[];
        unapproved_offerings: OfferingReadinessItem[];
        ready: boolean;
    } | null;
    activeRun: ResultRunDetail | null;
    snapshots: SnapshotSummary[];
    batches: Array<{ id: number; label: string }>;
    semesters: Array<{ id: number; name: string }>;
    programs: Array<{ id: number; code: string; name: string }>;
    schemes: Array<{ id: number; name: string }>;
    assessmentTypes: EnumOption[];
}) {
    const { auth } = usePage().props;
    const canGenerate = auth.can?.generateResults ?? false;
    const canPublish = auth.can?.publishResults ?? false;

    const [batchId, setBatchId] = useState(
        filters.batch_id
            ? String(filters.batch_id)
            : String(batches[0]?.id ?? ''),
    );
    const [semesterId, setSemesterId] = useState(
        filters.semester_id
            ? String(filters.semester_id)
            : String(semesters[0]?.id ?? ''),
    );
    const [programId, setProgramId] = useState(
        filters.program_id ? String(filters.program_id) : 'all',
    );
    const [assessmentType, setAssessmentType] = useState(
        filters.assessment_type || 'final',
    );
    const [schemeId, setSchemeId] = useState('auto');

    const [publishDialog, setPublishDialog] = useState(false);
    const publishForm = useForm({ republish_reason: '' });

    const inspectScope = () => {
        router.get(
            resultsIndex.url({
                query: {
                    batch_id: batchId,
                    semester_id: semesterId,
                    program_id: programId !== 'all' ? programId : undefined,
                    assessment_type: assessmentType,
                },
            }),
            {},
            { preserveState: true, replace: true },
        );
    };

    const runGenerate = () => {
        router.post(generateResultRoute.url(), {
            batch_id: Number(batchId),
            semester_id: Number(semesterId),
            program_id: programId !== 'all' ? Number(programId) : null,
            assessment_type: assessmentType,
            assessment_scheme_id: schemeId !== 'auto' ? Number(schemeId) : null,
        });
    };

    const existingCurrentSnapshot = activeRun
        ? snapshots.find(
              (s) =>
                  s.is_current &&
                  s.assessment_type === activeRun.assessment_type &&
                  s.batch.label === activeRun.batch.label &&
                  s.semester.name === activeRun.semester.name,
          )
        : undefined;

    const submitPublish = (e: React.FormEvent) => {
        e.preventDefault();
        if (!activeRun) {
            return;
        }
        publishForm.post(publishResultRoute.url(activeRun.id), {
            onSuccess: () => {
                setPublishDialog(false);
                publishForm.reset();
            },
        });
    };

    const studentRows = activeRun?.student_semester_results ?? [];
    const failRows = studentRows.filter((r) => r.status_code === 'FAIL');
    const enaRows = studentRows.filter((r) => r.status_code === 'ENA');
    const stats = activeRun?.summary_stats;

    return (
        <>
            <Head title="Semester Results" />
            <div className="flex flex-1 flex-col gap-6 p-4 md:p-6">
                <div>
                    <h1 className="text-2xl font-semibold">
                        Semester Results & Snapshots
                    </h1>
                    <p className="text-sm text-muted-foreground">
                        Generates results strictly from Approved/Locked
                        offerings and freezes immutable published snapshots.
                    </p>
                </div>

                <Card>
                    <CardHeader>
                        <CardTitle className="text-base">
                            Generation Scope
                        </CardTitle>
                        <CardDescription>
                            Inspect approved/unapproved offerings and queue
                            result computation.
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="flex flex-wrap items-end gap-3">
                        <div className="space-y-1">
                            <Label>Batch</Label>
                            <Select value={batchId} onValueChange={setBatchId}>
                                <SelectTrigger className="w-[150px]">
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    {batches.map((b) => (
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
                            <Label>Semester</Label>
                            <Select
                                value={semesterId}
                                onValueChange={setSemesterId}
                            >
                                <SelectTrigger className="w-[170px]">
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    {semesters.map((s) => (
                                        <SelectItem
                                            key={s.id}
                                            value={String(s.id)}
                                        >
                                            {s.name}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </div>
                        <div className="space-y-1">
                            <Label>Program</Label>
                            <Select
                                value={programId}
                                onValueChange={setProgramId}
                            >
                                <SelectTrigger className="w-[150px]">
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="all">
                                        All Programs
                                    </SelectItem>
                                    {programs.map((p) => (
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
                            <Label>Exam Type</Label>
                            <Select
                                value={assessmentType}
                                onValueChange={setAssessmentType}
                            >
                                <SelectTrigger className="w-[120px]">
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    {assessmentTypes.map((at) => (
                                        <SelectItem
                                            key={at.value}
                                            value={at.value}
                                        >
                                            {at.label}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </div>
                        <div className="space-y-1">
                            <Label>Overall Scheme</Label>
                            <Select
                                value={schemeId}
                                onValueChange={setSchemeId}
                            >
                                <SelectTrigger className="w-[210px]">
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="auto">
                                        From First Offering
                                    </SelectItem>
                                    {schemes.map((sc) => (
                                        <SelectItem
                                            key={sc.id}
                                            value={String(sc.id)}
                                        >
                                            {sc.name}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </div>
                        <Button variant="secondary" onClick={inspectScope}>
                            Inspect Readiness
                        </Button>
                        {canGenerate && (
                            <Button onClick={runGenerate}>
                                <Play className="mr-1.5 h-4 w-4" /> Generate
                                Result
                            </Button>
                        )}
                    </CardContent>
                </Card>

                {readiness && (
                    <div className="grid gap-4 md:grid-cols-2">
                        <Alert>
                            <CheckCircle2 className="h-4 w-4" />
                            <AlertTitle>
                                Approved Offerings (
                                {readiness.approved_offerings.length})
                            </AlertTitle>
                            <AlertDescription className="text-xs">
                                {readiness.approved_offerings.length === 0
                                    ? 'No approved offerings in this scope yet.'
                                    : readiness.approved_offerings
                                          .map(
                                              (o) =>
                                                  `${o.subject_code} (${o.workflow_label})`,
                                          )
                                          .join(', ')}
                            </AlertDescription>
                        </Alert>

                        <Alert
                            variant={
                                readiness.unapproved_offerings.length > 0
                                    ? 'destructive'
                                    : 'default'
                            }
                        >
                            <AlertTriangle className="h-4 w-4" />
                            <AlertTitle>
                                Unapproved / Missing Offerings (
                                {readiness.unapproved_offerings.length})
                            </AlertTitle>
                            <AlertDescription className="text-xs">
                                {readiness.unapproved_offerings.length === 0
                                    ? 'All offerings in scope are approved.'
                                    : readiness.unapproved_offerings
                                          .map(
                                              (o) =>
                                                  `${o.subject_name} [${o.workflow_label}]`,
                                          )
                                          .join(', ')}
                            </AlertDescription>
                        </Alert>
                    </div>
                )}

                {activeRun && (
                    <Card>
                        <CardHeader className="flex flex-row flex-wrap items-center justify-between gap-4">
                            <div>
                                <CardTitle>
                                    Run #{activeRun.id} —{' '}
                                    {activeRun.batch.label} •{' '}
                                    {activeRun.semester.name} (
                                    {activeRun.assessment_type})
                                </CardTitle>
                                <CardDescription>
                                    Status:{' '}
                                    <Badge variant="outline">
                                        {activeRun.status}
                                    </Badge>{' '}
                                    {activeRun.error_message &&
                                        `— ${activeRun.error_message}`}
                                </CardDescription>
                            </div>
                            <div className="flex flex-wrap gap-2">
                                {activeRun.status === 'completed' && (
                                    <>
                                        <Button
                                            asChild
                                            size="sm"
                                            variant="outline"
                                        >
                                            <a
                                                href={runXlsxRoute.url(
                                                    activeRun.id,
                                                )}
                                            >
                                                <Download className="mr-1.5 h-3.5 w-3.5" />
                                                XLSX
                                            </a>
                                        </Button>
                                        <Button
                                            asChild
                                            size="sm"
                                            variant="outline"
                                        >
                                            <a
                                                href={runPdfRoute.url(
                                                    activeRun.id,
                                                )}
                                            >
                                                <Download className="mr-1.5 h-3.5 w-3.5" />
                                                PDF
                                            </a>
                                        </Button>
                                    </>
                                )}
                                {canPublish &&
                                    activeRun.status === 'completed' && (
                                        <Button
                                            size="sm"
                                            onClick={() =>
                                                setPublishDialog(true)
                                            }
                                        >
                                            <ShieldCheck className="mr-1.5 h-4 w-4" />
                                            {existingCurrentSnapshot
                                                ? 'Republish Snapshot'
                                                : 'Publish Snapshot'}
                                        </Button>
                                    )}
                            </div>
                        </CardHeader>

                        <CardContent className="space-y-6">
                            {stats && (
                                <div className="grid gap-3 sm:grid-cols-3 lg:grid-cols-6">
                                    <div className="rounded-md border p-3 text-center">
                                        <div className="text-xs text-muted-foreground">
                                            Total Students
                                        </div>
                                        <div className="text-lg font-bold">
                                            {stats.total_students ?? 0}
                                        </div>
                                    </div>
                                    <div className="rounded-md border p-3 text-center">
                                        <div className="text-xs text-muted-foreground">
                                            Appeared
                                        </div>
                                        <div className="text-lg font-bold">
                                            {stats.appeared_count ?? 0}
                                        </div>
                                    </div>
                                    <div className="rounded-md border p-3 text-center">
                                        <div className="text-xs text-muted-foreground">
                                            DO / BT / ENA
                                        </div>
                                        <div className="text-lg font-bold">
                                            {stats.do_count ?? 0} /{' '}
                                            {stats.bt_count ?? 0} /{' '}
                                            {stats.ena_count ?? 0}
                                        </div>
                                    </div>
                                    <div className="rounded-md border p-3 text-center">
                                        <div className="text-xs text-muted-foreground">
                                            Pass Rate
                                        </div>
                                        <div className="text-lg font-bold">
                                            {stats.pass_rate ?? 0}%
                                        </div>
                                    </div>
                                    <div className="rounded-md border p-3 text-center">
                                        <div className="text-xs text-muted-foreground">
                                            Fail Rate
                                        </div>
                                        <div className="text-lg font-bold">
                                            {stats.fail_rate ?? 0}%
                                        </div>
                                    </div>
                                    <div className="rounded-md border p-3 text-center">
                                        <div className="text-xs text-muted-foreground">
                                            Distribution
                                        </div>
                                        <div className="mt-1 flex flex-wrap justify-center gap-1">
                                            {Object.entries(
                                                stats.grade_distribution ?? {},
                                            ).map(([g, c]) => (
                                                <Badge
                                                    key={g}
                                                    variant="secondary"
                                                >
                                                    {g}:{c}
                                                </Badge>
                                            ))}
                                        </div>
                                    </div>
                                </div>
                            )}

                            <Tabs defaultValue="sheet">
                                <TabsList>
                                    <TabsTrigger value="sheet">
                                        Result Sheet ({studentRows.length})
                                    </TabsTrigger>
                                    <TabsTrigger value="fail">
                                        Fail List ({failRows.length})
                                    </TabsTrigger>
                                    <TabsTrigger value="ena">
                                        ENA List ({enaRows.length})
                                    </TabsTrigger>
                                    <TabsTrigger value="snapshots">
                                        Published Snapshots ({snapshots.length})
                                    </TabsTrigger>
                                </TabsList>

                                <TabsContent value="sheet" className="pt-4">
                                    <Table>
                                        <TableHeader>
                                            <TableRow>
                                                <TableHead>
                                                    Student ID
                                                </TableHead>
                                                <TableHead>Name</TableHead>
                                                <TableHead>Subjects</TableHead>
                                                <TableHead className="text-center">
                                                    Grand Total
                                                </TableHead>
                                                <TableHead className="text-center">
                                                    Avg
                                                </TableHead>
                                                <TableHead className="text-center">
                                                    Grade
                                                </TableHead>
                                                <TableHead className="text-center">
                                                    Status
                                                </TableHead>
                                                <TableHead className="text-right">
                                                    Detail
                                                </TableHead>
                                            </TableRow>
                                        </TableHeader>
                                        <TableBody>
                                            {studentRows.map((row) => (
                                                <TableRow key={row.id}>
                                                    <TableCell className="font-mono text-xs">
                                                        {
                                                            row.student
                                                                .student_code
                                                        }
                                                    </TableCell>
                                                    <TableCell>
                                                        {row.student.name}
                                                    </TableCell>
                                                    <TableCell className="text-xs">
                                                        {row.subject_results
                                                            .map(
                                                                (s) =>
                                                                    `${s.subject_code}: ${s.total} (${s.grade})`,
                                                            )
                                                            .join(' | ')}
                                                    </TableCell>
                                                    <TableCell className="text-center font-mono">
                                                        {row.grand_total}
                                                    </TableCell>
                                                    <TableCell className="text-center font-mono">
                                                        {row.average}
                                                    </TableCell>
                                                    <TableCell className="text-center font-semibold">
                                                        {row.grade}
                                                    </TableCell>
                                                    <TableCell className="text-center">
                                                        <Badge
                                                            variant={
                                                                row.status_code ===
                                                                'PASS'
                                                                    ? 'default'
                                                                    : 'destructive'
                                                            }
                                                        >
                                                            {row.status_code}
                                                        </Badge>
                                                    </TableCell>
                                                    <TableCell className="text-right">
                                                        <Button
                                                            asChild
                                                            size="sm"
                                                            variant="ghost"
                                                        >
                                                            <Link
                                                                href={studentResultRoute(
                                                                    [
                                                                        activeRun.id,
                                                                        row.student_id,
                                                                    ],
                                                                )}
                                                            >
                                                                View
                                                            </Link>
                                                        </Button>
                                                    </TableCell>
                                                </TableRow>
                                            ))}
                                        </TableBody>
                                    </Table>
                                </TabsContent>

                                <TabsContent value="fail" className="pt-4">
                                    <Table>
                                        <TableHeader>
                                            <TableRow>
                                                <TableHead>
                                                    Student ID
                                                </TableHead>
                                                <TableHead>Name</TableHead>
                                                <TableHead>Total</TableHead>
                                                <TableHead>Reasons</TableHead>
                                            </TableRow>
                                        </TableHeader>
                                        <TableBody>
                                            {failRows.map((f) => (
                                                <TableRow key={f.id}>
                                                    <TableCell className="font-mono text-xs">
                                                        {f.student.student_code}
                                                    </TableCell>
                                                    <TableCell>
                                                        {f.student.name}
                                                    </TableCell>
                                                    <TableCell>
                                                        {f.grand_total}
                                                    </TableCell>
                                                    <TableCell className="text-xs text-destructive">
                                                        {(f.reasons ?? []).join(
                                                            '; ',
                                                        )}
                                                    </TableCell>
                                                </TableRow>
                                            ))}
                                        </TableBody>
                                    </Table>
                                </TabsContent>

                                <TabsContent value="ena" className="pt-4">
                                    <Table>
                                        <TableHeader>
                                            <TableRow>
                                                <TableHead>
                                                    Student ID
                                                </TableHead>
                                                <TableHead>Name</TableHead>
                                                <TableHead>Notes</TableHead>
                                            </TableRow>
                                        </TableHeader>
                                        <TableBody>
                                            {enaRows.map((e) => (
                                                <TableRow key={e.id}>
                                                    <TableCell className="font-mono text-xs">
                                                        {e.student.student_code}
                                                    </TableCell>
                                                    <TableCell>
                                                        {e.student.name}
                                                    </TableCell>
                                                    <TableCell className="text-xs">
                                                        {(e.reasons ?? []).join(
                                                            '; ',
                                                        ) ||
                                                            'Exam Not Attended'}
                                                    </TableCell>
                                                </TableRow>
                                            ))}
                                        </TableBody>
                                    </Table>
                                </TabsContent>

                                <TabsContent value="snapshots" className="pt-4">
                                    <Table>
                                        <TableHeader>
                                            <TableRow>
                                                <TableHead>Version</TableHead>
                                                <TableHead>Scope</TableHead>
                                                <TableHead>Published</TableHead>
                                                <TableHead>Reason</TableHead>
                                                <TableHead className="text-right">
                                                    Exports
                                                </TableHead>
                                            </TableRow>
                                        </TableHeader>
                                        <TableBody>
                                            {snapshots.map((snap) => (
                                                <TableRow key={snap.id}>
                                                    <TableCell>
                                                        <Badge
                                                            variant={
                                                                snap.is_current
                                                                    ? 'default'
                                                                    : 'secondary'
                                                            }
                                                        >
                                                            v{snap.version}{' '}
                                                            {snap.is_current
                                                                ? '(Current)'
                                                                : ''}
                                                        </Badge>
                                                    </TableCell>
                                                    <TableCell>
                                                        {snap.batch.label} •{' '}
                                                        {snap.semester.name} (
                                                        {snap.assessment_type})
                                                    </TableCell>
                                                    <TableCell className="text-xs">
                                                        {snap.published_at}
                                                    </TableCell>
                                                    <TableCell className="text-xs text-muted-foreground">
                                                        {snap.republish_reason ??
                                                            'Initial publish'}
                                                    </TableCell>
                                                    <TableCell className="space-x-2 text-right">
                                                        <Button
                                                            asChild
                                                            size="sm"
                                                            variant="outline"
                                                        >
                                                            <a
                                                                href={snapshotXlsxRoute.url(
                                                                    snap.id,
                                                                )}
                                                            >
                                                                XLSX
                                                            </a>
                                                        </Button>
                                                        <Button
                                                            asChild
                                                            size="sm"
                                                            variant="outline"
                                                        >
                                                            <a
                                                                href={snapshotPdfRoute.url(
                                                                    snap.id,
                                                                )}
                                                            >
                                                                PDF
                                                            </a>
                                                        </Button>
                                                    </TableCell>
                                                </TableRow>
                                            ))}
                                        </TableBody>
                                    </Table>
                                </TabsContent>
                            </Tabs>
                        </CardContent>
                    </Card>
                )}

                <Dialog open={publishDialog} onOpenChange={setPublishDialog}>
                    <DialogContent>
                        <DialogHeader>
                            <DialogTitle>
                                {existingCurrentSnapshot
                                    ? 'Republish Frozen Snapshot'
                                    : 'Publish Official Result Snapshot'}
                            </DialogTitle>
                            <DialogDescription>
                                Publishing freezes scheme definitions, inputs,
                                and outputs permanently.
                                {existingCurrentSnapshot &&
                                    ' Superseding the existing published version requires a reason.'}
                            </DialogDescription>
                        </DialogHeader>
                        <form onSubmit={submitPublish} className="space-y-4">
                            <div className="space-y-1">
                                <Label htmlFor="repub-reason">
                                    {existingCurrentSnapshot
                                        ? 'Republish Reason (Required)'
                                        : 'Publication Note (Optional)'}
                                </Label>
                                <Textarea
                                    id="repub-reason"
                                    value={publishForm.data.republish_reason}
                                    onChange={(e) =>
                                        publishForm.setData(
                                            'republish_reason',
                                            e.target.value,
                                        )
                                    }
                                    required={Boolean(existingCurrentSnapshot)}
                                />
                            </div>
                            <DialogFooter>
                                <Button
                                    type="submit"
                                    disabled={publishForm.processing}
                                >
                                    Confirm Publish
                                </Button>
                            </DialogFooter>
                        </form>
                    </DialogContent>
                </Dialog>
            </div>
        </>
    );
}

ResultsIndex.layout = {
    breadcrumbs: [{ title: 'Semester Results', href: resultsIndex() }],
};
