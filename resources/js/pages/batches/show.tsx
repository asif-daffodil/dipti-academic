import { Head, Link, router } from '@inertiajs/react';
import { FileSpreadsheet, Plus, X } from 'lucide-react';
import { useState } from 'react';
import { DataTable, EmptyState, Td, Th } from '@/components/data-table';
import InputError from '@/components/input-error';
import { SelectField } from '@/components/select-field';
import { SheetTools } from '@/components/sheet-tools';
import { Button } from '@/components/ui/button';
import { index as batchesIndex, show as batchShow } from '@/routes/batches';
import {
    destroy as removeCourse,
    show as batchCourseShow,
    store as addCourse,
} from '@/routes/batches/courses';
import { index as resultsIndex } from '@/routes/results';
import {
    exportMethod as sheetExport,
    print as sheetPrint,
} from '@/routes/sheets';

type BatchCourse = {
    id: number;
    code: string;
    name: string;
    students: number;
    subjects: number;
    with_teacher: number;
    can_remove: boolean;
};

type BatchShowProps = {
    batch: { id: number; label: string };
    courses: BatchCourse[];
    otherCourses: Array<{ id: number; code: string; name: string }>;
    canManage: boolean;
};

export default function BatchShow({
    batch,
    courses,
    otherCourses,
    canManage,
}: BatchShowProps) {
    const [chosen, setChosen] = useState('');
    const [error, setError] = useState<string>();
    const query = { batch_id: batch.id };
    const options = {
        preserveScroll: true,
        onSuccess: () => {
            setChosen('');
            setError(undefined);
        },
        onError: (errors: Record<string, string>) =>
            setError(Object.values(errors)[0]),
    };

    const add = (event: React.FormEvent) => {
        event.preventDefault();
        router.post(addCourse.url(batch.id), { program_id: chosen }, options);
    };

    return (
        <>
            <Head title={batch.label} />
            <div className="flex flex-1 flex-col gap-5 p-4 md:p-6">
                <header className="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h1 className="text-2xl font-semibold">
                            {batch.label}
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            Open a course to see its subjects.
                        </p>
                    </div>
                    <SheetTools
                        exportUrl={sheetExport.url('classes', { query })}
                        printUrl={sheetPrint.url('classes', { query })}
                    >
                        <Button asChild size="sm">
                            <Link href={resultsIndex({ query })}>
                                <FileSpreadsheet /> Batch result
                            </Link>
                        </Button>
                    </SheetTools>
                </header>

                {courses.length === 0 ? (
                    <EmptyState title="No courses in this batch yet">
                        {canManage &&
                            'Choose a course below, then give its subjects a teacher.'}
                    </EmptyState>
                ) : (
                    <DataTable
                        head={
                            <>
                                <Th>Course</Th>
                                <Th className="text-center">Students</Th>
                                <Th className="text-center">Subjects</Th>
                                <Th className="text-center">With teacher</Th>
                                <Th>
                                    <span className="sr-only">Actions</span>
                                </Th>
                            </>
                        }
                    >
                        {courses.map((course) => (
                            <tr key={course.id}>
                                <Td className="min-w-56">
                                    <Link
                                        href={batchCourseShow([
                                            batch.id,
                                            course.id,
                                        ])}
                                        className="font-medium underline-offset-4 hover:underline"
                                    >
                                        {course.name}
                                    </Link>
                                    <span className="block text-xs text-muted-foreground">
                                        {course.code}
                                    </span>
                                </Td>
                                <Td className="text-center tabular-nums">
                                    {course.students}
                                </Td>
                                <Td className="text-center tabular-nums">
                                    {course.subjects}
                                </Td>
                                <Td className="text-center tabular-nums">
                                    {course.with_teacher} of {course.subjects}
                                </Td>
                                <Td>
                                    <div className="flex items-center justify-end gap-1">
                                        {canManage && course.can_remove && (
                                            <Button
                                                size="icon"
                                                variant="ghost"
                                                className="size-8"
                                                aria-label={`Remove ${course.name} from this batch`}
                                                onClick={() =>
                                                    router.delete(
                                                        removeCourse.url([
                                                            batch.id,
                                                            course.id,
                                                        ]),
                                                        options,
                                                    )
                                                }
                                            >
                                                <X />
                                            </Button>
                                        )}
                                        <Button
                                            asChild
                                            size="sm"
                                            variant="outline"
                                        >
                                            <Link
                                                href={batchCourseShow([
                                                    batch.id,
                                                    course.id,
                                                ])}
                                            >
                                                Open subjects
                                            </Link>
                                        </Button>
                                    </div>
                                </Td>
                            </tr>
                        ))}
                    </DataTable>
                )}

                {canManage && otherCourses.length > 0 && (
                    <form
                        onSubmit={add}
                        className="flex flex-wrap items-end gap-3"
                    >
                        <SelectField
                            className="w-full sm:w-96"
                            label="Add a course to this batch"
                            placeholder="Choose a course…"
                            value={chosen}
                            options={otherCourses.map((course) => ({
                                value: course.id,
                                label: `${course.code} – ${course.name}`,
                            }))}
                            onChange={setChosen}
                        />
                        <Button type="submit" disabled={!chosen}>
                            <Plus /> Add course
                        </Button>
                    </form>
                )}
                <InputError message={error} />
            </div>
        </>
    );
}

BatchShow.layout = ({ batch }: BatchShowProps) => ({
    breadcrumbs: [
        { title: 'Batches', href: batchesIndex() },
        { title: batch.label, href: batchShow(batch.id) },
    ],
});
