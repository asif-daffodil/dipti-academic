import { Head, Link, router, usePage } from '@inertiajs/react';
import { ArrowLeft, UserCheck, X } from 'lucide-react';
import { useState } from 'react';
import { EmptyState } from '@/components/data-table';
import { SelectField } from '@/components/select-field';
import { SheetTools } from '@/components/sheet-tools';
import { Button } from '@/components/ui/button';
import { index as batchesIndex } from '@/routes/batches';
import { index as programsIndex } from '@/routes/programs';
import {
    destroy as removeSubject,
    store as addSubject,
} from '@/routes/programs/subjects';
import {
    demo as sheetDemo,
    exportMethod as sheetExport,
    importMethod as sheetImport,
    print as sheetPrint,
} from '@/routes/sheets';

type CourseSubject = {
    id: number;
    subject_id: number;
    semester_id: number;
    code: string;
    name: string;
};

type SubjectOption = { id: number; code: string; name: string };

type CourseProps = {
    program: { id: number; code: string; name: string };
    subjects: CourseSubject[];
    semesters: Array<{ id: number; name: string }>;
    subjectOptions: SubjectOption[];
};

export default function CourseShow({
    program,
    subjects,
    semesters,
    subjectOptions,
}: CourseProps) {
    const { auth } = usePage().props;
    const canEdit = auth.can?.editCatalog ?? false;
    const canImport = auth.can?.manageCatalog ?? false;
    const query = { program_id: program.id };

    return (
        <>
            <Head title={`${program.code} subjects`} />
            <div className="flex flex-1 flex-col gap-5 p-4 md:p-6">
                <header className="space-y-3">
                    <Button asChild size="sm" variant="ghost" className="-ml-3">
                        <Link href={programsIndex()}>
                            <ArrowLeft /> All courses
                        </Link>
                    </Button>
                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <div>
                            <h1 className="text-2xl font-semibold">
                                {program.name}
                            </h1>
                            <p className="text-sm text-muted-foreground">
                                {program.code} · {subjects.length}{' '}
                                {subjects.length === 1 ? 'subject' : 'subjects'}
                            </p>
                        </div>
                        <SheetTools
                            demoUrl={
                                canImport
                                    ? sheetDemo.url('course-subjects')
                                    : null
                            }
                            importUrl={
                                canImport
                                    ? sheetImport.url('course-subjects')
                                    : null
                            }
                            importTitle="Import course subjects"
                            importHint="One sheet can hold the subjects of every course. A new subject code is added to the Subjects list too."
                            exportUrl={sheetExport.url('course-subjects', {
                                query,
                            })}
                            printUrl={sheetPrint.url('course-subjects', {
                                query,
                            })}
                        >
                            {auth.can?.manageOfferings && (
                                <Button asChild size="sm">
                                    <Link href={batchesIndex()}>
                                        <UserCheck /> Assign teachers in a batch
                                    </Link>
                                </Button>
                            )}
                        </SheetTools>
                    </div>
                </header>

                {semesters.length === 0 ? (
                    <EmptyState title="No semesters yet">
                        Add the semesters in Setup first, then choose their
                        subjects here.
                    </EmptyState>
                ) : (
                    <div className="grid items-start gap-4 lg:grid-cols-2">
                        {semesters.map((semester) => (
                            <SemesterSubjects
                                key={semester.id}
                                programId={program.id}
                                semester={semester}
                                subjects={subjects.filter(
                                    (item) => item.semester_id === semester.id,
                                )}
                                subjectOptions={subjectOptions}
                                canEdit={canEdit}
                            />
                        ))}
                    </div>
                )}
            </div>
        </>
    );
}

function SemesterSubjects({
    programId,
    semester,
    subjects,
    subjectOptions,
    canEdit,
}: {
    programId: number;
    semester: { id: number; name: string };
    subjects: CourseSubject[];
    subjectOptions: SubjectOption[];
    canEdit: boolean;
}) {
    const [error, setError] = useState<string>();
    const added = new Set(subjects.map((item) => item.subject_id));

    const add = (subjectId: string) => {
        if (subjectId === '') {
            return;
        }

        setError(undefined);
        router.post(
            addSubject.url(programId),
            { semester_id: semester.id, subject_id: Number(subjectId) },
            {
                preserveScroll: true,
                onError: (errors) => setError(Object.values(errors)[0]),
            },
        );
    };

    return (
        <section
            className="rounded-lg border"
            aria-labelledby={`semester-${semester.id}`}
        >
            <h2
                id={`semester-${semester.id}`}
                className="border-b px-4 py-3 text-sm font-semibold"
            >
                {semester.name}
            </h2>
            {subjects.length === 0 ? (
                <p className="px-4 py-4 text-sm text-muted-foreground">
                    No subjects in this semester.
                </p>
            ) : (
                <ol className="divide-y">
                    {subjects.map((item, index) => (
                        <li
                            key={item.id}
                            className="flex items-center gap-3 px-4 py-2 text-sm"
                        >
                            <span className="w-5 text-muted-foreground tabular-nums">
                                {index + 1}
                            </span>
                            <span className="flex-1">
                                <span className="font-medium">{item.name}</span>{' '}
                                <span className="text-muted-foreground">
                                    {item.code}
                                </span>
                            </span>
                            {canEdit && (
                                <Button
                                    size="icon"
                                    variant="ghost"
                                    aria-label={`Remove ${item.name} from ${semester.name}`}
                                    onClick={() =>
                                        router.delete(
                                            removeSubject.url([
                                                programId,
                                                item.id,
                                            ]),
                                            { preserveScroll: true },
                                        )
                                    }
                                >
                                    <X />
                                </Button>
                            )}
                        </li>
                    ))}
                </ol>
            )}
            {canEdit && (
                <div className="border-t p-4">
                    <SelectField
                        key={subjects.length}
                        label={`Add a subject to ${semester.name}`}
                        placeholder="Choose a subject…"
                        value={null}
                        options={subjectOptions
                            .filter((subject) => !added.has(subject.id))
                            .map((subject) => ({
                                value: subject.id,
                                label: `${subject.name} (${subject.code})`,
                            }))}
                        onChange={add}
                        error={error}
                    />
                </div>
            )}
        </section>
    );
}

CourseShow.layout = {
    breadcrumbs: [{ title: 'Courses', href: programsIndex() }],
};
