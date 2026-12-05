import { Head, router, useForm, usePage } from '@inertiajs/react';
import {
    Award,
    Ban,
    CheckCircle2,
    Download,
    ExternalLink,
    PackageCheck,
    Printer,
    RefreshCw,
    Search,
    XCircle,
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
import { Textarea } from '@/components/ui/textarea';
import {
    bulkDownload,
    bulkExport,
    index as certificatesIndex,
    issue as issueCertificate,
    reissue as reissueCertificate,
    reprint as reprintCertificate,
    revoke as revokeCertificate,
} from '@/routes/certificates';
import { code as verifyCertificateCode } from '@/routes/certificates/verify';
import type { PaginatedData } from '@/types/academic';

type CandidateOption = {
    enrollment_id: number;
    student_code: string;
    student_name: string;
    program_code: string;
    grade: string;
    eligible: boolean;
    reasons: string[];
};

type SnapshotOption = {
    id: number;
    batch_label: string;
    semester_name: string;
    program_code: string;
    version: number;
    candidates: CandidateOption[];
};

type CertificateRow = {
    id: number;
    certificate_number: string;
    verification_code: string;
    template_type: string;
    status: string;
    version: number;
    is_current: boolean;
    student_code: string;
    student_name: string;
    program_code: string;
    program_name: string;
    batch_label: string;
    grade: string;
    issued_at: string;
    revoked_at: string | null;
    revocation_reason: string | null;
    reissue_reason: string | null;
    reprint_count: number;
    issued_by?: { name: string } | null;
    revoked_by?: { name: string } | null;
};

type VerificationLogRow = {
    id: number;
    certificate_id: number | null;
    queried_identifier: string;
    outcome: string;
    integrity_valid: boolean;
    ip_address: string | null;
    verified_at: string;
    certificate?: { certificate_number: string } | null;
};

type BulkExportRow = {
    id: number;
    status: string;
    certificate_count: number;
    zip_path: string | null;
    error_message: string | null;
    published_result_snapshot: {
        batch: { label: string };
        semester: { name: string };
    };
};

export default function CertificatesIndex({
    filters,
    snapshots,
    certificates,
    verificationLogs,
    bulkExports,
}: {
    filters: { search: string; status: string };
    snapshots: SnapshotOption[];
    certificates: PaginatedData<CertificateRow>;
    verificationLogs: VerificationLogRow[];
    bulkExports: BulkExportRow[];
}) {
    const { auth } = usePage().props;
    const canIssue = auth.can?.issueCertificates ?? false;

    const [snapshotId, setSnapshotId] = useState(
        snapshots[0] ? String(snapshots[0].id) : '',
    );
    const activeSnapshot = snapshots.find((s) => String(s.id) === snapshotId);
    const [enrollmentId, setEnrollmentId] = useState(
        activeSnapshot?.candidates[0]
            ? String(activeSnapshot.candidates[0].enrollment_id)
            : '',
    );

    const [search, setSearch] = useState(filters.search);
    const [statusFilter, setStatusFilter] = useState(filters.status || 'all');

    const [revokeTarget, setRevokeTarget] = useState<CertificateRow | null>(
        null,
    );
    const [reissueTarget, setReissueTarget] = useState<CertificateRow | null>(
        null,
    );

    const revokeForm = useForm({ revocation_reason: '' });
    const reissueForm = useForm({ reissue_reason: '' });

    const selectedCandidate = activeSnapshot?.candidates.find(
        (c) => String(c.enrollment_id) === enrollmentId,
    );

    const handleSnapshotChange = (nextId: string) => {
        setSnapshotId(nextId);
        const snap = snapshots.find((s) => String(s.id) === nextId);
        setEnrollmentId(
            snap?.candidates[0] ? String(snap.candidates[0].enrollment_id) : '',
        );
    };

    const submitIssue = (e: React.FormEvent) => {
        e.preventDefault();
        router.post(issueCertificate.url(), {
            enrollment_id: Number(enrollmentId),
            published_result_snapshot_id: snapshotId
                ? Number(snapshotId)
                : null,
        });
    };

    const triggerBulk = () => {
        if (!snapshotId) {
            return;
        }
        router.post(bulkExport.url(), {
            published_result_snapshot_id: Number(snapshotId),
        });
    };

    const applyFilter = () => {
        router.get(
            certificatesIndex.url({
                query: {
                    search: search || undefined,
                    status: statusFilter !== 'all' ? statusFilter : undefined,
                },
            }),
            {},
            { preserveState: true, replace: true },
        );
    };

    const submitRevoke = (e: React.FormEvent) => {
        e.preventDefault();
        if (!revokeTarget) {
            return;
        }
        revokeForm.post(revokeCertificate.url(revokeTarget.id), {
            onSuccess: () => {
                setRevokeTarget(null);
                revokeForm.reset();
            },
        });
    };

    const submitReissue = (e: React.FormEvent) => {
        e.preventDefault();
        if (!reissueTarget) {
            return;
        }
        reissueForm.post(reissueCertificate.url(reissueTarget.id), {
            onSuccess: () => {
                setReissueTarget(null);
                reissueForm.reset();
            },
        });
    };

    return (
        <>
            <Head title="Certificates & Verification" />
            <div className="flex flex-1 flex-col gap-6 p-4 md:p-6">
                <div>
                    <h1 className="text-2xl font-semibold">
                        Certificates & Tamper-Evident Registry
                    </h1>
                    <p className="text-sm text-muted-foreground">
                        Issue Diploma & Certificate credentials for eligible
                        graduates, signed with HMAC-SHA256 and verifiable via QR
                        without login.
                    </p>
                </div>

                {canIssue && (
                    <Card>
                        <CardHeader>
                            <CardTitle className="text-base">
                                Issue Single or Bulk Certificates (Published
                                Final Snapshots)
                            </CardTitle>
                            <CardDescription>
                                Configurable eligibility checks (completed
                                program, Final PASS published, no holds) are
                                enforced automatically.
                            </CardDescription>
                        </CardHeader>
                        <CardContent>
                            {snapshots.length === 0 ? (
                                <p className="text-sm text-muted-foreground">
                                    Publish a Final semester result snapshot
                                    first to evaluate eligible graduates.
                                </p>
                            ) : (
                                <form
                                    onSubmit={submitIssue}
                                    className="space-y-4"
                                >
                                    <div className="grid gap-4 md:grid-cols-2">
                                        <div className="space-y-1">
                                            <Label>
                                                Published Final Result Snapshot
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
                                                            {s.program_code}) v
                                                            {s.version}
                                                        </SelectItem>
                                                    ))}
                                                </SelectContent>
                                            </Select>
                                        </div>

                                        <div className="space-y-1">
                                            <Label>Graduate Candidate</Label>
                                            <Select
                                                value={enrollmentId}
                                                onValueChange={setEnrollmentId}
                                            >
                                                <SelectTrigger>
                                                    <SelectValue />
                                                </SelectTrigger>
                                                <SelectContent>
                                                    {(
                                                        activeSnapshot?.candidates ??
                                                        []
                                                    ).map((c) => (
                                                        <SelectItem
                                                            key={
                                                                c.enrollment_id
                                                            }
                                                            value={String(
                                                                c.enrollment_id,
                                                            )}
                                                        >
                                                            {c.student_code} —{' '}
                                                            {c.student_name} (
                                                            {c.grade}){' '}
                                                            {c.eligible
                                                                ? '[Eligible]'
                                                                : '[Ineligible]'}
                                                        </SelectItem>
                                                    ))}
                                                </SelectContent>
                                            </Select>
                                        </div>
                                    </div>

                                    {selectedCandidate && (
                                        <div className="flex flex-wrap items-center gap-2 rounded-md border bg-muted/20 p-3 text-xs">
                                            {selectedCandidate.eligible ? (
                                                <span className="inline-flex items-center gap-1 font-medium text-emerald-600 dark:text-emerald-400">
                                                    <CheckCircle2 className="h-4 w-4" />
                                                    Meets all certificate
                                                    eligibility requirements
                                                </span>
                                            ) : (
                                                <span className="inline-flex items-center gap-1 font-medium text-destructive">
                                                    <XCircle className="h-4 w-4" />
                                                    Blocked:{' '}
                                                    {selectedCandidate.reasons.join(
                                                        ' ',
                                                    )}
                                                </span>
                                            )}
                                        </div>
                                    )}

                                    <div className="flex flex-wrap gap-2">
                                        <Button
                                            type="submit"
                                            disabled={
                                                !selectedCandidate ||
                                                !selectedCandidate.eligible
                                            }
                                        >
                                            <Award className="mr-1.5 h-4 w-4" />
                                            Issue Official Certificate PDF
                                        </Button>
                                        <Button
                                            type="button"
                                            variant="secondary"
                                            disabled={!snapshotId}
                                            onClick={triggerBulk}
                                        >
                                            <PackageCheck className="mr-1.5 h-4 w-4" />
                                            Queue Bulk Eligible ZIP
                                        </Button>
                                    </div>
                                </form>
                            )}
                        </CardContent>
                    </Card>
                )}

                <Tabs defaultValue="ledger">
                    <TabsList>
                        <TabsTrigger value="ledger">
                            Issue Log ({certificates.total})
                        </TabsTrigger>
                        <TabsTrigger value="verifications">
                            Verification Attempts ({verificationLogs.length})
                        </TabsTrigger>
                        <TabsTrigger value="bulk">
                            Bulk ZIP Bundles ({bulkExports.length})
                        </TabsTrigger>
                    </TabsList>

                    <TabsContent value="ledger" className="space-y-4 pt-4">
                        <div className="flex flex-wrap gap-3">
                            <Input
                                placeholder="Search number, code, or student..."
                                value={search}
                                onChange={(e) => setSearch(e.target.value)}
                                className="max-w-xs"
                            />
                            <Select
                                value={statusFilter}
                                onValueChange={setStatusFilter}
                            >
                                <SelectTrigger className="w-[170px]">
                                    <SelectValue placeholder="Status" />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="all">
                                        All statuses
                                    </SelectItem>
                                    <SelectItem value="valid">Valid</SelectItem>
                                    <SelectItem value="revoked">
                                        Revoked
                                    </SelectItem>
                                    <SelectItem value="superseded">
                                        Superseded
                                    </SelectItem>
                                </SelectContent>
                            </Select>
                            <Button variant="secondary" onClick={applyFilter}>
                                <Search className="mr-2 h-4 w-4" /> Filter
                            </Button>
                        </div>

                        <Card>
                            <CardContent className="pt-6">
                                <Table>
                                    <TableHeader>
                                        <TableRow>
                                            <TableHead>
                                                Certificate # / Code
                                            </TableHead>
                                            <TableHead>Student</TableHead>
                                            <TableHead>
                                                Program / Batch
                                            </TableHead>
                                            <TableHead>
                                                Template / Grade
                                            </TableHead>
                                            <TableHead>Status</TableHead>
                                            <TableHead>Reprints</TableHead>
                                            <TableHead className="text-right">
                                                Actions
                                            </TableHead>
                                        </TableRow>
                                    </TableHeader>
                                    <TableBody>
                                        {certificates.data.map((cert) => (
                                            <TableRow key={cert.id}>
                                                <TableCell>
                                                    <div className="font-mono text-xs font-semibold">
                                                        {
                                                            cert.certificate_number
                                                        }
                                                    </div>
                                                    <div className="font-mono text-[11px] text-muted-foreground">
                                                        Code:{' '}
                                                        {cert.verification_code}{' '}
                                                        (v{cert.version})
                                                    </div>
                                                </TableCell>
                                                <TableCell>
                                                    <div className="font-mono text-xs">
                                                        {cert.student_code}
                                                    </div>
                                                    <div>
                                                        {cert.student_name}
                                                    </div>
                                                </TableCell>
                                                <TableCell>
                                                    <div>
                                                        {cert.program_code}
                                                    </div>
                                                    <div className="text-xs text-muted-foreground">
                                                        {cert.batch_label}
                                                    </div>
                                                </TableCell>
                                                <TableCell>
                                                    <Badge variant="outline">
                                                        {cert.template_type} •{' '}
                                                        {cert.grade}
                                                    </Badge>
                                                </TableCell>
                                                <TableCell>
                                                    <Badge
                                                        variant={
                                                            cert.status ===
                                                            'valid'
                                                                ? 'default'
                                                                : cert.status ===
                                                                    'revoked'
                                                                  ? 'destructive'
                                                                  : 'secondary'
                                                        }
                                                    >
                                                        {cert.status.toUpperCase()}
                                                    </Badge>
                                                    {cert.revocation_reason && (
                                                        <div className="mt-1 max-w-xs truncate text-[11px] text-destructive">
                                                            {
                                                                cert.revocation_reason
                                                            }
                                                        </div>
                                                    )}
                                                </TableCell>
                                                <TableCell className="text-center font-mono text-xs">
                                                    {cert.reprint_count}
                                                </TableCell>
                                                <TableCell className="space-x-1 text-right">
                                                    <Button
                                                        asChild
                                                        size="sm"
                                                        variant="ghost"
                                                    >
                                                        <a
                                                            href={verifyCertificateCode.url(
                                                                cert.verification_code,
                                                            )}
                                                            target="_blank"
                                                            rel="noreferrer"
                                                        >
                                                            <ExternalLink className="h-3.5 w-3.5" />
                                                        </a>
                                                    </Button>
                                                    <Button
                                                        asChild
                                                        size="sm"
                                                        variant="outline"
                                                    >
                                                        <a
                                                            href={reprintCertificate.url(
                                                                cert.id,
                                                            )}
                                                        >
                                                            <Printer className="mr-1 h-3.5 w-3.5" />
                                                            Reprint
                                                        </a>
                                                    </Button>
                                                    {canIssue &&
                                                        cert.is_current && (
                                                            <Button
                                                                size="sm"
                                                                variant="secondary"
                                                                onClick={() =>
                                                                    setReissueTarget(
                                                                        cert,
                                                                    )
                                                                }
                                                            >
                                                                <RefreshCw className="mr-1 h-3.5 w-3.5" />
                                                                Reissue
                                                            </Button>
                                                        )}
                                                    {canIssue &&
                                                        cert.status ===
                                                            'valid' && (
                                                            <Button
                                                                size="sm"
                                                                variant="destructive"
                                                                onClick={() =>
                                                                    setRevokeTarget(
                                                                        cert,
                                                                    )
                                                                }
                                                            >
                                                                <Ban className="mr-1 h-3.5 w-3.5" />
                                                                Revoke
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

                    <TabsContent value="verifications" className="pt-4">
                        <Card>
                            <CardContent className="pt-6">
                                <Table>
                                    <TableHeader>
                                        <TableRow>
                                            <TableHead>Time</TableHead>
                                            <TableHead>Query</TableHead>
                                            <TableHead>Matched Cert</TableHead>
                                            <TableHead>Outcome</TableHead>
                                            <TableHead>
                                                HMAC Integrity
                                            </TableHead>
                                            <TableHead>IP</TableHead>
                                        </TableRow>
                                    </TableHeader>
                                    <TableBody>
                                        {verificationLogs.map((log) => (
                                            <TableRow key={log.id}>
                                                <TableCell className="text-xs text-muted-foreground">
                                                    {log.verified_at}
                                                </TableCell>
                                                <TableCell className="font-mono text-xs">
                                                    {log.queried_identifier}
                                                </TableCell>
                                                <TableCell className="font-mono text-xs">
                                                    {log.certificate
                                                        ?.certificate_number ??
                                                        '-'}
                                                </TableCell>
                                                <TableCell>
                                                    <Badge
                                                        variant={
                                                            log.outcome ===
                                                            'valid'
                                                                ? 'default'
                                                                : log.outcome ===
                                                                        'revoked' ||
                                                                    log.outcome ===
                                                                        'tampered'
                                                                  ? 'destructive'
                                                                  : 'secondary'
                                                        }
                                                    >
                                                        {log.outcome.toUpperCase()}
                                                    </Badge>
                                                </TableCell>
                                                <TableCell>
                                                    {log.integrity_valid
                                                        ? 'Verified'
                                                        : 'Failed / N/A'}
                                                </TableCell>
                                                <TableCell className="font-mono text-xs text-muted-foreground">
                                                    {log.ip_address ?? '-'}
                                                </TableCell>
                                            </TableRow>
                                        ))}
                                    </TableBody>
                                </Table>
                            </CardContent>
                        </Card>
                    </TabsContent>

                    <TabsContent value="bulk" className="pt-4">
                        <Card>
                            <CardContent className="pt-6">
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
                                                        b
                                                            .published_result_snapshot
                                                            .batch.label
                                                    }{' '}
                                                    •{' '}
                                                    {
                                                        b
                                                            .published_result_snapshot
                                                            .semester.name
                                                    }
                                                </TableCell>
                                                <TableCell>
                                                    <Badge variant="outline">
                                                        {b.status}
                                                    </Badge>
                                                </TableCell>
                                                <TableCell>
                                                    {b.certificate_count} PDFs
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
                    </TabsContent>
                </Tabs>

                <Dialog
                    open={revokeTarget !== null}
                    onOpenChange={(open) => !open && setRevokeTarget(null)}
                >
                    <DialogContent>
                        <DialogHeader>
                            <DialogTitle>
                                Revoke Certificate{' '}
                                {revokeTarget?.certificate_number}
                            </DialogTitle>
                            <DialogDescription>
                                Revoking immediately marks this credential
                                REVOKED on public verification and writes an
                                audit entry.
                            </DialogDescription>
                        </DialogHeader>
                        <form onSubmit={submitRevoke} className="space-y-4">
                            <Textarea
                                placeholder="Enter formal revocation reason..."
                                value={revokeForm.data.revocation_reason}
                                onChange={(e) =>
                                    revokeForm.setData(
                                        'revocation_reason',
                                        e.target.value,
                                    )
                                }
                                required
                            />
                            <DialogFooter>
                                <Button
                                    type="submit"
                                    variant="destructive"
                                    disabled={revokeForm.processing}
                                >
                                    Confirm Revoke
                                </Button>
                            </DialogFooter>
                        </form>
                    </DialogContent>
                </Dialog>

                <Dialog
                    open={reissueTarget !== null}
                    onOpenChange={(open) => !open && setReissueTarget(null)}
                >
                    <DialogContent>
                        <DialogHeader>
                            <DialogTitle>
                                Reissue Certificate{' '}
                                {reissueTarget?.certificate_number}
                            </DialogTitle>
                            <DialogDescription>
                                Reissuing supersedes the current certificate and
                                generates a new sequential certificate number
                                and verification code.
                            </DialogDescription>
                        </DialogHeader>
                        <form onSubmit={submitReissue} className="space-y-4">
                            <Textarea
                                placeholder="Enter reissue reason (required)..."
                                value={reissueForm.data.reissue_reason}
                                onChange={(e) =>
                                    reissueForm.setData(
                                        'reissue_reason',
                                        e.target.value,
                                    )
                                }
                                required
                            />
                            <DialogFooter>
                                <Button
                                    type="submit"
                                    disabled={reissueForm.processing}
                                >
                                    Confirm Reissue
                                </Button>
                            </DialogFooter>
                        </form>
                    </DialogContent>
                </Dialog>
            </div>
        </>
    );
}

CertificatesIndex.layout = {
    breadcrumbs: [{ title: 'Certificates', href: certificatesIndex() }],
};
