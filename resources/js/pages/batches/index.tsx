import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { Pencil, Plus, Search, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { SetupHeader } from '@/components/setup-header';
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
import {
    destroy as destroyBatch,
    index as batchesIndex,
    show as batchShow,
    store as storeBatch,
    update as updateBatch,
} from '@/routes/batches';
import type { BatchRecord, EnumOption, PaginatedData } from '@/types/academic';

export default function BatchesIndex({
    batches,
    filters,
    statuses,
}: {
    batches: PaginatedData<BatchRecord>;
    filters: { search: string; status: string };
    statuses: EnumOption[];
}) {
    const { auth } = usePage().props;
    const canManage = auth.can?.manageCatalog ?? false;
    const canEdit = auth.can?.editCatalog ?? false;

    const [search, setSearch] = useState(filters.search);
    const [status, setStatus] = useState(filters.status || 'all');
    const [dialogOpen, setDialogOpen] = useState(false);
    const [editing, setEditing] = useState<BatchRecord | null>(null);

    const form = useForm({
        batch_number: '',
        label: '',
        intake_year: String(new Date().getFullYear()),
        intake_month: '1',
        started_on: '',
        status: statuses[1]?.value ?? 'ongoing',
    });

    const applyFilter = () => {
        router.get(
            batchesIndex.url({
                query: {
                    search: search || undefined,
                    status: status !== 'all' ? status : undefined,
                },
            }),
            {},
            { preserveState: true, replace: true },
        );
    };

    const openCreate = () => {
        setEditing(null);
        form.reset();
        setDialogOpen(true);
    };

    const openEdit = (batch: BatchRecord) => {
        setEditing(batch);
        form.setData({
            batch_number: String(batch.batch_number),
            label: batch.label,
            intake_year: batch.intake_year ? String(batch.intake_year) : '',
            intake_month: batch.intake_month ? String(batch.intake_month) : '',
            started_on: batch.started_on ?? '',
            status: batch.status,
        });
        setDialogOpen(true);
    };

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        if (editing) {
            form.patch(updateBatch.url(editing.id), {
                onSuccess: () => setDialogOpen(false),
            });
        } else {
            form.post(storeBatch.url(), {
                onSuccess: () => setDialogOpen(false),
            });
        }
    };

    return (
        <>
            <Head title="Batches" />
            <div className="flex flex-1 flex-col gap-6 p-4 md:p-6">
                <SetupHeader title="Batches" module="batches">
                    {canManage && (
                        <Button size="sm" onClick={openCreate}>
                            <Plus /> New batch
                        </Button>
                    )}
                </SetupHeader>

                <div className="flex flex-wrap gap-3">
                    <Input
                        placeholder="Search batch number or label..."
                        value={search}
                        onChange={(e) => setSearch(e.target.value)}
                        className="max-w-xs"
                    />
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
                                    <TableHead>Batch #</TableHead>
                                    <TableHead>Label</TableHead>
                                    <TableHead>Intake</TableHead>
                                    <TableHead>Students</TableHead>
                                    <TableHead>Classes</TableHead>
                                    <TableHead>Status</TableHead>
                                    <TableHead className="text-right">
                                        Actions
                                    </TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {batches.data.map((b) => (
                                    <TableRow key={b.id}>
                                        <TableCell className="font-mono font-semibold">
                                            {b.batch_number}
                                        </TableCell>
                                        <TableCell>
                                            <Link
                                                href={batchShow(b.id)}
                                                className="font-medium underline-offset-4 hover:underline"
                                            >
                                                {b.label}
                                            </Link>
                                        </TableCell>
                                        <TableCell>
                                            {b.intake_year ?? '-'} /{' '}
                                            {b.intake_month ?? '-'}
                                        </TableCell>
                                        <TableCell>
                                            {b.enrollments_count ?? 0}
                                        </TableCell>
                                        <TableCell>
                                            {b.offerings_count ?? 0}
                                        </TableCell>
                                        <TableCell>
                                            <Badge variant="outline">
                                                {b.status}
                                            </Badge>
                                        </TableCell>
                                        <TableCell className="space-x-2 text-right whitespace-nowrap">
                                            <Button
                                                asChild
                                                size="sm"
                                                variant="outline"
                                            >
                                                <Link href={batchShow(b.id)}>
                                                    Open courses
                                                </Link>
                                            </Button>
                                            {canEdit && (
                                                <Button
                                                    size="sm"
                                                    variant="ghost"
                                                    aria-label={`Edit ${b.label}`}
                                                    onClick={() => openEdit(b)}
                                                >
                                                    <Pencil className="h-4 w-4" />
                                                </Button>
                                            )}
                                            {canManage && (
                                                <Button
                                                    size="sm"
                                                    variant="ghost"
                                                    aria-label={`Delete ${b.label}`}
                                                    onClick={() =>
                                                        window.confirm(
                                                            `Delete ${b.label}?`,
                                                        ) &&
                                                        router.delete(
                                                            destroyBatch.url(
                                                                b.id,
                                                            ),
                                                        )
                                                    }
                                                >
                                                    <Trash2 className="h-4 w-4 text-destructive" />
                                                </Button>
                                            )}
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    </CardContent>
                </Card>

                <Dialog open={dialogOpen} onOpenChange={setDialogOpen}>
                    <DialogContent>
                        <DialogHeader>
                            <DialogTitle>
                                {editing ? 'Edit Batch' : 'Create Batch'}
                            </DialogTitle>
                            <DialogDescription>
                                Batch number, intake date, and active status.
                            </DialogDescription>
                        </DialogHeader>
                        <form onSubmit={submit} className="space-y-4">
                            <div className="grid gap-3 sm:grid-cols-2">
                                <div className="space-y-1">
                                    <Label htmlFor="batch-num">
                                        Batch Number
                                    </Label>
                                    <Input
                                        id="batch-num"
                                        type="number"
                                        value={form.data.batch_number}
                                        onChange={(e) =>
                                            form.setData(
                                                'batch_number',
                                                e.target.value,
                                            )
                                        }
                                        required
                                    />
                                </div>
                                <div className="space-y-1">
                                    <Label htmlFor="batch-label">Label</Label>
                                    <Input
                                        id="batch-label"
                                        value={form.data.label}
                                        onChange={(e) =>
                                            form.setData(
                                                'label',
                                                e.target.value,
                                            )
                                        }
                                        required
                                    />
                                </div>
                            </div>
                            <div className="grid gap-3 sm:grid-cols-3">
                                <div className="space-y-1">
                                    <Label htmlFor="batch-year">Year</Label>
                                    <Input
                                        id="batch-year"
                                        type="number"
                                        value={form.data.intake_year}
                                        onChange={(e) =>
                                            form.setData(
                                                'intake_year',
                                                e.target.value,
                                            )
                                        }
                                    />
                                </div>
                                <div className="space-y-1">
                                    <Label htmlFor="batch-month">Month</Label>
                                    <Input
                                        id="batch-month"
                                        type="number"
                                        min={1}
                                        max={12}
                                        value={form.data.intake_month}
                                        onChange={(e) =>
                                            form.setData(
                                                'intake_month',
                                                e.target.value,
                                            )
                                        }
                                    />
                                </div>
                                <div className="space-y-1">
                                    <Label htmlFor="batch-status">Status</Label>
                                    <Select
                                        value={form.data.status}
                                        onValueChange={(v) =>
                                            form.setData('status', v)
                                        }
                                    >
                                        <SelectTrigger id="batch-status">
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
                            </div>
                            <DialogFooter>
                                <Button
                                    type="submit"
                                    disabled={form.processing}
                                >
                                    Save Batch
                                </Button>
                            </DialogFooter>
                        </form>
                    </DialogContent>
                </Dialog>
            </div>
        </>
    );
}

BatchesIndex.layout = {
    breadcrumbs: [{ title: 'Batches', href: batchesIndex() }],
};
