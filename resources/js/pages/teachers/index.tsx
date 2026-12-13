import { Head, Link, useForm } from '@inertiajs/react';
import { Pencil, Plus, UserCheck } from 'lucide-react';
import { useState } from 'react';
import { DataTable, EmptyState, Td, Th } from '@/components/data-table';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import { SheetTools } from '@/components/sheet-tools';
import { Button } from '@/components/ui/button';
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
import { index as batchesIndex } from '@/routes/batches';
import {
    demo as sheetDemo,
    exportMethod as sheetExport,
    importMethod as sheetImport,
    print as sheetPrint,
} from '@/routes/sheets';
import {
    index as teachersIndex,
    store as storeTeacher,
    update as updateTeacher,
} from '@/routes/teachers';

type Teacher = {
    id: number;
    name: string;
    email: string;
    phone: string | null;
    is_active: boolean;
    classes_count: number;
};

export default function TeachersIndex({
    teachers,
    canManage,
}: {
    teachers: Teacher[];
    canManage: boolean;
}) {
    const [editing, setEditing] = useState<Teacher | 'new' | null>(null);

    return (
        <>
            <Head title="Teachers" />
            <div className="flex flex-1 flex-col gap-5 p-4 md:p-6">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <h1 className="text-2xl font-semibold">Teachers</h1>
                    <SheetTools
                        demoUrl={canManage ? sheetDemo.url('teachers') : null}
                        importUrl={
                            canManage ? sheetImport.url('teachers') : null
                        }
                        importTitle="Import teachers"
                        importFields={[
                            {
                                name: 'password',
                                label: 'Starting password for new teachers',
                                type: 'password',
                                hint: 'Teachers change it after signing in. Existing teachers keep their password.',
                            },
                        ]}
                        exportUrl={sheetExport.url('teachers')}
                        printUrl={sheetPrint.url('teachers')}
                    >
                        {canManage && (
                            <>
                                <Button
                                    size="sm"
                                    variant="outline"
                                    onClick={() => setEditing('new')}
                                >
                                    <Plus /> New teacher
                                </Button>
                                <Button asChild size="sm">
                                    <Link href={batchesIndex()}>
                                        <UserCheck /> Assign teachers
                                    </Link>
                                </Button>
                            </>
                        )}
                    </SheetTools>
                </div>

                {teachers.length === 0 ? (
                    <EmptyState title="No teachers yet">
                        Add a teacher so classes can be assigned to them.
                    </EmptyState>
                ) : (
                    <DataTable
                        head={
                            <>
                                <Th>Name</Th>
                                <Th>Email</Th>
                                <Th>Phone</Th>
                                <Th>Classes</Th>
                                <Th>Sign-in</Th>
                                {canManage && (
                                    <Th>
                                        <span className="sr-only">Actions</span>
                                    </Th>
                                )}
                            </>
                        }
                    >
                        {teachers.map((teacher) => (
                            <tr key={teacher.id} className="hover:bg-muted/40">
                                <Td className="font-medium">{teacher.name}</Td>
                                <Td>{teacher.email}</Td>
                                <Td className="tabular-nums">
                                    {teacher.phone ?? '—'}
                                </Td>
                                <Td className="tabular-nums">
                                    {teacher.classes_count}
                                </Td>
                                <Td>
                                    {teacher.is_active ? 'Allowed' : 'Blocked'}
                                </Td>
                                {canManage && (
                                    <Td className="text-right">
                                        <Button
                                            size="icon"
                                            variant="ghost"
                                            aria-label={`Edit ${teacher.name}`}
                                            onClick={() => setEditing(teacher)}
                                        >
                                            <Pencil />
                                        </Button>
                                    </Td>
                                )}
                            </tr>
                        ))}
                    </DataTable>
                )}
            </div>

            {editing !== null && (
                <TeacherForm
                    teacher={editing === 'new' ? null : editing}
                    onClose={() => setEditing(null)}
                />
            )}
        </>
    );
}

function TeacherForm({
    teacher,
    onClose,
}: {
    teacher: Teacher | null;
    onClose: () => void;
}) {
    const form = useForm({
        name: teacher?.name ?? '',
        email: teacher?.email ?? '',
        phone: teacher?.phone ?? '',
        is_active: teacher?.is_active ?? true,
        password: '',
    });

    const submit = (event: React.FormEvent) => {
        event.preventDefault();
        const settings = { preserveScroll: true, onSuccess: onClose };

        if (teacher) {
            form.patch(updateTeacher.url(teacher.id), settings);
        } else {
            form.post(storeTeacher.url(), settings);
        }
    };

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>
                        {teacher ? 'Edit teacher' : 'New teacher'}
                    </DialogTitle>
                    <DialogDescription>
                        Teachers sign in with this email and only see their own
                        classes.
                    </DialogDescription>
                </DialogHeader>
                <form onSubmit={submit} className="space-y-4">
                    <div className="space-y-2">
                        <Label htmlFor="teacher-name">Full name</Label>
                        <Input
                            id="teacher-name"
                            required
                            value={form.data.name}
                            onChange={(event) =>
                                form.setData('name', event.target.value)
                            }
                        />
                        <InputError message={form.errors.name} />
                    </div>
                    <div className="space-y-2">
                        <Label htmlFor="teacher-email">Email</Label>
                        <Input
                            id="teacher-email"
                            type="email"
                            required
                            value={form.data.email}
                            onChange={(event) =>
                                form.setData('email', event.target.value)
                            }
                        />
                        <InputError message={form.errors.email} />
                    </div>
                    <div className="space-y-2">
                        <Label htmlFor="teacher-phone">Phone</Label>
                        <Input
                            id="teacher-phone"
                            type="tel"
                            value={form.data.phone}
                            onChange={(event) =>
                                form.setData('phone', event.target.value)
                            }
                        />
                        <InputError message={form.errors.phone} />
                    </div>
                    <div className="space-y-2">
                        <Label htmlFor="teacher-password">
                            {teacher
                                ? 'New password (leave empty to keep)'
                                : 'Starting password'}
                        </Label>
                        <PasswordInput
                            id="teacher-password"
                            autoComplete="new-password"
                            required={!teacher}
                            value={form.data.password}
                            onChange={(event) =>
                                form.setData('password', event.target.value)
                            }
                        />
                        <InputError message={form.errors.password} />
                    </div>
                    {teacher && (
                        <label className="flex items-center gap-2 text-sm">
                            <Checkbox
                                checked={form.data.is_active}
                                onCheckedChange={(checked) =>
                                    form.setData('is_active', checked === true)
                                }
                            />
                            This teacher can sign in
                        </label>
                    )}
                    <DialogFooter>
                        <Button type="submit" disabled={form.processing}>
                            {teacher ? 'Save teacher' : 'Add teacher'}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

TeachersIndex.layout = {
    breadcrumbs: [{ title: 'Teachers', href: teachersIndex() }],
};
