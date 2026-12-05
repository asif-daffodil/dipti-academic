import { Head, router, useForm, usePage } from '@inertiajs/react';
import { ArrowRightLeft, Plus, Search } from 'lucide-react';
import { useState } from 'react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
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
    index as enrollmentsIndex,
    store as storeEnrollment,
    transfer as transferEnrollment,
    update as updateEnrollment,
} from '@/routes/enrollments';
import type { EnumOption, PaginatedData, TrackRecord } from '@/types/academic';

type EnrollmentRow = {
    id: number;
    student_id: number;
    batch_id: number;
    program_id: number;
    track_id: number | null;
    status: string;
    study_mode: string;
    accounts_status: string;
    status_reason: string | null;
    student: { id: number; student_code: string; name: string };
    batch: { id: number; label: string; batch_number: number };
    program: { id: number; code: string; name: string };
    track?: { id: number; code: string } | null;
    transferred_to_batch?: { label: string } | null;
    transferred_from_batch?: { label: string } | null;
};

export default function EnrollmentsIndex({
    enrollments,
    filters,
    students,
    batches,
    programs,
    tracks,
    statuses,
    studyModes,
    accountsStatuses,
}: {
    enrollments: PaginatedData<EnrollmentRow>;
    filters: {
        search: string;
        batch_id: number | null;
        program_id: number | null;
        status: string;
    };
    students: Array<{ id: number; student_code: string; name: string }>;
    batches: Array<{ id: number; batch_number: number; label: string }>;
    programs: Array<{ id: number; code: string; name: string }>;
    tracks: TrackRecord[];
    statuses: EnumOption[];
    studyModes: EnumOption[];
    accountsStatuses: EnumOption[];
}) {
    const { auth } = usePage().props;
    const canCreate = auth.can?.createStudents ?? false;
    const canTransfer = auth.can?.transferEnrollments ?? false;
    const canEdit =
        !(auth.can?.isReadOnly ?? false) && auth.user?.role !== 'teacher';

    const [search, setSearch] = useState(filters.search);
    const [batchId, setBatchId] = useState(
        filters.batch_id ? String(filters.batch_id) : 'all',
    );
    const [status, setStatus] = useState(filters.status || 'all');

    const [createOpen, setCreateOpen] = useState(false);
    const [editing, setEditing] = useState<EnrollmentRow | null>(null);
    const [transferring, setTransferring] = useState<EnrollmentRow | null>(
        null,
    );

    const createForm = useForm({
        student_id: String(students[0]?.id ?? ''),
        batch_id: String(batches[0]?.id ?? ''),
        program_id: String(programs[0]?.id ?? ''),
        track_id: 'none',
        status: statuses[0]?.value ?? 'active',
        study_mode: studyModes[0]?.value ?? 'physical',
        accounts_status: accountsStatuses[0]?.value ?? 'clear',
    });

    const editForm = useForm({
        track_id: 'none',
        status: 'active',
        study_mode: 'physical',
        accounts_status: 'clear',
        status_reason: '',
    });

    const transferForm = useForm({
        target_batch_id: String(batches[0]?.id ?? ''),
        reason: '',
    });

    const applyFilter = () => {
        router.get(
            enrollmentsIndex.url({
                query: {
                    search: search || undefined,
                    batch_id: batchId !== 'all' ? batchId : undefined,
                    status: status !== 'all' ? status : undefined,
                },
            }),
            {},
            { preserveState: true, replace: true },
        );
    };

    const submitCreate = (e: React.FormEvent) => {
        e.preventDefault();
        router.post(
            storeEnrollment.url(),
            {
                ...createForm.data,
                track_id:
                    createForm.data.track_id === 'none'
                        ? null
                        : Number(createForm.data.track_id),
            },
            { onSuccess: () => setCreateOpen(false) },
        );
    };

    const submitEdit = (e: React.FormEvent) => {
        e.preventDefault();
        if (!editing) {
            return;
        }
        router.patch(
            updateEnrollment.url(editing.id),
            {
                ...editForm.data,
                track_id:
                    editForm.data.track_id === 'none'
                        ? null
                        : Number(editForm.data.track_id),
            },
            { onSuccess: () => setEditing(null) },
        );
    };

    const submitTransfer = (e: React.FormEvent) => {
        e.preventDefault();
        if (!transferring) {
            return;
        }
        transferForm.post(transferEnrollment.url(transferring.id), {
            onSuccess: () => setTransferring(null),
        });
    };

    return (
        <>
            <Head title="Enrollments" />
            <div className="flex flex-1 flex-col gap-6 p-4 md:p-6">
                <div className="flex flex-wrap items-center justify-between gap-4">
                    <div>
                        <h1 className="text-2xl font-semibold">
                            Student Enrollments
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            Student × Batch × Program records including Active,
                            DO, BT batch transfers, and Completed states.
                        </p>
                    </div>
                    {canCreate && (
                        <Button onClick={() => setCreateOpen(true)}>
                            <Plus className="mr-2 h-4 w-4" /> Enroll Student
                        </Button>
                    )}
                </div>

                <div className="flex flex-wrap gap-3">
                    <Input
                        placeholder="Search student ID or name..."
                        value={search}
                        onChange={(e) => setSearch(e.target.value)}
                        className="max-w-xs"
                    />
                    <Select value={batchId} onValueChange={setBatchId}>
                        <SelectTrigger className="w-[180px]">
                            <SelectValue placeholder="Batch" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="all">All batches</SelectItem>
                            {batches.map((b) => (
                                <SelectItem key={b.id} value={String(b.id)}>
                                    {b.label}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                    <Select value={status} onValueChange={setStatus}>
                        <SelectTrigger className="w-[180px]">
                            <SelectValue placeholder="Status" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="all">All statuses</SelectItem>
                            {statuses.map((s) => (
                                <SelectItem key={s.value} value={s.value}>
                                    {s.label}
                                </SelectItem>
                            ))}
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
                                    <TableHead>Student</TableHead>
                                    <TableHead>Program / Track</TableHead>
                                    <TableHead>Batch</TableHead>
                                    <TableHead>Status</TableHead>
                                    <TableHead>Transfer History</TableHead>
                                    <TableHead className="text-right">
                                        Actions
                                    </TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {enrollments.data.map((enr) => (
                                    <TableRow key={enr.id}>
                                        <TableCell>
                                            <div className="font-mono text-xs font-semibold">
                                                {enr.student.student_code}
                                            </div>
                                            <div>{enr.student.name}</div>
                                        </TableCell>
                                        <TableCell>
                                            {enr.program.code}
                                            {enr.track
                                                ? ` (${enr.track.code})`
                                                : ''}
                                        </TableCell>
                                        <TableCell>{enr.batch.label}</TableCell>
                                        <TableCell>
                                            <Badge variant="outline">
                                                {enr.status.toUpperCase()}
                                            </Badge>
                                        </TableCell>
                                        <TableCell className="text-xs text-muted-foreground">
                                            {enr.transferred_from_batch
                                                ? `From ${enr.transferred_from_batch.label}`
                                                : enr.transferred_to_batch
                                                  ? `To ${enr.transferred_to_batch.label}`
                                                  : '-'}
                                        </TableCell>
                                        <TableCell className="space-x-2 text-right">
                                            {canEdit && (
                                                <Button
                                                    size="sm"
                                                    variant="outline"
                                                    onClick={() => {
                                                        setEditing(enr);
                                                        editForm.setData({
                                                            track_id:
                                                                enr.track_id
                                                                    ? String(
                                                                          enr.track_id,
                                                                      )
                                                                    : 'none',
                                                            status: enr.status,
                                                            study_mode:
                                                                enr.study_mode,
                                                            accounts_status:
                                                                enr.accounts_status,
                                                            status_reason:
                                                                enr.status_reason ??
                                                                '',
                                                        });
                                                    }}
                                                >
                                                    Status
                                                </Button>
                                            )}
                                            {canTransfer &&
                                                enr.status !== 'bt' && (
                                                    <Button
                                                        size="sm"
                                                        variant="secondary"
                                                        onClick={() => {
                                                            setTransferring(
                                                                enr,
                                                            );
                                                            transferForm.setData(
                                                                {
                                                                    target_batch_id:
                                                                        String(
                                                                            batches.find(
                                                                                (
                                                                                    b,
                                                                                ) =>
                                                                                    b.id !==
                                                                                    enr.batch_id,
                                                                            )
                                                                                ?.id ??
                                                                                batches[0]
                                                                                    ?.id ??
                                                                                '',
                                                                        ),
                                                                    reason: '',
                                                                },
                                                            );
                                                        }}
                                                    >
                                                        <ArrowRightLeft className="mr-1 h-3.5 w-3.5" />
                                                        Transfer
                                                    </Button>
                                                )}
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    </CardContent>
                </Card>

                <Dialog open={createOpen} onOpenChange={setCreateOpen}>
                    <DialogContent>
                        <DialogHeader>
                            <DialogTitle>Enroll Student</DialogTitle>
                            <DialogDescription>
                                Assign a student to a batch and program.
                            </DialogDescription>
                        </DialogHeader>
                        <form onSubmit={submitCreate} className="space-y-4">
                            <div className="space-y-1">
                                <Label>Student</Label>
                                <Select
                                    value={createForm.data.student_id}
                                    onValueChange={(v) =>
                                        createForm.setData('student_id', v)
                                    }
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
                            <div className="grid gap-3 sm:grid-cols-2">
                                <div className="space-y-1">
                                    <Label>Batch</Label>
                                    <Select
                                        value={createForm.data.batch_id}
                                        onValueChange={(v) =>
                                            createForm.setData('batch_id', v)
                                        }
                                    >
                                        <SelectTrigger>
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
                                    <Label>Program</Label>
                                    <Select
                                        value={createForm.data.program_id}
                                        onValueChange={(v) =>
                                            createForm.setData('program_id', v)
                                        }
                                    >
                                        <SelectTrigger>
                                            <SelectValue />
                                        </SelectTrigger>
                                        <SelectContent>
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
                            </div>
                            <div className="space-y-1">
                                <Label>Track (Optional)</Label>
                                <Select
                                    value={createForm.data.track_id}
                                    onValueChange={(v) =>
                                        createForm.setData('track_id', v)
                                    }
                                >
                                    <SelectTrigger>
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="none">
                                            No Track
                                        </SelectItem>
                                        {tracks
                                            .filter(
                                                (t) =>
                                                    String(t.program_id) ===
                                                    createForm.data.program_id,
                                            )
                                            .map((t) => (
                                                <SelectItem
                                                    key={t.id}
                                                    value={String(t.id)}
                                                >
                                                    {t.code} — {t.name}
                                                </SelectItem>
                                            ))}
                                    </SelectContent>
                                </Select>
                            </div>
                            <DialogFooter>
                                <Button type="submit">Create Enrollment</Button>
                            </DialogFooter>
                        </form>
                    </DialogContent>
                </Dialog>

                <Dialog
                    open={editing !== null}
                    onOpenChange={(open) => !open && setEditing(null)}
                >
                    <DialogContent>
                        <DialogHeader>
                            <DialogTitle>Update Enrollment</DialogTitle>
                            <DialogDescription>
                                {editing?.student.student_code} —{' '}
                                {editing?.student.name}
                            </DialogDescription>
                        </DialogHeader>
                        <form onSubmit={submitEdit} className="space-y-4">
                            <div className="grid gap-3 sm:grid-cols-2">
                                <div className="space-y-1">
                                    <Label>Status</Label>
                                    <Select
                                        value={editForm.data.status}
                                        onValueChange={(v) =>
                                            editForm.setData('status', v)
                                        }
                                    >
                                        <SelectTrigger>
                                            <SelectValue />
                                        </SelectTrigger>
                                        <SelectContent>
                                            {statuses.map((s) => (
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
                                    <Label>Accounts Status</Label>
                                    <Select
                                        value={editForm.data.accounts_status}
                                        onValueChange={(v) =>
                                            editForm.setData(
                                                'accounts_status',
                                                v,
                                            )
                                        }
                                    >
                                        <SelectTrigger>
                                            <SelectValue />
                                        </SelectTrigger>
                                        <SelectContent>
                                            {accountsStatuses.map((a) => (
                                                <SelectItem
                                                    key={a.value}
                                                    value={a.value}
                                                >
                                                    {a.label}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                </div>
                            </div>
                            <div className="space-y-1">
                                <Label>Reason</Label>
                                <Textarea
                                    value={editForm.data.status_reason}
                                    onChange={(e) =>
                                        editForm.setData(
                                            'status_reason',
                                            e.target.value,
                                        )
                                    }
                                />
                            </div>
                            <DialogFooter>
                                <Button type="submit">Update Status</Button>
                            </DialogFooter>
                        </form>
                    </DialogContent>
                </Dialog>

                <Dialog
                    open={transferring !== null}
                    onOpenChange={(open) => !open && setTransferring(null)}
                >
                    <DialogContent>
                        <DialogHeader>
                            <DialogTitle>Batch Transfer (BT)</DialogTitle>
                            <DialogDescription>
                                Move {transferring?.student.student_code} from{' '}
                                {transferring?.batch.label} to a destination
                                batch.
                            </DialogDescription>
                        </DialogHeader>
                        <form onSubmit={submitTransfer} className="space-y-4">
                            <div className="space-y-1">
                                <Label>Target Batch</Label>
                                <Select
                                    value={transferForm.data.target_batch_id}
                                    onValueChange={(v) =>
                                        transferForm.setData(
                                            'target_batch_id',
                                            v,
                                        )
                                    }
                                >
                                    <SelectTrigger>
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {batches
                                            .filter(
                                                (b) =>
                                                    b.id !==
                                                    transferring?.batch_id,
                                            )
                                            .map((b) => (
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
                                <Label>Transfer Reason</Label>
                                <Textarea
                                    value={transferForm.data.reason}
                                    onChange={(e) =>
                                        transferForm.setData(
                                            'reason',
                                            e.target.value,
                                        )
                                    }
                                    required
                                />
                            </div>
                            <DialogFooter>
                                <Button
                                    type="submit"
                                    disabled={transferForm.processing}
                                >
                                    Confirm Transfer
                                </Button>
                            </DialogFooter>
                        </form>
                    </DialogContent>
                </Dialog>
            </div>
        </>
    );
}

EnrollmentsIndex.layout = {
    breadcrumbs: [{ title: 'Enrollments', href: enrollmentsIndex() }],
};
