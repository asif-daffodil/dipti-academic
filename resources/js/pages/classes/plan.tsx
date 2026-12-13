import { Head, Link, router } from '@inertiajs/react';
import { useState } from 'react';
import { EmptyState } from '@/components/data-table';
import InputError from '@/components/input-error';
import { SelectField } from '@/components/select-field';
import { SheetTools } from '@/components/sheet-tools';
import { Button } from '@/components/ui/button';
import { index as classPlan, store as savePlan } from '@/routes/class-plan';
import { index as classesIndex, show as classShow } from '@/routes/offerings';
import { show as courseShow } from '@/routes/programs';
import {
    demo as sheetDemo,
    exportMethod as sheetExport,
    importMethod as sheetImport,
    print as sheetPrint,
} from '@/routes/sheets';

type PlanRow = {
    program_subject_id: number;
    semester: string;
    subject: string;
    subject_code: string;
    class: {
        id: number;
        teacher_id: number | null;
        shift_label: string;
        shared_with: string;
    } | null;
};

type Teacher = { id: number; name: string; is_active: boolean };

type PlanProps = {
    batches: Array<{ id: number; label: string }>;
    programs: Array<{ id: number; code: string; name: string }>;
    teachers: Teacher[];
    filters: { batch_id: number | null; program_id: number | null };
    plan: PlanRow[] | null;
    studentsCount: number;
};

export default function ClassPlan({
    batches,
    programs,
    teachers,
    filters,
    plan,
    studentsCount,
}: PlanProps) {
    const choose = (change: Partial<Record<keyof typeof filters, string>>) =>
        router.get(
            classPlan.url({
                query: {
                    batch_id: change.batch_id ?? filters.batch_id ?? undefined,
                    program_id:
                        change.program_id ?? filters.program_id ?? undefined,
                },
            }),
        );

    const query = {
        batch_id: filters.batch_id ?? undefined,
        program_id: filters.program_id ?? undefined,
    };

    return (
        <>
            <Head title="Assign teachers" />
            <div className="flex flex-1 flex-col gap-5 p-4 md:p-6">
                <header className="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h1 className="text-2xl font-semibold">
                            Assign teachers
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            Choose the batch and course, then a teacher for each
                            subject.
                        </p>
                    </div>
                    <SheetTools
                        demoUrl={sheetDemo.url('classes')}
                        importUrl={sheetImport.url('classes')}
                        importTitle="Import classes with teachers"
                        exportUrl={sheetExport.url('classes', { query })}
                        printUrl={sheetPrint.url('classes', { query })}
                    />
                </header>

                <div className="flex flex-wrap gap-3">
                    <SelectField
                        className="w-44"
                        label="1. Batch"
                        placeholder="Choose…"
                        value={filters.batch_id}
                        options={batches.map((batch) => ({
                            value: batch.id,
                            label: batch.label,
                        }))}
                        onChange={(value) => choose({ batch_id: value })}
                    />
                    <SelectField
                        className="w-full sm:w-80"
                        label="2. Course"
                        placeholder="Choose…"
                        value={filters.program_id}
                        options={programs.map((program) => ({
                            value: program.id,
                            label: `${program.code} – ${program.name}`,
                        }))}
                        onChange={(value) => choose({ program_id: value })}
                    />
                </div>

                {plan === null || filters.program_id === null ? (
                    <EmptyState title="Choose a batch and a course">
                        The subjects of the course then appear here.
                    </EmptyState>
                ) : plan.length === 0 ? (
                    <EmptyState title="This course has no subjects yet">
                        <Button asChild size="sm" className="mt-3">
                            <Link href={courseShow(filters.program_id)}>
                                Add its subjects
                            </Link>
                        </Button>
                    </EmptyState>
                ) : (
                    <PlanForm
                        key={`${filters.batch_id}-${filters.program_id}-${JSON.stringify(plan)}`}
                        filters={filters}
                        plan={plan}
                        teachers={teachers}
                        studentsCount={studentsCount}
                    />
                )}
            </div>
        </>
    );
}

function PlanForm({
    filters,
    plan,
    teachers,
    studentsCount,
}: Pick<PlanProps, 'filters' | 'teachers' | 'studentsCount'> & {
    plan: PlanRow[];
}) {
    const saved = plan.map((row) => row.class?.teacher_id ?? null);
    const [chosen, setChosen] = useState(saved);
    const [error, setError] = useState<string>();
    const [processing, setProcessing] = useState(false);
    const changed = chosen.some((teacher, index) => teacher !== saved[index]);

    const submit = (event: React.FormEvent) => {
        event.preventDefault();
        router.post(
            savePlan.url(),
            {
                ...filters,
                items: plan.map((row, index) => ({
                    program_subject_id: row.program_subject_id,
                    offering_id: row.class?.id ?? null,
                    teacher_id: chosen[index],
                })),
            },
            {
                preserveScroll: true,
                onStart: () => setProcessing(true),
                onFinish: () => setProcessing(false),
                onError: (errors) => setError(Object.values(errors)[0]),
            },
        );
    };

    const semesters = [...new Set(plan.map((row) => row.semester))];

    return (
        <form onSubmit={submit} className="space-y-5">
            <p className="text-sm">
                {studentsCount === 0
                    ? 'No student of this batch takes this course yet. Students you add later join these classes automatically.'
                    : `${studentsCount} ${studentsCount === 1 ? 'student' : 'students'} of this batch and course join these classes automatically.`}
            </p>
            {semesters.map((semester) => (
                <section
                    key={semester}
                    className="rounded-lg border"
                    aria-label={semester}
                >
                    <h2 className="border-b px-4 py-3 text-sm font-semibold">
                        {semester}
                    </h2>
                    <ul className="divide-y">
                        {plan.map((row, index) =>
                            row.semester !== semester ? null : (
                                <li
                                    key={`${row.program_subject_id}-${row.class?.id ?? 'new'}`}
                                    className="flex flex-wrap items-center gap-x-4 gap-y-2 px-4 py-3 text-sm"
                                >
                                    <span className="min-w-48 flex-1">
                                        <span className="font-medium">
                                            {row.subject}
                                        </span>
                                        <span className="block text-xs text-muted-foreground">
                                            {row.class
                                                ? [
                                                      row.subject_code,
                                                      row.class.shift_label,
                                                      row.class.shared_with &&
                                                          `with ${row.class.shared_with}`,
                                                  ]
                                                      .filter(Boolean)
                                                      .join(' · ')
                                                : `${row.subject_code} · no class yet`}
                                        </span>
                                    </span>
                                    <SelectField
                                        className="w-full sm:w-64"
                                        label={`Teacher of ${row.subject}`}
                                        hideLabel
                                        placeholder="No teacher yet"
                                        value={chosen[index]}
                                        options={teachers
                                            .filter(
                                                (teacher) =>
                                                    teacher.is_active ||
                                                    teacher.id === saved[index],
                                            )
                                            .map((teacher) => ({
                                                value: teacher.id,
                                                label: teacher.name,
                                            }))}
                                        onChange={(value) =>
                                            setChosen((current) =>
                                                current.map((teacher, at) =>
                                                    at === index
                                                        ? value
                                                            ? Number(value)
                                                            : null
                                                        : teacher,
                                                ),
                                            )
                                        }
                                    />
                                    <span className="w-24 text-right">
                                        {row.class && (
                                            <Button
                                                asChild
                                                size="sm"
                                                variant="ghost"
                                            >
                                                <Link
                                                    href={classShow(
                                                        row.class.id,
                                                    )}
                                                >
                                                    Open class
                                                </Link>
                                            </Button>
                                        )}
                                    </span>
                                </li>
                            ),
                        )}
                    </ul>
                </section>
            ))}
            <InputError message={error} />
            <div className="flex flex-wrap items-center gap-3">
                <Button type="submit" disabled={processing || !changed}>
                    Save teachers
                </Button>
                <p className="text-sm text-muted-foreground">
                    Saving makes the class with its Attendance, Mid and Final
                    sheets.
                </p>
            </div>
        </form>
    );
}

ClassPlan.layout = {
    breadcrumbs: [
        { title: 'Classes', href: classesIndex() },
        { title: 'Assign teachers', href: classPlan() },
    ],
};
