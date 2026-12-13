import { Head, Link, router } from '@inertiajs/react';
import { FileSpreadsheet } from 'lucide-react';
import { useState } from 'react';
import { EmptyState } from '@/components/data-table';
import InputError from '@/components/input-error';
import { SelectField } from '@/components/select-field';
import { SheetTools } from '@/components/sheet-tools';
import { Button } from '@/components/ui/button';
import { index as batchesIndex, show as batchShow } from '@/routes/batches';
import {
    plan as savePlan,
    show as batchCourseShow,
} from '@/routes/batches/courses';
import { show as classShow } from '@/routes/offerings';
import { show as courseShow } from '@/routes/programs';
import { index as resultsIndex } from '@/routes/results';
import {
    demo as sheetDemo,
    exportMethod as sheetExport,
    importMethod as sheetImport,
    print as sheetPrint,
} from '@/routes/sheets';

type PlanRow = {
    /** Null for a class whose subject is not on the course's list; its teacher is changed on the class. */
    program_subject_id: number | null;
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

type CoursePlanProps = {
    batch: { id: number; label: string };
    program: { id: number; code: string; name: string };
    teachers: Teacher[];
    plan: PlanRow[];
    studentsCount: number;
    canManage: boolean;
};

export default function BatchCourse(props: CoursePlanProps) {
    const { batch, program, plan, studentsCount, canManage } = props;
    const query = { batch_id: batch.id, program_id: program.id };

    return (
        <>
            <Head title={`${batch.label} ${program.code}`} />
            <div className="flex flex-1 flex-col gap-5 p-4 md:p-6">
                <header className="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h1 className="text-2xl font-semibold">
                            {program.name}
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            {batch.label} · {program.code} · {studentsCount}{' '}
                            {studentsCount === 1 ? 'student' : 'students'}
                        </p>
                    </div>
                    <SheetTools
                        demoUrl={canManage ? sheetDemo.url('classes') : null}
                        importUrl={
                            canManage ? sheetImport.url('classes') : null
                        }
                        importTitle="Import classes with teachers"
                        exportUrl={sheetExport.url('classes', { query })}
                        printUrl={sheetPrint.url('classes', { query })}
                    >
                        <Button asChild size="sm">
                            <Link href={resultsIndex({ query })}>
                                <FileSpreadsheet /> Result
                            </Link>
                        </Button>
                    </SheetTools>
                </header>

                {plan.length === 0 ? (
                    <EmptyState title="This course has no subjects yet">
                        <Button asChild size="sm" className="mt-3">
                            <Link href={courseShow(program.id)}>
                                Add its subjects
                            </Link>
                        </Button>
                    </EmptyState>
                ) : (
                    <PlanForm key={JSON.stringify(plan)} {...props} />
                )}
            </div>
        </>
    );
}

function PlanForm({
    batch,
    program,
    plan,
    teachers,
    canManage,
}: CoursePlanProps) {
    const saved = plan.map((row) => row.class?.teacher_id ?? null);
    const [chosen, setChosen] = useState(saved);
    const [error, setError] = useState<string>();
    const [processing, setProcessing] = useState(false);
    const changed = chosen.some((teacher, index) => teacher !== saved[index]);

    const submit = (event: React.FormEvent) => {
        event.preventDefault();
        router.post(
            savePlan.url([batch.id, program.id]),
            {
                items: plan.flatMap((row, index) =>
                    row.program_subject_id === null
                        ? []
                        : [
                              {
                                  program_subject_id: row.program_subject_id,
                                  offering_id: row.class?.id ?? null,
                                  teacher_id: chosen[index],
                              },
                          ],
                ),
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
                                        {row.class ? (
                                            <Link
                                                href={classShow(row.class.id)}
                                                className="font-medium underline-offset-4 hover:underline"
                                            >
                                                {row.subject}
                                            </Link>
                                        ) : (
                                            <span className="font-medium">
                                                {row.subject}
                                            </span>
                                        )}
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
                                                : `${row.subject_code} · ${canManage ? 'choose a teacher to start' : 'not started'}`}
                                        </span>
                                    </span>
                                    {canManage &&
                                    row.program_subject_id !== null ? (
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
                                                        teacher.id ===
                                                            saved[index],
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
                                    ) : (
                                        <span className="text-muted-foreground sm:w-64">
                                            {teachers.find(
                                                (teacher) =>
                                                    teacher.id === saved[index],
                                            )?.name ?? 'No teacher yet'}
                                        </span>
                                    )}
                                    <span className="w-24 text-right">
                                        {row.class && (
                                            <Button
                                                asChild
                                                size="sm"
                                                variant="outline"
                                            >
                                                <Link
                                                    href={classShow(
                                                        row.class.id,
                                                    )}
                                                >
                                                    Open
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
            {canManage &&
                plan.some((row) => row.program_subject_id === null) && (
                    <p className="text-sm text-muted-foreground">
                        Some subjects are not on the subject list of{' '}
                        {program.code}.{' '}
                        <Link
                            href={courseShow(program.id)}
                            className="text-foreground underline underline-offset-4"
                        >
                            Add them to the course
                        </Link>{' '}
                        to choose their teacher here.
                    </p>
                )}
            <InputError message={error} />
            {canManage &&
                plan.some((row) => row.program_subject_id !== null) && (
                    <Button type="submit" disabled={processing || !changed}>
                        Save teachers
                    </Button>
                )}
        </form>
    );
}

BatchCourse.layout = ({ batch, program }: CoursePlanProps) => ({
    breadcrumbs: [
        { title: 'Batches', href: batchesIndex() },
        { title: batch.label, href: batchShow(batch.id) },
        {
            title: program.code,
            href: batchCourseShow([batch.id, program.id]),
        },
    ],
});
