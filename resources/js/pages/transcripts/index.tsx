import { Head, router, useForm, usePage } from '@inertiajs/react';
import { Award, Download, ExternalLink, PackageCheck } from 'lucide-react';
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
import {
    bulkDownload,
    bulkExport,
    issue as issueTranscript,
    pdf as transcriptPdf,
    index as transcriptsIndex,
    verify as verifyTranscript,
} from '@/routes/transcripts';
import type { PaginatedData } from '@/types/academic';

type SnapshotOption = {
    id: number;
    version: number;
    batch_label: string;
    semester_name: string;
    program_code: string;
    assessment_type_label: string;
    published_at: string;
    students: Array<{
        student_id: number;
        student_code: string;
        student_name: string;
        grade: string;
        status_code: string;
    }>;
};

type TranscriptRow = {
    id: number;
    transcript_number: string;
    version: number;
    is_current: boolean;
    reissue_reason: string | null;
    verification_token: string;
    sha256_hash: string;
    issued_at: string;
    student: { student_code: string; name: string };
    issued_by?: { name: string } | null;
    published_result_snapshot: {
        batch: { label: string };
        semester: { name: string };
    };
};

type BulkExportRow = {
    id: number;
    status: string;
    transcript_count: number;
    zip_path: string | null;
    error_message: string | null;
    published_result_snapshot: {
        batch: { label: string };
        semester: { name: string };
    };
};

export default function TranscriptsIndex({
    snapshots,
    transcripts,
    bulkExports,
}: {
    snapshots: SnapshotOption[];
    transcripts: PaginatedData<TranscriptRow>;
    bulkExports: BulkExportRow[];
}) {
    const { auth } = usePage().props;
    const canIssue = auth.can?.issueTranscripts ?? false;

    const [snapshotId, setSnapshotId] = useState(
        snapshots[0] ? String(snapshots[0].id) : '',
    );
    const activeSnapshot = snapshots.find((s) => String(s.id) === snapshotId);
    const [studentId, setStudentId] = useState(
        activeSnapshot?.students[0]
            ? String(activeSnapshot.students[0].student_id)
            : '',
    );

    const form = useForm({
        reissue_reason: '',
    });

    const handleSnapshotChange = (nextId: string) => {
        setSnapshotId(nextId);
        const snap = snapshots.find((s) => String(s.id) === nextId);
        setStudentId(
            snap?.students[0] ? String(snap.students[0].student_id) : '',
        );
    };

    const submitIssue = (e: React.FormEvent) => {
        e.preventDefault();
        router.post(
            issueTranscript.url(),
            {
                published_result_snapshot_id: Number(snapshotId),
                student_id: Number(studentId),
                reissue_reason: form.data.reissue_reason || null,
            },
            {
                onSuccess: () => form.reset(),
            },
        );
    };

    const triggerBulk = () => {
        if (!snapshotId) {
            return;
        }
        router.post(bulkExport.url(), {
            published_result_snapshot_id: Number(snapshotId),
        });
    };

    return (
        <>
            <Head title="Official Transcripts" />
            <div className="flex flex-1 flex-col gap-6 p-4 md:p-6">
                <div>
                    <h1 className="text-2xl font-semibold">
                        Official Academic Transcripts
                    </h1>
                    <p className="text-sm text-muted-foreground">
                        Issued strictly from published result snapshots with
                        SHA-256 checksums, QR verification, and versioned
                        reissue audit.
                    </p>
                </div>

                {canIssue && (
                    <Card>
                        <CardHeader>
                            <CardTitle className="text-base">
                                Issue Single or Bulk ZIP from Published Snapshot
                            </CardTitle>
                            <CardDescription>
                                Reissuing for a student who already has a
                                current transcript supersedes the old record and
                                requires a reason.
                            </CardDescription>
                        </CardHeader>
                        <CardContent>
                            {snapshots.length === 0 ? (
                                <p className="text-sm text-muted-foreground">
                                    Publish a semester result snapshot first
                                    before issuing transcripts.
                                </p>
                            ) : (
                                <form
                                    onSubmit={submitIssue}
                                    className="space-y-4"
                                >
                                    <div className="grid gap-4 md:grid-cols-3">
                                        <div className="space-y-1">
                                            <Label>
                                                Published Result Snapshot
                                            </Label>
                                            <Select
                                                value={snapshotId}
                                                onValueChange={
                                                    handleSnapshotChange
                                                }
                                            >
                                                <SelectTrigger>
                                                    <SelectValue />
                                                </SelectTrigger>
                                                <SelectContent>
                                                    {snapshots.map((s) => (
                                                        <SelectItem
                                                            key={s.id}
                                                            value={String(s.id)}
                                                        >
                                                            {s.batch_label} •{' '}
                                                            {s.semester_name} (
                                                            {
                                                                s.assessment_type_label
                                                            }
                                                            ) v{s.version}
                                                        </SelectItem>
                                                    ))}
                                                </SelectContent>
                                            </Select>
                                        </div>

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
                                                    {(
                                                        activeSnapshot?.students ??
                                                        []
                                                    ).map((st) => (
                                                        <SelectItem
                                                            key={st.student_id}
                                                            value={String(
                                                                st.student_id,
                                                            )}
                                                        >
                                                            {st.student_code} —{' '}
                                                            {st.student_name} (
                                                            {st.grade})
                                                        </SelectItem>
                                                    ))}
                                                </SelectContent>
                                            </Select>
                                        </div>

                                        <div className="space-y-1">
                                            <Label htmlFor="reissue-reason">
                                                Reissue Reason (If Superseding)
                                            </Label>
                                            <Input
                                                id="reissue-reason"
                                                placeholder="Optional on first issue..."
                                                value={form.data.reissue_reason}
                                                onChange={(e) =>
                                                    form.setData(
                                                        'reissue_reason',
                                                        e.target.value,
                                                    )
                                                }
                                            />
                                        </div>
                                    </div>

                                    <div className="flex flex-wrap gap-2">
                                        <Button
                                            type="submit"
                                            disabled={!snapshotId || !studentId}
                                        >
                                            <Award className="mr-1.5 h-4 w-4" />
                                            Issue Official Transcript PDF
                                        </Button>
                                        <Button
                                            type="button"
                                            variant="secondary"
                                            disabled={!snapshotId}
                                            onClick={triggerBulk}
                                        >
                                            <PackageCheck className="mr-1.5 h-4 w-4" />
                                            Queue Bulk Batch ZIP
                                        </Button>
                                    </div>
                                </form>
                            )}
                        </CardContent>
                    </Card>
                )}

                {bulkExports.length > 0 && (
                    <Card>
                        <CardHeader>
                            <CardTitle className="text-base">
                                Bulk Batch ZIP Archives
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead>Export</TableHead>
                                        <TableHead>Scope</TableHead>
                                        <TableHead>Status</TableHead>
                                        <TableHead>Count</TableHead>
                                        <TableHead className="text-right">
                                            Download
                                        </TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {bulkExports.map((b) => (
                                        <TableRow key={b.id}>
                                            <TableCell className="font-mono">
                                                #{b.id}
                                            </TableCell>
                                            <TableCell>
                                                {
                                                    b.published_result_snapshot
                                                        .batch.label
                                                }{' '}
                                                •{' '}
                                                {
                                                    b.published_result_snapshot
                                                        .semester.name
                                                }
                                            </TableCell>
                                            <TableCell>
                                                <Badge variant="outline">
                                                    {b.status}
                                                </Badge>
                                            </TableCell>
                                            <TableCell>
                                                {b.transcript_count} PDFs
                                            </TableCell>
                                            <TableCell className="text-right">
                                                {b.zip_path && (
                                                    <Button
                                                        asChild
                                                        size="sm"
                                                        variant="outline"
                                                    >
                                                        <a
                                                            href={bulkDownload.url(
                                                                b.id,
                                                            )}
                                                        >
                                                            <Download className="mr-1.5 h-3.5 w-3.5" />
                                                            Download ZIP
                                                        </a>
                                                    </Button>
                                                )}
                                            </TableCell>
                                        </TableRow>
                                    ))}
                                </TableBody>
                            </Table>
                        </CardContent>
                    </Card>
                )}

                <Card>
                    <CardHeader>
                        <CardTitle className="text-base">
                            Issued Transcript Ledger
                        </CardTitle>
                    </CardHeader>
                    <CardContent>
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Transcript #</TableHead>
                                    <TableHead>Student</TableHead>
                                    <TableHead>Batch / Sem</TableHead>
                                    <TableHead>Version</TableHead>
                                    <TableHead>SHA-256</TableHead>
                                    <TableHead className="text-right">
                                        Actions
                                    </TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {transcripts.data.map((tr) => (
                                    <TableRow key={tr.id}>
                                        <TableCell className="font-mono font-semibold">
                                            {tr.transcript_number}
                                        </TableCell>
                                        <TableCell>
                                            <div className="font-mono text-xs">
                                                {tr.student.student_code}
                                            </div>
                                            <div>{tr.student.name}</div>
                                        </TableCell>
                                        <TableCell>
                                            {
                                                tr.published_result_snapshot
                                                    .batch.label
                                            }{' '}
                                            •{' '}
                                            {
                                                tr.published_result_snapshot
                                                    .semester.name
                                            }
                                        </TableCell>
                                        <TableCell>
                                            <Badge
                                                variant={
                                                    tr.is_current
                                                        ? 'default'
                                                        : 'secondary'
                                                }
                                            >
                                                v{tr.version}{' '}
                                                {tr.is_current
                                                    ? 'Current'
                                                    : 'Superseded'}
                                            </Badge>
                                        </TableCell>
                                        <TableCell className="font-mono text-xs text-muted-foreground">
                                            {tr.sha256_hash.slice(0, 16)}…
                                        </TableCell>
                                        <TableCell className="space-x-2 text-right">
                                            <Button
                                                asChild
                                                size="sm"
                                                variant="ghost"
                                            >
                                                <a
                                                    href={verifyTranscript.url(
                                                        tr.verification_token,
                                                    )}
                                                    target="_blank"
                                                    rel="noreferrer"
                                                >
                                                    <ExternalLink className="mr-1 h-3.5 w-3.5" />
                                                    Verify URL
                                                </a>
                                            </Button>
                                            <Button
                                                asChild
                                                size="sm"
                                                variant="outline"
                                            >
                                                <a
                                                    href={transcriptPdf.url(
                                                        tr.id,
                                                    )}
                                                >
                                                    <Download className="mr-1.5 h-3.5 w-3.5" />
                                                    PDF
                                                </a>
                                            </Button>
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    </CardContent>
                </Card>
            </div>
        </>
    );
}

TranscriptsIndex.layout = {
    breadcrumbs: [{ title: 'Transcripts', href: transcriptsIndex() }],
};
