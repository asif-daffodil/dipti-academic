import { Head, Link, router } from '@inertiajs/react';
import {
    AlertTriangle,
    ArrowLeft,
    CheckCircle2,
    Download,
    FileSpreadsheet,
    Upload,
} from 'lucide-react';
import { useState } from 'react';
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
import { index as attendanceIndex } from '@/routes/attendance';
import {
    commit as commitImportRoute,
    demo as downloadDemoRoute,
    preview as previewImportRoute,
} from '@/routes/attendance-imports';

type AttendancePreview = {
    sheets_scanned: string[];
    available_sheets: string[];
    skipped_sheets: Array<{ sheet: string; reason: string }>;
    selected_sheet: string | null;
    credit_mode: string;
    component_max: number;
    metadata: {
        teacher_name: string | null;
        course: string | null;
        subject: string | null;
        batch: string | null;
        shift: string | null;
        schedule: string | null;
        duration_minutes: number;
        start_date: string | null;
    } | null;
    derived_counters: {
        total: number;
        active: number;
        completed: number;
        bt: number;
        bt_to: number;
        bt_from: number;
        dout: number;
    };
    reconciliation: {
        students_in_file: number;
        matched_students: number;
        unmatched_students: Array<{
            sheet: string;
            row_number: number;
            student_code: string;
            name: string;
        }>;
        missing_from_file: Array<{
            enrollment_id: number;
            student_code: string;
            student_name: string;
        }>;
        sessions_detected: number;
        held_credit_total: number;
        records_detected: number;
        locked_months_count: number;
        mismatches_count: number;
        counter_mismatches: Array<{
            sheet: string;
            metric: string;
            sheet_value: number;
            derived_value: number;
        }>;
        invalid_cells: Array<{
            sheet: string;
            row_number: number;
            student_code: string;
            session_number: number;
            value: string;
            message: string;
        }>;
        duplicate_students: Array<{
            sheet: string;
            row_number: number;
            student_code: string;
        }>;
        warnings: Array<{ sheet: string; row_number: number; message: string }>;
    };
    sessions_preview: Array<{
        session_number: number;
        session_date: string;
        date_inferred: boolean;
        session_credit: number;
        duration_minutes: number;
        present_count: number;
        absent_count: number;
        already_exists: boolean;
        month_locked: boolean;
    }>;
    students_preview: Array<{
        row_number: number;
        student_code: string;
        name: string;
        matched: boolean;
        enrollment_id: number | null;
        enrollment_status: string | null;
        attended_credit: number;
        held_credit: number;
        projected_mark: number;
    }>;
};

export default function AttendanceImport({
    offerings,
    preview,
}: {
    offerings: Array<{ id: number; label: string }>;
    preview: AttendancePreview | null;
}) {
    const [file, setFile] = useState<File | null>(null);
    const [offeringId, setOfferingId] = useState<string>(
        offerings[0] ? String(offerings[0].id) : '',
    );
    const [creditMode, setCreditMode] = useState<string>(
        preview?.credit_mode ?? 'cell_value',
    );
    const [sheetName, setSheetName] = useState<string>(
        preview?.selected_sheet ?? 'auto',
    );
    const [submitting, setSubmitting] = useState(false);

    const buildFormData = (
        overrideMode?: string,
        overrideSheet?: string,
    ): FormData => {
        const fd = new FormData();
        if (file) {
            fd.append('file', file);
        }
        fd.append('offering_id', offeringId);
        fd.append('credit_mode', overrideMode ?? creditMode);
        const effSheet = overrideSheet ?? sheetName;
        if (effSheet !== 'auto' && effSheet !== '') {
            fd.append('sheet_name', effSheet);
        }

        return fd;
    };

    const runPreview = (
        e?: React.FormEvent,
        nextMode?: string,
        nextSheet?: string,
    ) => {
        e?.preventDefault();
        if (!file || !offeringId) {
            return;
        }
        setSubmitting(true);
        router.post(
            previewImportRoute.url(),
            buildFormData(nextMode, nextSheet),
            {
                forceFormData: true,
                preserveState: true,
                onFinish: () => setSubmitting(false),
            },
        );
    };

    const runCommit = () => {
        if (!file || !offeringId) {
            return;
        }
        setSubmitting(true);
        router.post(commitImportRoute.url(), buildFormData(), {
            forceFormData: true,
            onFinish: () => setSubmitting(false),
        });
    };

    return (
        <>
            <Head title="Attendance XLSX Importer" />
            <div className="flex flex-1 flex-col gap-6 p-4 md:p-6">
                <div className="flex flex-wrap items-center justify-between gap-4">
                    <div>
                        <Button
                            asChild
                            variant="ghost"
                            size="sm"
                            className="mb-1 px-0"
                        >
                            <Link href={attendanceIndex()}>
                                <ArrowLeft className="mr-1.5 h-4 w-4" />
                                Back to Attendance
                            </Link>
                        </Button>
                        <h1 className="text-2xl font-semibold">
                            Attendance Workbook Importer
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            Detects headers, date rows, and attendance grids
                            while ignoring summary columns and skipping Follow
                            Up sheets.
                        </p>
                    </div>
                    <Button asChild variant="outline" size="sm">
                        <a
                            href={downloadDemoRoute.url({
                                query: {
                                    ...(offeringId
                                        ? { offering_id: offeringId }
                                        : {}),
                                    credit_mode: creditMode,
                                },
                            })}
                        >
                            <Download className="mr-1.5 h-4 w-4" />
                            Download Demo Attendance XLSX
                        </a>
                    </Button>
                </div>

                <Card>
                    <CardHeader>
                        <CardTitle>Upload &amp; Credit Mapping</CardTitle>
                        <CardDescription>
                            Choose the target offering, upload an attendance
                            workbook (.xlsx), configure per-class credit
                            mapping, and run dry-run reconciliation before
                            committing.
                        </CardDescription>
                    </CardHeader>
                    <CardContent>
                        <form
                            onSubmit={(e) => runPreview(e)}
                            className="grid gap-4 md:grid-cols-4"
                        >
                            <div className="space-y-1.5">
                                <Label htmlFor="att-offering">
                                    Target Class
                                </Label>
                                <Select
                                    value={offeringId}
                                    onValueChange={setOfferingId}
                                >
                                    <SelectTrigger id="att-offering">
                                        <SelectValue placeholder="Select class" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {offerings.map((o) => (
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

                            <div className="space-y-1.5">
                                <Label htmlFor="att-credit-mode">
                                    Per-Class Credit Mapping
                                </Label>
                                <Select
                                    value={creditMode}
                                    onValueChange={(val) => {
                                        setCreditMode(val);
                                        if (file && preview) {
                                            runPreview(
                                                undefined,
                                                val,
                                                sheetName,
                                            );
                                        }
                                    }}
                                >
                                    <SelectTrigger id="att-credit-mode">
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="cell_value">
                                            Use Cell Credit (0 absent, 1 or 2
                                            present, fractional)
                                        </SelectItem>
                                        <SelectItem value="fixed_1">
                                            Map Present = 1 Credit / Absent = 0
                                        </SelectItem>
                                        <SelectItem value="fixed_2">
                                            Map Present = 2 Credits / Absent = 0
                                        </SelectItem>
                                    </SelectContent>
                                </Select>
                            </div>

                            <div className="space-y-1.5">
                                <Label htmlFor="att-file">
                                    Workbook (.xlsx)
                                </Label>
                                <Input
                                    id="att-file"
                                    type="file"
                                    accept=".xlsx"
                                    onChange={(e) => {
                                        setFile(e.target.files?.[0] ?? null);
                                        setSheetName('auto');
                                    }}
                                />
                            </div>

                            <div className="flex items-end gap-2">
                                <Button
                                    type="submit"
                                    variant="secondary"
                                    disabled={
                                        !file || !offeringId || submitting
                                    }
                                >
                                    <FileSpreadsheet className="mr-1.5 h-4 w-4" />
                                    Dry-Run Preview
                                </Button>
                                {preview &&
                                    preview.reconciliation.sessions_detected >
                                        0 && (
                                        <Button
                                            type="button"
                                            disabled={
                                                submitting ||
                                                preview.reconciliation
                                                    .invalid_cells.length > 0
                                            }
                                            onClick={runCommit}
                                        >
                                            <Upload className="mr-1.5 h-4 w-4" />
                                            Commit Import
                                        </Button>
                                    )}
                            </div>
                        </form>

                        {preview && preview.available_sheets.length > 1 && (
                            <div className="mt-4 flex flex-wrap items-center gap-3 border-t pt-4">
                                <Label className="text-xs font-medium">
                                    Worksheet to Import:
                                </Label>
                                <Select
                                    value={sheetName}
                                    onValueChange={(val) => {
                                        setSheetName(val);
                                        if (file) {
                                            runPreview(
                                                undefined,
                                                creditMode,
                                                val,
                                            );
                                        }
                                    }}
                                >
                                    <SelectTrigger className="w-72">
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {preview.available_sheets.map((s) => (
                                            <SelectItem key={s} value={s}>
                                                {s}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                                <span className="text-xs text-muted-foreground">
                                    {preview.skipped_sheets.length} Follow Up
                                    sheet(s) skipped automatically.
                                </span>
                            </div>
                        )}
                    </CardContent>
                </Card>

                {preview && (
                    <div className="space-y-4">
                        {preview.skipped_sheets.length > 0 && (
                            <Alert>
                                <AlertDescription className="text-xs">
                                    Skipped {preview.skipped_sheets.length}{' '}
                                    Follow Up sheet(s):{' '}
                                    {preview.skipped_sheets
                                        .map((s) => s.sheet)
                                        .join(', ')}
                                </AlertDescription>
                            </Alert>
                        )}

                        <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-5">
                            <Card>
                                <CardHeader className="pb-2">
                                    <CardDescription>
                                        Matched Students
                                    </CardDescription>
                                    <CardTitle className="text-2xl">
                                        {
                                            preview.reconciliation
                                                .matched_students
                                        }{' '}
                                        /{' '}
                                        {
                                            preview.reconciliation
                                                .students_in_file
                                        }
                                    </CardTitle>
                                </CardHeader>
                            </Card>
                            <Card>
                                <CardHeader className="pb-2">
                                    <CardDescription>
                                        Sessions Detected
                                    </CardDescription>
                                    <CardTitle className="text-2xl">
                                        {
                                            preview.reconciliation
                                                .sessions_detected
                                        }
                                    </CardTitle>
                                </CardHeader>
                            </Card>
                            <Card>
                                <CardHeader className="pb-2">
                                    <CardDescription>
                                        Total Held Credit
                                    </CardDescription>
                                    <CardTitle className="text-2xl">
                                        {
                                            preview.reconciliation
                                                .held_credit_total
                                        }
                                    </CardTitle>
                                </CardHeader>
                            </Card>
                            <Card>
                                <CardHeader className="pb-2">
                                    <CardDescription>
                                        Derived Counters
                                    </CardDescription>
                                    <CardTitle className="text-base">
                                        Total {preview.derived_counters.total} •
                                        BT {preview.derived_counters.bt} • Dout{' '}
                                        {preview.derived_counters.dout}
                                    </CardTitle>
                                </CardHeader>
                            </Card>
                            <Card>
                                <CardHeader className="pb-2">
                                    <CardDescription>
                                        Mismatches
                                    </CardDescription>
                                    <CardTitle className="flex items-center gap-2 text-2xl">
                                        {
                                            preview.reconciliation
                                                .mismatches_count
                                        }
                                        {preview.reconciliation
                                            .mismatches_count === 0 ? (
                                            <CheckCircle2 className="h-5 w-5 text-emerald-600" />
                                        ) : (
                                            <AlertTriangle className="h-5 w-5 text-amber-600" />
                                        )}
                                    </CardTitle>
                                </CardHeader>
                            </Card>
                        </div>

                        <Tabs defaultValue="reconciliation">
                            <TabsList>
                                <TabsTrigger value="reconciliation">
                                    Reconciliation Report (
                                    {preview.reconciliation.mismatches_count})
                                </TabsTrigger>
                                <TabsTrigger value="sessions">
                                    Sessions ({preview.sessions_preview.length})
                                </TabsTrigger>
                                <TabsTrigger value="students">
                                    Students &amp; Marks Preview (
                                    {preview.students_preview.length})
                                </TabsTrigger>
                            </TabsList>

                            <TabsContent
                                value="reconciliation"
                                className="space-y-4"
                            >
                                <Card>
                                    <CardHeader>
                                        <CardTitle>
                                            Reconciliation Details
                                        </CardTitle>
                                        <CardDescription>
                                            Sheet:{' '}
                                            {preview.selected_sheet ?? '—'} •
                                            Subject:{' '}
                                            {preview.metadata?.subject ?? '—'} •
                                            Batch:{' '}
                                            {preview.metadata?.batch ?? '—'} •
                                            Shift:{' '}
                                            {preview.metadata?.shift ?? '—'}
                                        </CardDescription>
                                    </CardHeader>
                                    <CardContent className="space-y-4">
                                        {preview.reconciliation.invalid_cells
                                            .length > 0 && (
                                            <div>
                                                <h4 className="mb-2 text-sm font-semibold text-destructive">
                                                    Invalid Cell Values (blocks
                                                    commit)
                                                </h4>
                                                <div className="space-y-1 text-xs">
                                                    {preview.reconciliation.invalid_cells.map(
                                                        (err, idx) => (
                                                            <div
                                                                key={idx}
                                                                className="rounded border border-destructive/30 bg-destructive/5 px-2.5 py-1.5"
                                                            >
                                                                Row{' '}
                                                                {err.row_number}{' '}
                                                                (
                                                                {
                                                                    err.student_code
                                                                }
                                                                ), Session #
                                                                {
                                                                    err.session_number
                                                                }
                                                                : {err.message}
                                                            </div>
                                                        ),
                                                    )}
                                                </div>
                                            </div>
                                        )}

                                        {preview.reconciliation
                                            .unmatched_students.length > 0 && (
                                            <div>
                                                <h4 className="mb-2 text-sm font-semibold text-amber-700 dark:text-amber-400">
                                                    Students in File Missing
                                                    from Class Roster (
                                                    {
                                                        preview.reconciliation
                                                            .unmatched_students
                                                            .length
                                                    }
                                                    )
                                                </h4>
                                                <div className="flex flex-wrap gap-1.5">
                                                    {preview.reconciliation.unmatched_students.map(
                                                        (u, idx) => (
                                                            <Badge
                                                                key={idx}
                                                                variant="outline"
                                                            >
                                                                Row{' '}
                                                                {u.row_number}:{' '}
                                                                {u.student_code}{' '}
                                                                ({u.name})
                                                            </Badge>
                                                        ),
                                                    )}
                                                </div>
                                            </div>
                                        )}

                                        {preview.reconciliation
                                            .missing_from_file.length > 0 && (
                                            <div>
                                                <h4 className="mb-2 text-sm font-semibold">
                                                    Class Roster Students
                                                    Missing from File (
                                                    {
                                                        preview.reconciliation
                                                            .missing_from_file
                                                            .length
                                                    }
                                                    )
                                                </h4>
                                                <div className="flex flex-wrap gap-1.5">
                                                    {preview.reconciliation.missing_from_file.map(
                                                        (m) => (
                                                            <Badge
                                                                key={
                                                                    m.enrollment_id
                                                                }
                                                                variant="secondary"
                                                            >
                                                                {m.student_code}{' '}
                                                                —{' '}
                                                                {m.student_name}
                                                            </Badge>
                                                        ),
                                                    )}
                                                </div>
                                            </div>
                                        )}

                                        {preview.reconciliation
                                            .counter_mismatches.length > 0 && (
                                            <div>
                                                <h4 className="mb-2 text-sm font-semibold">
                                                    Header Status Counter
                                                    Mismatches
                                                </h4>
                                                <div className="space-y-1 text-xs">
                                                    {preview.reconciliation.counter_mismatches.map(
                                                        (cm, idx) => (
                                                            <div
                                                                key={idx}
                                                                className="rounded border px-2.5 py-1.5"
                                                            >
                                                                {cm.metric}:
                                                                sheet reported{' '}
                                                                <strong>
                                                                    {
                                                                        cm.sheet_value
                                                                    }
                                                                </strong>
                                                                , offering
                                                                roster derived{' '}
                                                                <strong>
                                                                    {
                                                                        cm.derived_value
                                                                    }
                                                                </strong>
                                                            </div>
                                                        ),
                                                    )}
                                                </div>
                                            </div>
                                        )}

                                        {preview.reconciliation.warnings
                                            .length > 0 && (
                                            <div>
                                                <h4 className="mb-2 text-sm font-semibold">
                                                    Parser Notes &amp; Warnings
                                                </h4>
                                                <ul className="list-disc space-y-1 pl-5 text-xs text-muted-foreground">
                                                    {preview.reconciliation.warnings.map(
                                                        (w, idx) => (
                                                            <li key={idx}>
                                                                [{w.sheet} row{' '}
                                                                {w.row_number}]{' '}
                                                                {w.message}
                                                            </li>
                                                        ),
                                                    )}
                                                </ul>
                                            </div>
                                        )}

                                        {preview.reconciliation
                                            .mismatches_count === 0 &&
                                            preview.reconciliation.warnings
                                                .length === 0 && (
                                                <p className="text-sm text-emerald-700 dark:text-emerald-400">
                                                    Clean reconciliation: all
                                                    student IDs, session
                                                    columns, and counters match
                                                    with zero discrepancies.
                                                </p>
                                            )}
                                    </CardContent>
                                </Card>
                            </TabsContent>

                            <TabsContent value="sessions">
                                <Card>
                                    <CardContent className="pt-4">
                                        <Table>
                                            <TableHeader>
                                                <TableRow>
                                                    <TableHead>#</TableHead>
                                                    <TableHead>Date</TableHead>
                                                    <TableHead>
                                                        Credit
                                                    </TableHead>
                                                    <TableHead>
                                                        Duration
                                                    </TableHead>
                                                    <TableHead>
                                                        Present
                                                    </TableHead>
                                                    <TableHead>
                                                        Absent
                                                    </TableHead>
                                                    <TableHead>
                                                        Status
                                                    </TableHead>
                                                </TableRow>
                                            </TableHeader>
                                            <TableBody>
                                                {preview.sessions_preview.map(
                                                    (s) => (
                                                        <TableRow
                                                            key={
                                                                s.session_number
                                                            }
                                                        >
                                                            <TableCell>
                                                                #
                                                                {
                                                                    s.session_number
                                                                }
                                                            </TableCell>
                                                            <TableCell>
                                                                {s.session_date}
                                                                {s.date_inferred && (
                                                                    <span className="ml-1 text-xs text-muted-foreground">
                                                                        (inferred)
                                                                    </span>
                                                                )}
                                                            </TableCell>
                                                            <TableCell>
                                                                {
                                                                    s.session_credit
                                                                }
                                                            </TableCell>
                                                            <TableCell>
                                                                {
                                                                    s.duration_minutes
                                                                }
                                                                m
                                                            </TableCell>
                                                            <TableCell>
                                                                {
                                                                    s.present_count
                                                                }
                                                            </TableCell>
                                                            <TableCell>
                                                                {s.absent_count}
                                                            </TableCell>
                                                            <TableCell>
                                                                {s.month_locked ? (
                                                                    <Badge variant="destructive">
                                                                        Month
                                                                        Locked
                                                                    </Badge>
                                                                ) : s.already_exists ? (
                                                                    <Badge variant="secondary">
                                                                        Updates
                                                                        Existing
                                                                    </Badge>
                                                                ) : (
                                                                    <Badge variant="outline">
                                                                        New
                                                                        Session
                                                                    </Badge>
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

                            <TabsContent value="students">
                                <Card>
                                    <CardContent className="pt-4">
                                        <Table>
                                            <TableHeader>
                                                <TableRow>
                                                    <TableHead>Row</TableHead>
                                                    <TableHead>
                                                        Student ID
                                                    </TableHead>
                                                    <TableHead>Name</TableHead>
                                                    <TableHead>Match</TableHead>
                                                    <TableHead>
                                                        Attended / Held
                                                    </TableHead>
                                                    <TableHead>
                                                        Projected Mark (/
                                                        {preview.component_max})
                                                    </TableHead>
                                                </TableRow>
                                            </TableHeader>
                                            <TableBody>
                                                {preview.students_preview.map(
                                                    (st) => (
                                                        <TableRow
                                                            key={
                                                                st.student_code
                                                            }
                                                        >
                                                            <TableCell>
                                                                {st.row_number}
                                                            </TableCell>
                                                            <TableCell className="font-mono text-xs">
                                                                {
                                                                    st.student_code
                                                                }
                                                            </TableCell>
                                                            <TableCell>
                                                                {st.name}
                                                            </TableCell>
                                                            <TableCell>
                                                                {st.matched ? (
                                                                    <Badge variant="secondary">
                                                                        Matched
                                                                        (
                                                                        {
                                                                            st.enrollment_status
                                                                        }
                                                                        )
                                                                    </Badge>
                                                                ) : (
                                                                    <Badge variant="destructive">
                                                                        Unmatched
                                                                    </Badge>
                                                                )}
                                                            </TableCell>
                                                            <TableCell>
                                                                {
                                                                    st.attended_credit
                                                                }{' '}
                                                                /{' '}
                                                                {st.held_credit}
                                                            </TableCell>
                                                            <TableCell className="font-medium">
                                                                {
                                                                    st.projected_mark
                                                                }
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
                )}
            </div>
        </>
    );
}
