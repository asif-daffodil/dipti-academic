import { Head, Link, router, useForm } from '@inertiajs/react';
import { Pencil, Plus, Trash2, UserCheck } from 'lucide-react';
import { useState } from 'react';
import { ClassTable } from '@/components/class-table';
import { EmptyState } from '@/components/data-table';
import InputError from '@/components/input-error';
import { SelectField } from '@/components/select-field';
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
import { index as classPlan } from '@/routes/class-plan';
import {
    destroy as destroyClass,
    index as classesIndex,
    store as storeClass,
    update as updateClass,
} from '@/routes/offerings';
import {
    demo as sheetDemo,
    exportMethod as sheetExport,
    importMethod as sheetImport,
    print as sheetPrint,
} from '@/routes/sheets';
import type { EnumOption } from '@/types/academic';
import type { ClassFormValues, ClassListItem } from '@/types/classes';

type Named = { id: number; name: string };

type ClassOptions = {
    batches: Array<{ id: number; label: string }>;
    subjects: Array<Named & { code: string }>;
    semesters: Named[];
    teachers: Named[];
    programs: Array<Named & { code: string }>;
    shifts: EnumOption[];
    statuses: EnumOption[];
};

type Filters = { batch_id: number | null; semester_id: number | null };

type ClassesIndexProps = {
    classes: ClassListItem[];
    filters: Filters;
    options: ClassOptions;
    canManage: boolean;
    canDelete: boolean;
};

const named = (items: Named[]) =>
    items.map((item) => ({ value: item.id, label: item.name }));

const toId = (value: string): number | null => (value ? Number(value) : null);

export default function ClassesIndex({
    classes,
    filters,
    options,
    canManage,
    canDelete,
}: ClassesIndexProps) {
    const [editing, setEditing] = useState<ClassListItem | 'new' | null>(null);
    const query = {
        batch_id: filters.batch_id ?? undefined,
        semester_id: filters.semester_id ?? undefined,
    };

    const applyFilter = (change: Partial<Filters>) => {
        router.get(
            classesIndex.url({
                query: {
                    batch_id: filters.batch_id || undefined,
                    semester_id: filters.semester_id || undefined,
                    ...Object.fromEntries(
                        Object.entries(change).map(([key, value]) => [
                            key,
                            value ?? undefined,
                        ]),
                    ),
                },
            }),
            {},
            { preserveState: true, replace: true },
        );
    };

    const remove = (item: ClassListItem) => {
        if (
            window.confirm(
                `Delete ${item.title} (${item.batch_label})? Its attendance and marks will no longer be shown.`,
            )
        ) {
            router.delete(destroyClass.url(item.id), { preserveScroll: true });
        }
    };

    return (
        <>
            <Head title="Classes" />
            <div className="flex flex-1 flex-col gap-5 p-4 md:p-6">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <h1 className="text-2xl font-semibold">Classes</h1>
                    <SheetTools
                        demoUrl={canManage ? sheetDemo.url('classes') : null}
                        importUrl={
                            canManage ? sheetImport.url('classes') : null
                        }
                        exportUrl={sheetExport.url('classes', { query })}
                        printUrl={sheetPrint.url('classes', { query })}
                        importTitle="Import classes"
                    >
                        {canManage && (
                            <>
                                <Button
                                    size="sm"
                                    variant="outline"
                                    onClick={() => setEditing('new')}
                                >
                                    <Plus /> New class
                                </Button>
                                <Button asChild size="sm">
                                    <Link
                                        href={classPlan({
                                            query: {
                                                batch_id:
                                                    filters.batch_id ??
                                                    undefined,
                                            },
                                        })}
                                    >
                                        <UserCheck /> Assign teachers
                                    </Link>
                                </Button>
                            </>
                        )}
                    </SheetTools>
                </div>

                <div className="flex flex-wrap gap-3">
                    <SelectField
                        className="w-44"
                        label="Batch"
                        placeholder="All batches"
                        value={filters.batch_id}
                        options={options.batches.map((batch) => ({
                            value: batch.id,
                            label: batch.label,
                        }))}
                        onChange={(value) =>
                            applyFilter({ batch_id: toId(value) })
                        }
                    />
                    <SelectField
                        className="w-44"
                        label="Semester"
                        placeholder="All semesters"
                        value={filters.semester_id}
                        options={named(options.semesters)}
                        onChange={(value) =>
                            applyFilter({ semester_id: toId(value) })
                        }
                    />
                </div>

                {classes.length === 0 ? (
                    <EmptyState title="No classes here yet">
                        {canManage
                            ? 'Press Assign teachers, choose the batch and course, and put a teacher on each subject. The classes are made for you.'
                            : 'The academic office will add your classes.'}
                    </EmptyState>
                ) : (
                    <ClassTable
                        classes={classes}
                        renderActions={
                            canManage
                                ? (item) => (
                                      <>
                                          <Button
                                              size="icon"
                                              variant="ghost"
                                              aria-label={`Edit ${item.title}`}
                                              onClick={() => setEditing(item)}
                                          >
                                              <Pencil />
                                          </Button>
                                          {canDelete && (
                                              <Button
                                                  size="icon"
                                                  variant="ghost"
                                                  aria-label={`Delete ${item.title}`}
                                                  onClick={() => remove(item)}
                                              >
                                                  <Trash2 />
                                              </Button>
                                          )}
                                      </>
                                  )
                                : undefined
                        }
                    />
                )}
            </div>

            {editing !== null && (
                <ClassForm
                    item={editing === 'new' ? null : editing}
                    defaults={filters}
                    options={options}
                    onClose={() => setEditing(null)}
                />
            )}
        </>
    );
}

function ClassForm({
    item,
    defaults,
    options,
    onClose,
}: {
    item: ClassListItem | null;
    defaults: Filters;
    options: ClassOptions;
    onClose: () => void;
}) {
    const form = useForm<ClassFormValues>(
        item?.form ?? {
            batch_id: defaults.batch_id,
            semester_id: defaults.semester_id,
            subject_id: null,
            teacher_id: null,
            schedule: '',
            shift: options.shifts[0]?.value ?? '',
            status: 'active',
            program_ids: [],
        },
    );

    const submit = (event: React.FormEvent) => {
        event.preventDefault();
        const settings = { preserveScroll: true, onSuccess: onClose };

        if (item) {
            form.patch(updateClass.url(item.id), settings);
        } else {
            form.post(storeClass.url(), settings);
        }
    };

    const toggleProgram = (id: number, checked: boolean) =>
        form.setData(
            'program_ids',
            checked
                ? [...form.data.program_ids, id]
                : form.data.program_ids.filter((value) => value !== id),
        );

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent className="max-h-[90vh] overflow-y-auto">
                <DialogHeader>
                    <DialogTitle>
                        {item ? 'Edit class' : 'New class'}
                    </DialogTitle>
                    <DialogDescription>
                        For one extra class. Students of the batch are added for
                        you.
                    </DialogDescription>
                </DialogHeader>
                <form onSubmit={submit} className="space-y-4">
                    <div className="grid gap-4 sm:grid-cols-2">
                        <SelectField
                            label="Batch"
                            placeholder="Choose…"
                            required
                            value={form.data.batch_id}
                            options={options.batches.map((batch) => ({
                                value: batch.id,
                                label: batch.label,
                            }))}
                            onChange={(value) =>
                                form.setData('batch_id', toId(value))
                            }
                            error={form.errors.batch_id}
                        />
                        <SelectField
                            label="Semester"
                            placeholder="Choose…"
                            required
                            value={form.data.semester_id}
                            options={named(options.semesters)}
                            onChange={(value) =>
                                form.setData('semester_id', toId(value))
                            }
                            error={form.errors.semester_id}
                        />
                        <SelectField
                            label="Subject"
                            placeholder="Choose…"
                            required
                            value={form.data.subject_id}
                            options={named(options.subjects)}
                            onChange={(value) =>
                                form.setData('subject_id', toId(value))
                            }
                            error={form.errors.subject_id}
                        />
                        <SelectField
                            label="Teacher"
                            placeholder="Choose later"
                            value={form.data.teacher_id}
                            options={named(options.teachers)}
                            onChange={(value) =>
                                form.setData('teacher_id', toId(value))
                            }
                            error={form.errors.teacher_id}
                        />
                        <SelectField
                            label="Shift"
                            required
                            value={form.data.shift}
                            options={options.shifts}
                            onChange={(value) => form.setData('shift', value)}
                            error={form.errors.shift}
                        />
                        {item && (
                            <SelectField
                                label="Status"
                                required
                                value={form.data.status}
                                options={options.statuses}
                                onChange={(value) =>
                                    form.setData('status', value)
                                }
                                error={form.errors.status}
                            />
                        )}
                        <div className="space-y-2 sm:col-span-2">
                            <Label htmlFor="class-schedule">
                                Days and time (optional)
                            </Label>
                            <Input
                                id="class-schedule"
                                placeholder="Sat, Mon, Wed 10:00 AM"
                                value={form.data.schedule ?? ''}
                                onChange={(event) =>
                                    form.setData('schedule', event.target.value)
                                }
                            />
                            <InputError message={form.errors.schedule} />
                        </div>
                    </div>
                    <fieldset className="space-y-2">
                        <legend className="text-sm font-medium">
                            Courses (leave empty for the whole batch)
                        </legend>
                        <div className="flex flex-wrap gap-x-5 gap-y-2">
                            {options.programs.map((program) => (
                                <label
                                    key={program.id}
                                    className="flex items-center gap-2 text-sm"
                                >
                                    <Checkbox
                                        checked={form.data.program_ids.includes(
                                            program.id,
                                        )}
                                        onCheckedChange={(checked) =>
                                            toggleProgram(
                                                program.id,
                                                checked === true,
                                            )
                                        }
                                    />
                                    {program.code}
                                </label>
                            ))}
                        </div>
                        <InputError message={form.errors.program_ids} />
                    </fieldset>
                    <DialogFooter>
                        <Button type="submit" disabled={form.processing}>
                            {item ? 'Save class' : 'Create class'}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

ClassesIndex.layout = {
    breadcrumbs: [{ title: 'Classes', href: classesIndex() }],
};
