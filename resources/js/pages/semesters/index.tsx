import { Head, router, useForm, usePage } from '@inertiajs/react';
import { Pencil, Plus, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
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
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import {
    destroy as destroySemester,
    index as semestersIndex,
    store as storeSemester,
    update as updateSemester,
} from '@/routes/semesters';
import type { SemesterRecord } from '@/types/academic';

export default function SemestersIndex({
    semesters,
}: {
    semesters: SemesterRecord[];
}) {
    const { auth } = usePage().props;
    const canManage = auth.can?.manageCatalog ?? false;
    const canEdit = auth.can?.editCatalog ?? false;

    const [dialogOpen, setDialogOpen] = useState(false);
    const [editing, setEditing] = useState<SemesterRecord | null>(null);

    const form = useForm({
        code: '',
        name: '',
        sequence_order: '1',
        is_active: true,
    });

    const openCreate = () => {
        setEditing(null);
        form.reset();
        setDialogOpen(true);
    };

    const openEdit = (sem: SemesterRecord) => {
        setEditing(sem);
        form.setData({
            code: sem.code,
            name: sem.name,
            sequence_order: String(sem.sequence_order),
            is_active: sem.is_active,
        });
        setDialogOpen(true);
    };

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        if (editing) {
            form.patch(updateSemester.url(editing.id), {
                onSuccess: () => setDialogOpen(false),
            });
        } else {
            form.post(storeSemester.url(), {
                onSuccess: () => setDialogOpen(false),
            });
        }
    };

    return (
        <>
            <Head title="Semesters" />
            <div className="flex flex-1 flex-col gap-6 p-4 md:p-6">
                <div className="flex flex-wrap items-center justify-between gap-4">
                    <div>
                        <h1 className="text-2xl font-semibold">Semesters</h1>
                        <p className="text-sm text-muted-foreground">
                            Ordered academic terms across programs.
                        </p>
                    </div>
                    {canManage && (
                        <Button onClick={openCreate}>
                            <Plus className="mr-2 h-4 w-4" /> New Semester
                        </Button>
                    )}
                </div>

                <Card>
                    <CardContent className="pt-6">
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Order</TableHead>
                                    <TableHead>Code</TableHead>
                                    <TableHead>Name</TableHead>
                                    <TableHead>Offerings</TableHead>
                                    <TableHead>Status</TableHead>
                                    <TableHead className="text-right">
                                        Actions
                                    </TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {semesters.map((s) => (
                                    <TableRow key={s.id}>
                                        <TableCell>
                                            {s.sequence_order}
                                        </TableCell>
                                        <TableCell className="font-mono font-semibold">
                                            {s.code}
                                        </TableCell>
                                        <TableCell>{s.name}</TableCell>
                                        <TableCell>
                                            {s.offerings_count ?? 0}
                                        </TableCell>
                                        <TableCell>
                                            <Badge
                                                variant={
                                                    s.is_active
                                                        ? 'default'
                                                        : 'secondary'
                                                }
                                            >
                                                {s.is_active
                                                    ? 'Active'
                                                    : 'Inactive'}
                                            </Badge>
                                        </TableCell>
                                        <TableCell className="space-x-2 text-right">
                                            {canEdit && (
                                                <Button
                                                    size="sm"
                                                    variant="ghost"
                                                    onClick={() => openEdit(s)}
                                                >
                                                    <Pencil className="h-4 w-4" />
                                                </Button>
                                            )}
                                            {canManage && (
                                                <Button
                                                    size="sm"
                                                    variant="ghost"
                                                    onClick={() =>
                                                        router.delete(
                                                            destroySemester.url(
                                                                s.id,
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
                                {editing ? 'Edit Semester' : 'Create Semester'}
                            </DialogTitle>
                            <DialogDescription>
                                Semester code, sequence, and label.
                            </DialogDescription>
                        </DialogHeader>
                        <form onSubmit={submit} className="space-y-4">
                            <div className="grid gap-3 sm:grid-cols-2">
                                <div className="space-y-1">
                                    <Label htmlFor="sem-code">Code</Label>
                                    <Input
                                        id="sem-code"
                                        value={form.data.code}
                                        onChange={(e) =>
                                            form.setData('code', e.target.value)
                                        }
                                        required
                                    />
                                </div>
                                <div className="space-y-1">
                                    <Label htmlFor="sem-order">Order</Label>
                                    <Input
                                        id="sem-order"
                                        type="number"
                                        min={1}
                                        value={form.data.sequence_order}
                                        onChange={(e) =>
                                            form.setData(
                                                'sequence_order',
                                                e.target.value,
                                            )
                                        }
                                        required
                                    />
                                </div>
                            </div>
                            <div className="space-y-1">
                                <Label htmlFor="sem-name">Name</Label>
                                <Input
                                    id="sem-name"
                                    value={form.data.name}
                                    onChange={(e) =>
                                        form.setData('name', e.target.value)
                                    }
                                    required
                                />
                            </div>
                            <label className="flex items-center gap-2 text-sm">
                                <Checkbox
                                    checked={form.data.is_active}
                                    onCheckedChange={(c) =>
                                        form.setData('is_active', Boolean(c))
                                    }
                                />
                                Active
                            </label>
                            <DialogFooter>
                                <Button
                                    type="submit"
                                    disabled={form.processing}
                                >
                                    Save Semester
                                </Button>
                            </DialogFooter>
                        </form>
                    </DialogContent>
                </Dialog>
            </div>
        </>
    );
}

SemestersIndex.layout = {
    breadcrumbs: [{ title: 'Semesters', href: semestersIndex() }],
};
