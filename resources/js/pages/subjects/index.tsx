import { Head, router, useForm, usePage } from '@inertiajs/react';
import { Pencil, Plus, Search, Trash2 } from 'lucide-react';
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
    destroy as destroySubject,
    index as subjectsIndex,
    store as storeSubject,
    update as updateSubject,
} from '@/routes/subjects';
import type { PaginatedData, SubjectRecord } from '@/types/academic';

export default function SubjectsIndex({
    subjects,
    filters,
}: {
    subjects: PaginatedData<SubjectRecord>;
    filters: { search: string };
}) {
    const { auth } = usePage().props;
    const canManage = auth.can?.manageCatalog ?? false;
    const canEdit = auth.can?.editCatalog ?? false;

    const [search, setSearch] = useState(filters.search);
    const [dialogOpen, setDialogOpen] = useState(false);
    const [editing, setEditing] = useState<SubjectRecord | null>(null);

    const form = useForm({
        code: '',
        name: '',
        short_name: '',
        is_project: false,
        default_credit_hours: '3.0',
        is_active: true,
    });

    const applySearch = () => {
        router.get(
            subjectsIndex.url({ query: { search: search || undefined } }),
            {},
            { preserveState: true, replace: true },
        );
    };

    const openCreate = () => {
        setEditing(null);
        form.reset();
        setDialogOpen(true);
    };

    const openEdit = (subject: SubjectRecord) => {
        setEditing(subject);
        form.setData({
            code: subject.code,
            name: subject.name,
            short_name: subject.short_name ?? '',
            is_project: subject.is_project,
            default_credit_hours: subject.default_credit_hours
                ? String(subject.default_credit_hours)
                : '3.0',
            is_active: subject.is_active,
        });
        setDialogOpen(true);
    };

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        if (editing) {
            form.patch(updateSubject.url(editing.id), {
                onSuccess: () => setDialogOpen(false),
            });
        } else {
            form.post(storeSubject.url(), {
                onSuccess: () => setDialogOpen(false),
            });
        }
    };

    return (
        <>
            <Head title="Subjects" />
            <div className="flex flex-1 flex-col gap-6 p-4 md:p-6">
                <div className="flex flex-wrap items-center justify-between gap-4">
                    <div>
                        <h1 className="text-2xl font-semibold">Subjects</h1>
                        <p className="text-sm text-muted-foreground">
                            Course subjects offered across DIPTI batches and
                            semesters.
                        </p>
                    </div>
                    {canManage && (
                        <Button onClick={openCreate}>
                            <Plus className="mr-2 h-4 w-4" /> New Subject
                        </Button>
                    )}
                </div>

                <div className="flex gap-2">
                    <Input
                        placeholder="Search code or subject name..."
                        value={search}
                        onChange={(e) => setSearch(e.target.value)}
                        className="max-w-xs"
                    />
                    <Button variant="secondary" onClick={applySearch}>
                        <Search className="mr-2 h-4 w-4" /> Search
                    </Button>
                </div>

                <Card>
                    <CardContent className="pt-6">
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Code</TableHead>
                                    <TableHead>Name</TableHead>
                                    <TableHead>Short Name</TableHead>
                                    <TableHead>Credit Hrs</TableHead>
                                    <TableHead>Type</TableHead>
                                    <TableHead>Status</TableHead>
                                    <TableHead className="text-right">
                                        Actions
                                    </TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {subjects.data.map((subject) => (
                                    <TableRow key={subject.id}>
                                        <TableCell className="font-mono font-semibold">
                                            {subject.code}
                                        </TableCell>
                                        <TableCell>{subject.name}</TableCell>
                                        <TableCell>
                                            {subject.short_name ?? '-'}
                                        </TableCell>
                                        <TableCell>
                                            {subject.default_credit_hours ??
                                                '-'}
                                        </TableCell>
                                        <TableCell>
                                            <Badge variant="outline">
                                                {subject.is_project
                                                    ? 'Project'
                                                    : 'Course'}
                                            </Badge>
                                        </TableCell>
                                        <TableCell>
                                            <Badge
                                                variant={
                                                    subject.is_active
                                                        ? 'default'
                                                        : 'secondary'
                                                }
                                            >
                                                {subject.is_active
                                                    ? 'Active'
                                                    : 'Inactive'}
                                            </Badge>
                                        </TableCell>
                                        <TableCell className="space-x-2 text-right">
                                            {canEdit && (
                                                <Button
                                                    size="sm"
                                                    variant="ghost"
                                                    onClick={() =>
                                                        openEdit(subject)
                                                    }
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
                                                            destroySubject.url(
                                                                subject.id,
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
                                {editing ? 'Edit Subject' : 'Create Subject'}
                            </DialogTitle>
                            <DialogDescription>
                                Subject metadata and credit details.
                            </DialogDescription>
                        </DialogHeader>
                        <form onSubmit={submit} className="space-y-4">
                            <div className="grid gap-3 sm:grid-cols-2">
                                <div className="space-y-1">
                                    <Label htmlFor="sub-code">Code</Label>
                                    <Input
                                        id="sub-code"
                                        value={form.data.code}
                                        onChange={(e) =>
                                            form.setData('code', e.target.value)
                                        }
                                        required
                                    />
                                </div>
                                <div className="space-y-1">
                                    <Label htmlFor="sub-short">
                                        Short Name
                                    </Label>
                                    <Input
                                        id="sub-short"
                                        value={form.data.short_name}
                                        onChange={(e) =>
                                            form.setData(
                                                'short_name',
                                                e.target.value,
                                            )
                                        }
                                    />
                                </div>
                            </div>
                            <div className="space-y-1">
                                <Label htmlFor="sub-name">Name</Label>
                                <Input
                                    id="sub-name"
                                    value={form.data.name}
                                    onChange={(e) =>
                                        form.setData('name', e.target.value)
                                    }
                                    required
                                />
                            </div>
                            <div className="space-y-1">
                                <Label htmlFor="sub-credits">
                                    Credit Hours
                                </Label>
                                <Input
                                    id="sub-credits"
                                    type="number"
                                    step="0.5"
                                    value={form.data.default_credit_hours}
                                    onChange={(e) =>
                                        form.setData(
                                            'default_credit_hours',
                                            e.target.value,
                                        )
                                    }
                                />
                            </div>
                            <div className="flex items-center gap-6">
                                <label className="flex items-center gap-2 text-sm">
                                    <Checkbox
                                        checked={form.data.is_project}
                                        onCheckedChange={(c) =>
                                            form.setData(
                                                'is_project',
                                                Boolean(c),
                                            )
                                        }
                                    />
                                    Capstone Project
                                </label>
                                <label className="flex items-center gap-2 text-sm">
                                    <Checkbox
                                        checked={form.data.is_active}
                                        onCheckedChange={(c) =>
                                            form.setData(
                                                'is_active',
                                                Boolean(c),
                                            )
                                        }
                                    />
                                    Active
                                </label>
                            </div>
                            <DialogFooter>
                                <Button
                                    type="submit"
                                    disabled={form.processing}
                                >
                                    Save Subject
                                </Button>
                            </DialogFooter>
                        </form>
                    </DialogContent>
                </Dialog>
            </div>
        </>
    );
}

SubjectsIndex.layout = {
    breadcrumbs: [{ title: 'Subjects', href: subjectsIndex() }],
};
