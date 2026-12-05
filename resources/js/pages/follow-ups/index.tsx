import { Head, Link, router } from '@inertiajs/react';
import { FileSpreadsheet, PhoneCall, Plus, Search, Upload } from 'lucide-react';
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
import { Textarea } from '@/components/ui/textarea';
import {
    index as followUpsIndex,
    show as followUpShow,
    store as storeFollowUpRoute,
} from '@/routes/follow-ups';
import {
    commit as commitFollowUpImportRoute,
    preview as previewFollowUpImportRoute,
} from '@/routes/follow-ups/import';

type CaseRow = {
    id: number;
    status: string;
    trigger_type: string;
    absent_count: number;
    last_absent_date: string | null;
    next_action_date: string | null;
    summary_note: string | null;
    auto_closed: boolean;
    opened_at: string;
    student: {
        id: number;
        student_code: string;
        name: string;
        phone: string | null;
    };
    offering: {
        id: number;
        subject?: { name: string };
    } | null;
    assignee: { id: number; name: string } | null;
    logs: Array<{ id: number; outcome_code: string | null; remarks: string }>;
};

type ImportPreview = {
    sheets_scanned: string[];
    follow_up_sheets: string[];
    skipped_sheets: Array<{ sheet: string; reason: string }>;
    matched_count: number;
    unmatched_count: number;
    logs_detected: number;
    matched_entries: Array<{
        sheet: string;
        row_number: number;
        student_code: string;
        student_name: string;
        logs: Array<{
            logged_at: string | null;
            outcome_code: string;
            remarks: string;
        }>;
    }>;
    unmatched_entries: Array<{
        sheet: string;
        row_number: number;
        student_code: string;
        student_name: string;
        logs_count: number;
    }>;
};

export default function FollowUpsIndex({
    filters,
    cases,
    importPreview,
    students,
    offerings,
    assignees,
    statusOptions,
    canManage,
}: {
    filters: {
        search: string;
        status: string;
        assigned_to: number | null;
    };
    cases: {
        data: CaseRow[];
        total: number;
    };
    importPreview: ImportPreview | null;
    students: Array<{
        id: number;
        student_code: string;
        name: string;
        phone: string | null;
    }>;
    offerings: Array<{ id: number; label: string }>;
    assignees: Array<{ id: number; name: string }>;
    statusOptions: Array<{ value: string; label: string }>;
    canManage: boolean;
}) {
    const [search, setSearch] = useState(filters.search);
    const [statusFilter, setStatusFilter] = useState(filters.status || 'all');

    const [createOpen, setCreateOpen] = useState(false);
    const [studentId, setStudentId] = useState(
        students[0] ? String(students[0].id) : '',
    );
    const [offeringId, setOfferingId] = useState('none');
    const [assigneeId, setAssigneeId] = useState('none');
    const [nextActionDate, setNextActionDate] = useState(
        new Date().toISOString().slice(0, 10),
    );
    const [summaryNote, setSummaryNote] = useState('');

    const [importOpen, setImportOpen] = useState(importPreview !== null);
    const [importFile, setImportFile] = useState<File | null>(null);
    const [importOfferingId, setImportOfferingId] = useState('none');
    const [importing, setImporting] = useState(false);

    const runFilter = (e: React.FormEvent) => {
        e.preventDefault();
        router.get(
            followUpsIndex.url({
                query: {
                    search: search || undefined,
                    status: statusFilter !== 'all' ? statusFilter : undefined,
                },
            }),
        );
    };

    const handleCreateCase = (e: React.FormEvent) => {
        e.preventDefault();
        router.post(
            storeFollowUpRoute.url(),
            {
                student_id: Number(studentId),
                offering_id: offeringId !== 'none' ? Number(offeringId) : null,
                assigned_to: assigneeId !== 'none' ? Number(assigneeId) : null,
                next_action_date: nextActionDate || null,
                summary_note: summaryNote || null,
            },
            {
                onSuccess: () => {
                    setCreateOpen(false);
                    setSummaryNote('');
                },
            },
        );
    };

    const runImportAction = (commit: boolean) => {
        if (!importFile) {
            return;
        }
        const fd = new FormData();
        fd.append('file', importFile);
        if (importOfferingId !== 'none') {
            fd.append('offering_id', importOfferingId);
        }
        setImporting(true);
        router.post(
            commit
                ? commitFollowUpImportRoute.url()
                : previewFollowUpImportRoute.url(),
            fd,
            {
                forceFormData: true,
                preserveState: true,
                onSuccess: () => {
                    if (commit) {
                        setImportOpen(false);
                    }
                },
                onFinish: () => setImporting(false),
            },
        );
    };

    const statusBadge = (status: string, autoClosed: boolean) => {
        if (status === 'resolved') {
            return (
                <Badge variant="secondary">
                    {autoClosed ? 'Resolved (Auto)' : 'Resolved'}
                </Badge>
            );
        }
        if (status === 'drop_out_risk') {
            return <Badge variant="destructive">Drop-Out Risk</Badge>;
        }
        if (status === 'in_progress') {
            return <Badge variant="default">In Progress</Badge>;
        }

        return <Badge variant="outline">Open</Badge>;
    };

    return (
        <>
            <Head title="Absent Student Follow-Up Cases" />
            <div className="flex flex-1 flex-col gap-6 p-4 md:p-6">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <div>
                        <h1 className="text-2xl font-semibold">
                            Student Follow-Up Queue
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            Manage absent student cases, call-log outcome codes
                            (ACS, SAS, CRS, PHR, WAN, DO), Bangla/English notes,
                            and legacy Follow-Up imports.
                        </p>
                    </div>
                    {canManage && (
                        <div className="flex flex-wrap gap-2">
                            <Button
                                variant="outline"
                                size="sm"
                                onClick={() => setImportOpen(true)}
                            >
                                <Upload className="mr-1.5 h-4 w-4" />
                                Import Legacy Follow-Up Sheets
                            </Button>
                            <Button
                                size="sm"
                                onClick={() => setCreateOpen(true)}
                            >
                                <Plus className="mr-1.5 h-4 w-4" />
                                New Follow-Up Case
                            </Button>
                        </div>
                    )}
                </div>

                <Card>
                    <CardContent className="pt-4">
                        <form
                            onSubmit={runFilter}
                            className="flex flex-wrap items-end gap-3"
                        >
                            <div className="min-w-60 flex-1 space-y-1">
                                <Label className="text-xs">
                                    Search Student
                                </Label>
                                <div className="relative">
                                    <Search className="absolute top-2.5 left-2.5 h-4 w-4 text-muted-foreground" />
                                    <Input
                                        className="pl-8"
                                        placeholder="Student ID or name"
                                        value={search}
                                        onChange={(e) =>
                                            setSearch(e.target.value)
                                        }
                                    />
                                </div>
                            </div>
                            <div className="w-48 space-y-1">
                                <Label className="text-xs">Case Status</Label>
                                <Select
                                    value={statusFilter}
                                    onValueChange={setStatusFilter}
                                >
                                    <SelectTrigger>
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="all">
                                            All Statuses
                                        </SelectItem>
                                        {statusOptions.map((opt) => (
                                            <SelectItem
                                                key={opt.value}
                                                value={opt.value}
                                            >
                                                {opt.label}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            </div>
                            <Button type="submit" variant="secondary">
                                Filter
                            </Button>
                        </form>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle>Follow-Up Cases ({cases.total})</CardTitle>
                        <CardDescription>
                            Cases opened automatically from attendance
                            thresholds auto-resolve when students return to
                            class.
                        </CardDescription>
                    </CardHeader>
                    <CardContent>
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Case</TableHead>
                                    <TableHead>Student</TableHead>
                                    <TableHead>Status</TableHead>
                                    <TableHead>Absences</TableHead>
                                    <TableHead>Assignee</TableHead>
                                    <TableHead>Next Action</TableHead>
                                    <TableHead>Logs</TableHead>
                                    <TableHead className="text-right">
                                        Action
                                    </TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {cases.data.length === 0 && (
                                    <TableRow>
                                        <TableCell
                                            colSpan={8}
                                            className="text-center text-muted-foreground"
                                        >
                                            No follow-up cases matched.
                                        </TableCell>
                                    </TableRow>
                                )}
                                {cases.data.map((c) => (
                                    <TableRow key={c.id}>
                                        <TableCell>
                                            <div className="font-medium">
                                                #{c.id}
                                            </div>
                                            <div className="text-xs text-muted-foreground">
                                                {c.trigger_type}
                                            </div>
                                        </TableCell>
                                        <TableCell>
                                            <div className="font-medium">
                                                {c.student.name}
                                            </div>
                                            <div className="font-mono text-xs text-muted-foreground">
                                                {c.student.student_code}{' '}
                                                {c.student.phone
                                                    ? `• ${c.student.phone}`
                                                    : ''}
                                            </div>
                                        </TableCell>
                                        <TableCell>
                                            {statusBadge(
                                                c.status,
                                                c.auto_closed,
                                            )}
                                        </TableCell>
                                        <TableCell>
                                            {c.absent_count}{' '}
                                            {c.last_absent_date
                                                ? `(last ${c.last_absent_date.slice(0, 10)})`
                                                : ''}
                                        </TableCell>
                                        <TableCell>
                                            {c.assignee?.name ?? 'Unassigned'}
                                        </TableCell>
                                        <TableCell>
                                            {c.next_action_date?.slice(0, 10) ??
                                                '—'}
                                        </TableCell>
                                        <TableCell>{c.logs.length}</TableCell>
                                        <TableCell className="text-right">
                                            <Button
                                                asChild
                                                size="sm"
                                                variant="outline"
                                            >
                                                <Link href={followUpShow(c.id)}>
                                                    <PhoneCall className="mr-1.5 h-3.5 w-3.5" />
                                                    Open Case
                                                </Link>
                                            </Button>
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    </CardContent>
                </Card>

                {/* New Case Dialog */}
                <Dialog open={createOpen} onOpenChange={setCreateOpen}>
                    <DialogContent>
                        <DialogHeader>
                            <DialogTitle>Open Follow-Up Case</DialogTitle>
                            <DialogDescription>
                                Create a manual follow-up case for a student.
                            </DialogDescription>
                        </DialogHeader>
                        <form onSubmit={handleCreateCase} className="space-y-3">
                            <div className="space-y-1">
                                <Label>Student</Label>
                                <Select
                                    value={studentId}
                                    onValueChange={setStudentId}
                                >
                                    <SelectTrigger>
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {students.map((s) => (
                                            <SelectItem
                                                key={s.id}
                                                value={String(s.id)}
                                            >
                                                {s.student_code} — {s.name}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            </div>
                            <div className="grid grid-cols-2 gap-3">
                                <div className="space-y-1">
                                    <Label>Assignee</Label>
                                    <Select
                                        value={assigneeId}
                                        onValueChange={setAssigneeId}
                                    >
                                        <SelectTrigger>
                                            <SelectValue />
                                        </SelectTrigger>
                                        <SelectContent>
                                            <SelectItem value="none">
                                                Self / Unassigned
                                            </SelectItem>
                                            {assignees.map((a) => (
                                                <SelectItem
                                                    key={a.id}
                                                    value={String(a.id)}
                                                >
                                                    {a.name}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                </div>
                                <div className="space-y-1">
                                    <Label>Next Action Date</Label>
                                    <Input
                                        type="date"
                                        value={nextActionDate}
                                        onChange={(e) =>
                                            setNextActionDate(e.target.value)
                                        }
                                    />
                                </div>
                            </div>
                            <div className="space-y-1">
                                <Label>Offering (Optional)</Label>
                                <Select
                                    value={offeringId}
                                    onValueChange={setOfferingId}
                                >
                                    <SelectTrigger>
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="none">
                                            None
                                        </SelectItem>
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
                            <div className="space-y-1">
                                <Label>
                                    Summary / Reason (Bangla / English)
                                </Label>
                                <Textarea
                                    rows={2}
                                    value={summaryNote}
                                    onChange={(e) =>
                                        setSummaryNote(e.target.value)
                                    }
                                />
                            </div>
                            <DialogFooter>
                                <Button type="submit">Create Case</Button>
                            </DialogFooter>
                        </form>
                    </DialogContent>
                </Dialog>

                {/* Legacy Follow Up Sheets Import Dialog */}
                <Dialog open={importOpen} onOpenChange={setImportOpen}>
                    <DialogContent className="max-w-3xl">
                        <DialogHeader>
                            <DialogTitle>
                                Import Legacy &lsquo;Follow Up ...&rsquo; Sheets
                            </DialogTitle>
                            <DialogDescription>
                                Parses dated remark columns across Follow Up
                                worksheets into historical case logs with
                                ACS/SAS/CRS/PHR/WAN/DO outcome codes.
                            </DialogDescription>
                        </DialogHeader>
                        <div className="space-y-4">
                            <div className="grid gap-3 sm:grid-cols-2">
                                <div className="space-y-1">
                                    <Label>Workbook (.xlsx)</Label>
                                    <Input
                                        type="file"
                                        accept=".xlsx"
                                        onChange={(e) =>
                                            setImportFile(
                                                e.target.files?.[0] ?? null,
                                            )
                                        }
                                    />
                                </div>
                                <div className="space-y-1">
                                    <Label>Associate Offering (Optional)</Label>
                                    <Select
                                        value={importOfferingId}
                                        onValueChange={setImportOfferingId}
                                    >
                                        <SelectTrigger>
                                            <SelectValue />
                                        </SelectTrigger>
                                        <SelectContent>
                                            <SelectItem value="none">
                                                None
                                            </SelectItem>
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
                            </div>

                            {importPreview && (
                                <Alert>
                                    <AlertDescription className="space-y-2 text-xs">
                                        <div>
                                            Matched students:{' '}
                                            <strong>
                                                {importPreview.matched_count}
                                            </strong>{' '}
                                            • Historical logs detected:{' '}
                                            <strong>
                                                {importPreview.logs_detected}
                                            </strong>{' '}
                                            • Unmatched students:{' '}
                                            <strong>
                                                {importPreview.unmatched_count}
                                            </strong>
                                        </div>
                                        {importPreview.skipped_sheets.length >
                                            0 && (
                                            <div className="text-muted-foreground">
                                                Skipped stubs/clones:{' '}
                                                {importPreview.skipped_sheets
                                                    .map((s) => s.sheet)
                                                    .join(', ')}
                                            </div>
                                        )}
                                    </AlertDescription>
                                </Alert>
                            )}
                        </div>
                        <DialogFooter className="gap-2">
                            <Button
                                type="button"
                                variant="outline"
                                disabled={!importFile || importing}
                                onClick={() => runImportAction(false)}
                            >
                                <FileSpreadsheet className="mr-1.5 h-4 w-4" />
                                Dry-Run Preview
                            </Button>
                            <Button
                                type="button"
                                disabled={!importFile || importing}
                                onClick={() => runImportAction(true)}
                            >
                                <Upload className="mr-1.5 h-4 w-4" />
                                Commit Historical Logs
                            </Button>
                        </DialogFooter>
                    </DialogContent>
                </Dialog>
            </div>
        </>
    );
}
