import { Head, router } from '@inertiajs/react';
import { AlertTriangle, CheckCircle2, FileDown, Upload } from 'lucide-react';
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
import { Checkbox } from '@/components/ui/checkbox';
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
    commit as commitRosterRoute,
    errors as downloadErrorsRoute,
    index as rosterImportsIndex,
    preview as previewRosterRoute,
} from '@/routes/roster-imports';

type RosterPreview = {
    sheets_scanned: string[];
    total_parsed: number;
    valid_count: number;
    error_count: number;
    warning_count: number;
    skipped_rows: number;
    rows: Array<{
        sheet: string;
        row_number: number;
        student_code: string;
        name: string;
        phone: string | null;
        email: string | null;
        program_code: string | null;
        batch_number: number | null;
        status: string;
        existing_student: boolean;
    }>;
    errors: Array<{
        sheet: string;
        row_number: number;
        student_code: string | null;
        field: string;
        message: string;
    }>;
    warnings: Array<{
        sheet: string;
        row_number: number;
        message: string;
    }>;
};

export default function RosterImportsIndex({
    batches,
    programs,
    offerings,
    preview,
}: {
    batches: Array<{ id: number; batch_number: number; label: string }>;
    programs: Array<{ id: number; code: string; name: string }>;
    offerings: Array<{ id: number; label: string }>;
    preview: RosterPreview | null;
}) {
    const [file, setFile] = useState<File | null>(null);
    const [fallbackBatchId, setFallbackBatchId] = useState('none');
    const [fallbackProgramId, setFallbackProgramId] = useState('none');
    const [offeringId, setOfferingId] = useState('none');
    const [updateExisting, setUpdateExisting] = useState(true);
    const [submitting, setSubmitting] = useState(false);

    const buildFormData = (): FormData => {
        const fd = new FormData();
        if (file) {
            fd.append('file', file);
        }
        if (fallbackBatchId !== 'none') {
            fd.append('fallback_batch_id', fallbackBatchId);
        }
        if (fallbackProgramId !== 'none') {
            fd.append('fallback_program_id', fallbackProgramId);
        }
        if (offeringId !== 'none') {
            fd.append('offering_id', offeringId);
        }
        fd.append('update_existing', updateExisting ? '1' : '0');

        return fd;
    };

    const runPreview = (e: React.FormEvent) => {
        e.preventDefault();
        if (!file) {
            return;
        }
        setSubmitting(true);
        router.post(previewRosterRoute.url(), buildFormData(), {
            forceFormData: true,
            preserveState: true,
            onFinish: () => setSubmitting(false),
        });
    };

    const runCommit = () => {
        if (!file) {
            return;
        }
        setSubmitting(true);
        router.post(commitRosterRoute.url(), buildFormData(), {
            forceFormData: true,
            onFinish: () => setSubmitting(false),
        });
    };

    return (
        <>
            <Head title="Roster Import" />
            <div className="flex flex-1 flex-col gap-6 p-4 md:p-6">
                <div>
                    <h1 className="text-2xl font-semibold">
                        XLSX / CSV Roster Import
                    </h1>
                    <p className="text-sm text-muted-foreground">
                        Dry-run preview with automatic ID/Name swap detection,
                        01XXXXXXXXX phone normalization, and duplicate/error
                        reporting.
                    </p>
                </div>

                <Card>
                    <CardHeader>
                        <CardTitle>Upload Roster Workbook or CSV</CardTitle>
                        <CardDescription>
                            Supports multi-sheet XLSX workbooks and UTF-8 CSV
                            files.
                        </CardDescription>
                    </CardHeader>
                    <CardContent>
                        <form onSubmit={runPreview} className="space-y-4">
                            <div className="grid gap-4 md:grid-cols-4">
                                <div className="space-y-1">
                                    <Label htmlFor="roster-file">
                                        Roster File (.xlsx / .csv)
                                    </Label>
                                    <Input
                                        id="roster-file"
                                        type="file"
                                        accept=".xlsx,.csv,.txt"
                                        onChange={(e) =>
                                            setFile(e.target.files?.[0] ?? null)
                                        }
                                        required
                                    />
                                </div>
                                <div className="space-y-1">
                                    <Label>Fallback Batch</Label>
                                    <Select
                                        value={fallbackBatchId}
                                        onValueChange={setFallbackBatchId}
                                    >
                                        <SelectTrigger>
                                            <SelectValue />
                                        </SelectTrigger>
                                        <SelectContent>
                                            <SelectItem value="none">
                                                Detect from Student ID
                                            </SelectItem>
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
                                    <Label>Fallback Program</Label>
                                    <Select
                                        value={fallbackProgramId}
                                        onValueChange={setFallbackProgramId}
                                    >
                                        <SelectTrigger>
                                            <SelectValue />
                                        </SelectTrigger>
                                        <SelectContent>
                                            <SelectItem value="none">
                                                Detect from Student ID
                                            </SelectItem>
                                            {programs.map((p) => (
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
                                    <Label>Attach to Offering (Optional)</Label>
                                    <Select
                                        value={offeringId}
                                        onValueChange={setOfferingId}
                                    >
                                        <SelectTrigger>
                                            <SelectValue />
                                        </SelectTrigger>
                                        <SelectContent>
                                            <SelectItem value="none">
                                                Do not attach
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

                            <div className="flex flex-wrap items-center justify-between gap-4">
                                <label className="flex items-center gap-2 text-sm">
                                    <Checkbox
                                        checked={updateExisting}
                                        onCheckedChange={(c) =>
                                            setUpdateExisting(Boolean(c))
                                        }
                                    />
                                    Update existing student profiles when ID
                                    matches
                                </label>

                                <div className="flex flex-wrap gap-2">
                                    <Button
                                        type="submit"
                                        variant="secondary"
                                        disabled={!file || submitting}
                                    >
                                        <Upload className="mr-2 h-4 w-4" />{' '}
                                        Dry-Run Preview
                                    </Button>
                                    {preview && preview.valid_count > 0 && (
                                        <Button
                                            type="button"
                                            disabled={!file || submitting}
                                            onClick={runCommit}
                                        >
                                            <CheckCircle2 className="mr-2 h-4 w-4" />{' '}
                                            Commit {preview.valid_count} Rows
                                        </Button>
                                    )}
                                </div>
                            </div>
                        </form>
                    </CardContent>
                </Card>

                {preview && (
                    <Card>
                        <CardHeader className="flex flex-row flex-wrap items-center justify-between gap-4">
                            <div>
                                <CardTitle>Dry-Run Analysis Report</CardTitle>
                                <CardDescription>
                                    Sheets: {preview.sheets_scanned.join(', ')}{' '}
                                    • Skipped banners/empty:{' '}
                                    {preview.skipped_rows}
                                </CardDescription>
                            </div>
                            <div className="flex flex-wrap gap-2">
                                <Badge variant="default">
                                    Valid: {preview.valid_count}
                                </Badge>
                                <Badge variant="destructive">
                                    Errors: {preview.error_count}
                                </Badge>
                                <Badge variant="secondary">
                                    Warnings: {preview.warning_count}
                                </Badge>
                                {preview.error_count > 0 && file && (
                                    <form
                                        method="POST"
                                        action={downloadErrorsRoute.url()}
                                        encType="multipart/form-data"
                                    >
                                        <Button
                                            type="button"
                                            size="sm"
                                            variant="outline"
                                            onClick={() => {
                                                const csvLines = [
                                                    'Sheet,Row,Student ID,Field,Message',
                                                    ...preview.errors.map(
                                                        (e) =>
                                                            `"${e.sheet}",${e.row_number},"${e.student_code ?? ''}","${e.field}","${e.message.replace(/"/g, '""')}"`,
                                                    ),
                                                ].join('\n');
                                                const blob = new Blob(
                                                    [csvLines],
                                                    { type: 'text/csv' },
                                                );
                                                const url =
                                                    URL.createObjectURL(blob);
                                                const a =
                                                    document.createElement('a');
                                                a.href = url;
                                                a.download =
                                                    'roster-import-errors.csv';
                                                a.click();
                                                URL.revokeObjectURL(url);
                                            }}
                                        >
                                            <FileDown className="mr-1.5 h-3.5 w-3.5" />
                                            Error CSV
                                        </Button>
                                    </form>
                                )}
                            </div>
                        </CardHeader>
                        <CardContent>
                            <Tabs defaultValue="valid">
                                <TabsList>
                                    <TabsTrigger value="valid">
                                        Valid Rows ({preview.valid_count})
                                    </TabsTrigger>
                                    <TabsTrigger value="errors">
                                        Errors ({preview.error_count})
                                    </TabsTrigger>
                                    <TabsTrigger value="warnings">
                                        Warnings ({preview.warning_count})
                                    </TabsTrigger>
                                </TabsList>

                                <TabsContent value="valid" className="pt-4">
                                    <Table>
                                        <TableHeader>
                                            <TableRow>
                                                <TableHead>Source</TableHead>
                                                <TableHead>ID</TableHead>
                                                <TableHead>Name</TableHead>
                                                <TableHead>Phone</TableHead>
                                                <TableHead>
                                                    Program / Batch
                                                </TableHead>
                                                <TableHead>Status</TableHead>
                                            </TableRow>
                                        </TableHeader>
                                        <TableBody>
                                            {preview.rows.map((r, idx) => (
                                                <TableRow
                                                    key={`${r.student_code}-${idx}`}
                                                >
                                                    <TableCell className="text-xs text-muted-foreground">
                                                        {r.sheet}:{r.row_number}
                                                    </TableCell>
                                                    <TableCell className="font-mono font-medium">
                                                        {r.student_code}
                                                    </TableCell>
                                                    <TableCell>
                                                        {r.name}
                                                    </TableCell>
                                                    <TableCell className="font-mono text-xs">
                                                        {r.phone ?? '-'}
                                                    </TableCell>
                                                    <TableCell>
                                                        {r.program_code ?? '-'}{' '}
                                                        / Batch{' '}
                                                        {r.batch_number ?? '-'}
                                                    </TableCell>
                                                    <TableCell>
                                                        <Badge variant="outline">
                                                            {r.existing_student
                                                                ? 'Update'
                                                                : 'New'}{' '}
                                                            • {r.status}
                                                        </Badge>
                                                    </TableCell>
                                                </TableRow>
                                            ))}
                                        </TableBody>
                                    </Table>
                                </TabsContent>

                                <TabsContent value="errors" className="pt-4">
                                    <Table>
                                        <TableHeader>
                                            <TableRow>
                                                <TableHead>Sheet/Row</TableHead>
                                                <TableHead>ID</TableHead>
                                                <TableHead>Field</TableHead>
                                                <TableHead>Message</TableHead>
                                            </TableRow>
                                        </TableHeader>
                                        <TableBody>
                                            {preview.errors.map((err, i) => (
                                                <TableRow key={i}>
                                                    <TableCell>
                                                        {err.sheet}:
                                                        {err.row_number}
                                                    </TableCell>
                                                    <TableCell className="font-mono">
                                                        {err.student_code ??
                                                            '-'}
                                                    </TableCell>
                                                    <TableCell>
                                                        {err.field}
                                                    </TableCell>
                                                    <TableCell className="text-destructive">
                                                        {err.message}
                                                    </TableCell>
                                                </TableRow>
                                            ))}
                                        </TableBody>
                                    </Table>
                                </TabsContent>

                                <TabsContent value="warnings" className="pt-4">
                                    <div className="space-y-2">
                                        {preview.warnings.map((w, i) => (
                                            <div
                                                key={i}
                                                className="flex items-start gap-2 rounded-md border p-3 text-sm"
                                            >
                                                <AlertTriangle className="mt-0.5 h-4 w-4 shrink-0 text-amber-500" />
                                                <span>
                                                    <strong>
                                                        {w.sheet}:{w.row_number}
                                                    </strong>{' '}
                                                    — {w.message}
                                                </span>
                                            </div>
                                        ))}
                                    </div>
                                </TabsContent>
                            </Tabs>
                        </CardContent>
                    </Card>
                )}
            </div>
        </>
    );
}

RosterImportsIndex.layout = {
    breadcrumbs: [{ title: 'Roster Import', href: rosterImportsIndex() }],
};
