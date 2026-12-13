import { Head, Link, router, useForm } from '@inertiajs/react';
import { Pencil, Plus, Search, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { DataTable, EmptyState, Td, Th } from '@/components/data-table';
import InputError from '@/components/input-error';
import { SelectField } from '@/components/select-field';
import { SheetTools } from '@/components/sheet-tools';
import { Button } from '@/components/ui/button';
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
import { Textarea } from '@/components/ui/textarea';
import {
    demo as sheetDemo,
    exportMethod as sheetExport,
    importMethod as sheetImport,
    print as sheetPrint,
} from '@/routes/sheets';
import {
    destroy as destroyStudent,
    show as showStudent,
    store as storeStudent,
    index as studentsIndex,
    update as updateStudent,
} from '@/routes/students';
import type { EnumOption, PaginatedData } from '@/types/academic';

type StudentRow = {
    id: number;
    student_code: string;
    name: string;
    phone: string | null;
    secondary_phone: string | null;
    email: string | null;
    notes: string | null;
    status: string;
    status_label: string;
    batch: string | null;
    program: string | null;
};

type Choices = {
    batches: Array<{ id: number; label: string }>;
    programs: Array<{ id: number; code: string; name: string }>;
    statuses: EnumOption[];
};

type StudentsIndexProps = Choices & {
    students: PaginatedData<StudentRow>;
    filters: { search: string; batch_id: number | null };
    abilities: {
        canCreate: boolean;
        canImport: boolean;
        canUpdate: boolean;
        canDelete: boolean;
        canExport: boolean;
    };
};

export default function StudentsIndex({
    students,
    filters,
    abilities,
    batches,
    programs,
    statuses,
}: StudentsIndexProps) {
    const [search, setSearch] = useState(filters.search);
    const [editing, setEditing] = useState<StudentRow | 'new' | null>(null);
    const query = {
        search: filters.search || undefined,
        batch_id: filters.batch_id ?? undefined,
    };

    const go = (change: { search?: string; batch_id?: string }) =>
        router.get(
            studentsIndex.url({
                query: {
                    search: (change.search ?? filters.search) || undefined,
                    batch_id:
                        (change.batch_id ?? filters.batch_id) || undefined,
                },
            }),
            {},
            { preserveState: true, replace: true },
        );

    const remove = (student: StudentRow) => {
        if (
            window.confirm(
                `Delete ${student.name} (${student.student_code})? The student will no longer appear in any class.`,
            )
        ) {
            router.delete(destroyStudent.url(student.id), {
                preserveScroll: true,
            });
        }
    };

    return (
        <>
            <Head title="Students" />
            <div className="flex flex-1 flex-col gap-5 p-4 md:p-6">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <h1 className="text-2xl font-semibold">Students</h1>
                    <SheetTools
                        demoUrl={
                            abilities.canImport
                                ? sheetDemo.url('students')
                                : null
                        }
                        importUrl={
                            abilities.canImport
                                ? sheetImport.url('students')
                                : null
                        }
                        importTitle="Import students"
                        importHint="Download the demo sheet, fill in one student per row with batch and program, then upload it here."
                        exportUrl={
                            abilities.canExport
                                ? sheetExport.url('students', { query })
                                : null
                        }
                        printUrl={
                            abilities.canExport
                                ? sheetPrint.url('students', { query })
                                : null
                        }
                    >
                        {abilities.canCreate && (
                            <Button size="sm" onClick={() => setEditing('new')}>
                                <Plus /> New student
                            </Button>
                        )}
                    </SheetTools>
                </div>

                <form
                    className="flex flex-wrap items-end gap-3"
                    onSubmit={(event) => {
                        event.preventDefault();
                        go({ search });
                    }}
                >
                    <SelectField
                        className="w-44"
                        label="Batch"
                        placeholder="All batches"
                        value={filters.batch_id}
                        options={batches.map((batch) => ({
                            value: batch.id,
                            label: batch.label,
                        }))}
                        onChange={(value) => go({ batch_id: value })}
                    />
                    <div className="space-y-2">
                        <Label htmlFor="student-search">
                            ID, name or phone
                        </Label>
                        <Input
                            id="student-search"
                            type="search"
                            value={search}
                            onChange={(event) => setSearch(event.target.value)}
                        />
                    </div>
                    <Button type="submit" variant="secondary">
                        <Search /> Search
                    </Button>
                </form>

                {students.data.length === 0 ? (
                    <EmptyState title="No students found">
                        {filters.search || filters.batch_id
                            ? 'Try another batch or search word.'
                            : 'Add a student, or import the whole batch from Excel.'}
                    </EmptyState>
                ) : (
                    <>
                        <DataTable
                            head={
                                <>
                                    <Th>ID</Th>
                                    <Th>Name</Th>
                                    <Th>Batch</Th>
                                    <Th>Course</Th>
                                    <Th>Phone</Th>
                                    <Th>Status</Th>
                                    <Th>
                                        <span className="sr-only">Actions</span>
                                    </Th>
                                </>
                            }
                        >
                            {students.data.map((student) => (
                                <tr
                                    key={student.id}
                                    className="hover:bg-muted/40"
                                >
                                    <Td className="tabular-nums">
                                        {student.student_code}
                                    </Td>
                                    <Td>
                                        <Link
                                            href={showStudent(student.id)}
                                            className="font-medium underline-offset-4 hover:underline"
                                        >
                                            {student.name}
                                        </Link>
                                    </Td>
                                    <Td className="whitespace-nowrap">
                                        {student.batch ?? '—'}
                                    </Td>
                                    <Td>{student.program ?? '—'}</Td>
                                    <Td className="tabular-nums">
                                        {student.phone ?? '—'}
                                    </Td>
                                    <Td>{student.status_label}</Td>
                                    <Td className="text-right whitespace-nowrap">
                                        {abilities.canUpdate && (
                                            <Button
                                                size="icon"
                                                variant="ghost"
                                                aria-label={`Edit ${student.name}`}
                                                onClick={() =>
                                                    setEditing(student)
                                                }
                                            >
                                                <Pencil />
                                            </Button>
                                        )}
                                        {abilities.canDelete && (
                                            <Button
                                                size="icon"
                                                variant="ghost"
                                                aria-label={`Delete ${student.name}`}
                                                onClick={() => remove(student)}
                                            >
                                                <Trash2 />
                                            </Button>
                                        )}
                                    </Td>
                                </tr>
                            ))}
                        </DataTable>
                        <nav
                            aria-label="Pages"
                            className="flex items-center justify-between gap-3 text-sm"
                        >
                            <span className="text-muted-foreground">
                                {students.total} students
                            </span>
                            {students.last_page > 1 && (
                                <span className="flex items-center gap-2">
                                    <PageButton
                                        page={students.current_page - 1}
                                        disabled={students.current_page === 1}
                                        query={query}
                                        label="Previous"
                                    />
                                    <span className="tabular-nums">
                                        {students.current_page} of{' '}
                                        {students.last_page}
                                    </span>
                                    <PageButton
                                        page={students.current_page + 1}
                                        disabled={
                                            students.current_page ===
                                            students.last_page
                                        }
                                        query={query}
                                        label="Next"
                                    />
                                </span>
                            )}
                        </nav>
                    </>
                )}
            </div>

            {editing !== null && (
                <StudentForm
                    student={editing === 'new' ? null : editing}
                    batchId={filters.batch_id}
                    batches={batches}
                    programs={programs}
                    statuses={statuses}
                    onClose={() => setEditing(null)}
                />
            )}
        </>
    );
}

function PageButton({
    page,
    disabled,
    query,
    label,
}: {
    page: number;
    disabled: boolean;
    query: { search?: string; batch_id?: number };
    label: string;
}) {
    return (
        <Button
            size="sm"
            variant="outline"
            disabled={disabled}
            onClick={() =>
                router.get(studentsIndex.url({ query: { ...query, page } }))
            }
        >
            {label}
        </Button>
    );
}

function StudentForm({
    student,
    batchId,
    batches,
    programs,
    statuses,
    onClose,
}: Choices & {
    student: StudentRow | null;
    batchId: number | null;
    onClose: () => void;
}) {
    const form = useForm({
        student_code: student?.student_code ?? '',
        name: student?.name ?? '',
        phone: student?.phone ?? '',
        secondary_phone: student?.secondary_phone ?? '',
        email: student?.email ?? '',
        status: student?.status ?? statuses[0]?.value ?? 'active',
        notes: student?.notes ?? '',
        batch_id: batchId ? String(batchId) : '',
        program_id: '',
    });

    const submit = (event: React.FormEvent) => {
        event.preventDefault();
        const settings = { preserveScroll: true, onSuccess: onClose };

        if (student) {
            form.patch(updateStudent.url(student.id), settings);
        } else {
            form.post(storeStudent.url(), settings);
        }
    };

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent className="max-h-[90vh] overflow-y-auto">
                <DialogHeader>
                    <DialogTitle>
                        {student ? 'Edit student' : 'New student'}
                    </DialogTitle>
                    <DialogDescription>
                        {student
                            ? 'To move a student to another batch, use More, then Batch transfer.'
                            : 'The student joins every class of the chosen batch and course.'}
                    </DialogDescription>
                </DialogHeader>
                <form onSubmit={submit} className="space-y-4">
                    <div className="grid gap-4 sm:grid-cols-2">
                        <TextField
                            label="Student ID"
                            value={form.data.student_code}
                            onChange={(value) =>
                                form.setData('student_code', value)
                            }
                            error={form.errors.student_code}
                            required
                        />
                        <TextField
                            label="Full name"
                            value={form.data.name}
                            onChange={(value) => form.setData('name', value)}
                            error={form.errors.name}
                            required
                        />
                        {!student && (
                            <>
                                <SelectField
                                    label="Batch"
                                    placeholder="Choose…"
                                    required
                                    value={form.data.batch_id}
                                    options={batches.map((batch) => ({
                                        value: batch.id,
                                        label: batch.label,
                                    }))}
                                    onChange={(value) =>
                                        form.setData('batch_id', value)
                                    }
                                    error={form.errors.batch_id}
                                />
                                <SelectField
                                    label="Course"
                                    placeholder="Choose…"
                                    required
                                    value={form.data.program_id}
                                    options={programs.map((program) => ({
                                        value: program.id,
                                        label: `${program.code} (${program.name})`,
                                    }))}
                                    onChange={(value) =>
                                        form.setData('program_id', value)
                                    }
                                    error={form.errors.program_id}
                                />
                            </>
                        )}
                        <TextField
                            label="Phone"
                            type="tel"
                            placeholder="01XXXXXXXXX"
                            value={form.data.phone}
                            onChange={(value) => form.setData('phone', value)}
                            error={form.errors.phone}
                        />
                        <TextField
                            label="Second phone"
                            type="tel"
                            value={form.data.secondary_phone}
                            onChange={(value) =>
                                form.setData('secondary_phone', value)
                            }
                            error={form.errors.secondary_phone}
                        />
                        <TextField
                            label="Email"
                            type="email"
                            value={form.data.email}
                            onChange={(value) => form.setData('email', value)}
                            error={form.errors.email}
                        />
                        <SelectField
                            label="Status"
                            required
                            value={form.data.status}
                            options={statuses}
                            onChange={(value) => form.setData('status', value)}
                            error={form.errors.status}
                        />
                    </div>
                    <div className="space-y-2">
                        <Label htmlFor="student-notes">Notes</Label>
                        <Textarea
                            id="student-notes"
                            value={form.data.notes}
                            onChange={(event) =>
                                form.setData('notes', event.target.value)
                            }
                        />
                        <InputError message={form.errors.notes} />
                    </div>
                    <DialogFooter>
                        <Button type="submit" disabled={form.processing}>
                            {student ? 'Save student' : 'Add student'}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

function TextField({
    label,
    value,
    onChange,
    error,
    ...input
}: {
    label: string;
    value: string;
    onChange: (value: string) => void;
    error?: string;
} & Omit<React.ComponentProps<typeof Input>, 'onChange' | 'value'>) {
    const id = `student-${label.toLowerCase().replace(/\s+/g, '-')}`;

    return (
        <div className="space-y-2">
            <Label htmlFor={id}>{label}</Label>
            <Input
                id={id}
                value={value}
                onChange={(event) => onChange(event.target.value)}
                {...input}
            />
            <InputError message={error} />
        </div>
    );
}

StudentsIndex.layout = {
    breadcrumbs: [{ title: 'Students', href: studentsIndex() }],
};
