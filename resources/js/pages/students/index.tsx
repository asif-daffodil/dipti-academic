import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { Eye, Pencil, Plus, Search, Trash2, Upload } from 'lucide-react';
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
import { index as rosterImportsIndex } from '@/routes/roster-imports';
import {
    destroy as destroyStudent,
    show as showStudent,
    store as storeStudent,
    index as studentsIndex,
    update as updateStudent,
} from '@/routes/students';
import type { EnumOption, PaginatedData } from '@/types/academic';

type StudentListRow = {
    id: number;
    student_code: string;
    name: string;
    phone: string | null;
    secondary_phone: string | null;
    email: string | null;
    status: string;
    notes: string | null;
    enrollments?: Array<{
        id: number;
        status: string;
        batch?: { label: string } | null;
        program?: { code: string } | null;
    }>;
};

export default function StudentsIndex({
    students,
    filters,
    statuses,
}: {
    students: PaginatedData<StudentListRow>;
    filters: { search: string; status: string };
    statuses: EnumOption[];
}) {
    const { auth } = usePage().props;
    const canCreate = auth.can?.createStudents ?? false;
    const canImport = auth.can?.importRoster ?? false;
    const isReadOnly = auth.can?.isReadOnly ?? false;
    const canEdit = !isReadOnly && auth.user?.role !== 'teacher';

    const [search, setSearch] = useState(filters.search);
    const [status, setStatus] = useState(filters.status || 'all');
    const [dialogOpen, setDialogOpen] = useState(false);
    const [editing, setEditing] = useState<StudentListRow | null>(null);

    const form = useForm({
        student_code: '',
        name: '',
        phone: '',
        secondary_phone: '',
        email: '',
        status: statuses[0]?.value ?? 'active',
        notes: '',
    });

    const applyFilter = () => {
        router.get(
            studentsIndex.url({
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

    const openEdit = (student: StudentListRow) => {
        setEditing(student);
        form.setData({
            student_code: student.student_code,
            name: student.name,
            phone: student.phone ?? '',
            secondary_phone: student.secondary_phone ?? '',
            email: student.email ?? '',
            status: student.status,
            notes: student.notes ?? '',
        });
        setDialogOpen(true);
    };

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        if (editing) {
            form.patch(updateStudent.url(editing.id), {
                onSuccess: () => setDialogOpen(false),
            });
        } else {
            form.post(storeStudent.url(), {
                onSuccess: () => setDialogOpen(false),
            });
        }
    };

    return (
        <>
            <Head title="Students" />
            <div className="flex flex-1 flex-col gap-6 p-4 md:p-6">
                <div className="flex flex-wrap items-center justify-between gap-4">
                    <div>
                        <h1 className="text-2xl font-semibold">Students</h1>
                        <p className="text-sm text-muted-foreground">
                            Student registry with normalized 01XXXXXXXXX contact
                            numbers and enrollment history.
                        </p>
                    </div>
                    <div className="flex gap-2">
                        {canImport && (
                            <Button asChild variant="outline">
                                <Link href={rosterImportsIndex()}>
                                    <Upload className="mr-2 h-4 w-4" /> Roster
                                    Import
                                </Link>
                            </Button>
                        )}
                        {canCreate && (
                            <Button onClick={openCreate}>
                                <Plus className="mr-2 h-4 w-4" /> New Student
                            </Button>
                        )}
                    </div>
                </div>

                <div className="flex flex-wrap gap-3">
                    <Input
                        placeholder="Search ID, name, or phone..."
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
                                    <TableHead>Student ID</TableHead>
                                    <TableHead>Name</TableHead>
                                    <TableHead>Phone</TableHead>
                                    <TableHead>Enrollments</TableHead>
                                    <TableHead>Status</TableHead>
                                    <TableHead className="text-right">
                                        Actions
                                    </TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {students.data.map((student) => (
                                    <TableRow key={student.id}>
                                        <TableCell className="font-mono font-semibold">
                                            {student.student_code}
                                        </TableCell>
                                        <TableCell>{student.name}</TableCell>
                                        <TableCell className="font-mono text-xs">
                                            {student.phone ?? '-'}
                                        </TableCell>
                                        <TableCell>
                                            <div className="flex flex-wrap gap-1">
                                                {(
                                                    student.enrollments ?? []
                                                ).map((enr) => (
                                                    <Badge
                                                        key={enr.id}
                                                        variant="outline"
                                                    >
                                                        {enr.program?.code} •{' '}
                                                        {enr.batch?.label} (
                                                        {enr.status})
                                                    </Badge>
                                                ))}
                                            </div>
                                        </TableCell>
                                        <TableCell>
                                            <Badge variant="secondary">
                                                {student.status.toUpperCase()}
                                            </Badge>
                                        </TableCell>
                                        <TableCell className="space-x-1 text-right">
                                            <Button
                                                asChild
                                                size="sm"
                                                variant="ghost"
                                            >
                                                <Link
                                                    href={showStudent(
                                                        student.id,
                                                    )}
                                                >
                                                    <Eye className="h-4 w-4" />
                                                </Link>
                                            </Button>
                                            {canEdit && (
                                                <Button
                                                    size="sm"
                                                    variant="ghost"
                                                    onClick={() =>
                                                        openEdit(student)
                                                    }
                                                >
                                                    <Pencil className="h-4 w-4" />
                                                </Button>
                                            )}
                                            {canCreate && (
                                                <Button
                                                    size="sm"
                                                    variant="ghost"
                                                    onClick={() =>
                                                        router.delete(
                                                            destroyStudent.url(
                                                                student.id,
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
                                {editing ? 'Edit Student' : 'Create Student'}
                            </DialogTitle>
                            <DialogDescription>
                                Phone numbers are normalized to 01XXXXXXXXX.
                            </DialogDescription>
                        </DialogHeader>
                        <form onSubmit={submit} className="space-y-4">
                            <div className="grid gap-3 sm:grid-cols-2">
                                <div className="space-y-1">
                                    <Label htmlFor="stu-code">Student ID</Label>
                                    <Input
                                        id="stu-code"
                                        value={form.data.student_code}
                                        onChange={(e) =>
                                            form.setData(
                                                'student_code',
                                                e.target.value,
                                            )
                                        }
                                        required
                                    />
                                    {form.errors.student_code && (
                                        <p className="text-xs text-destructive">
                                            {form.errors.student_code}
                                        </p>
                                    )}
                                </div>
                                <div className="space-y-1">
                                    <Label htmlFor="stu-status">Status</Label>
                                    <Select
                                        value={form.data.status}
                                        onValueChange={(v) =>
                                            form.setData('status', v)
                                        }
                                    >
                                        <SelectTrigger id="stu-status">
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
                            <div className="space-y-1">
                                <Label htmlFor="stu-name">Full Name</Label>
                                <Input
                                    id="stu-name"
                                    value={form.data.name}
                                    onChange={(e) =>
                                        form.setData('name', e.target.value)
                                    }
                                    required
                                />
                            </div>
                            <div className="grid gap-3 sm:grid-cols-2">
                                <div className="space-y-1">
                                    <Label htmlFor="stu-phone">Phone</Label>
                                    <Input
                                        id="stu-phone"
                                        placeholder="017XXXXXXXX"
                                        value={form.data.phone}
                                        onChange={(e) =>
                                            form.setData(
                                                'phone',
                                                e.target.value,
                                            )
                                        }
                                    />
                                    {form.errors.phone && (
                                        <p className="text-xs text-destructive">
                                            {form.errors.phone}
                                        </p>
                                    )}
                                </div>
                                <div className="space-y-1">
                                    <Label htmlFor="stu-email">Email</Label>
                                    <Input
                                        id="stu-email"
                                        type="email"
                                        value={form.data.email}
                                        onChange={(e) =>
                                            form.setData(
                                                'email',
                                                e.target.value,
                                            )
                                        }
                                    />
                                </div>
                            </div>
                            <div className="space-y-1">
                                <Label htmlFor="stu-notes">Notes</Label>
                                <Textarea
                                    id="stu-notes"
                                    value={form.data.notes}
                                    onChange={(e) =>
                                        form.setData('notes', e.target.value)
                                    }
                                />
                            </div>
                            <DialogFooter>
                                <Button
                                    type="submit"
                                    disabled={form.processing}
                                >
                                    Save Student
                                </Button>
                            </DialogFooter>
                        </form>
                    </DialogContent>
                </Dialog>
            </div>
        </>
    );
}

StudentsIndex.layout = {
    breadcrumbs: [{ title: 'Students', href: studentsIndex() }],
};
