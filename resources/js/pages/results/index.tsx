import { Head, Link, router, usePage } from '@inertiajs/react';
import { BadgeCheck } from 'lucide-react';
import { useState } from 'react';
import { EmptyState } from '@/components/data-table';
import { SelectField } from '@/components/select-field';
import { SheetStatus } from '@/components/sheet-status';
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
import { cn } from '@/lib/utils';
import { show as batchCourseShow } from '@/routes/batches/courses';
import { edit as marksEdit } from '@/routes/marks';
import { index as resultsIndex } from '@/routes/results';
import {
    demo as resultDemo,
    exportMethod as resultExport,
    importMethod as resultImport,
    print as resultPrint,
    publish as resultPublish,
} from '@/routes/results/sheet';
import { show as studentShow } from '@/routes/students';

type ResultSheet = {
    title: string;
    subjects: Array<{
        offering_id: number;
        code: string;
        name: string;
        semester: string;
    }>;
    rows: Array<{
        student_id: number;
        student_code: string;
        student_name: string;
        cells: Array<{ total: number | null; grade: string }>;
        grand_total: number;
        average: number;
        grade: string;
        status: string;
        reasons: string[];
    }>;
    missing: Array<{ subject: string; semester: string }>;
    pending: Array<{
        offering_id: number;
        subject: string;
        semester: string;
        teacher: string;
        label: string;
    }>;
    summary: {
        students: number;
        passed: number;
        failed: number;
        other: number;
    };
};

type CourseResult = {
    /** Null only for a batch whose classes belong to no course. */
    program: { id: number; code: string; name: string } | null;
    sheet: ResultSheet;
    published: { id: number; version: number; published_at: string } | null;
};

type ResultsProps = {
    batches: Array<{ id: number; label: string }>;
    programs: Array<{ id: number; code: string; name: string }>;
    semesters: Array<{ id: number; name: string }>;
    filters: {
        batch_id: number | null;
        program_id: number | null;
        semester_id: number | null;
    };
    results: CourseResult[];
    abilities: { canImport: boolean; canPublish: boolean };
};

export default function ResultsIndex({
    batches,
    programs,
    semesters,
    filters,
    results,
    abilities,
}: ResultsProps) {
    const [publishing, setPublishing] = useState<CourseResult | null>(null);
    const query = {
        batch_id: filters.batch_id ?? undefined,
        program_id: filters.program_id ?? undefined,
        semester_id: filters.semester_id ?? undefined,
    };

    const choose = (change: Partial<Record<keyof typeof query, string>>) =>
        router.get(
            resultsIndex.url({
                query: {
                    ...query,
                    ...Object.fromEntries(
                        Object.entries(change).map(([key, value]) => [
                            key,
                            value || undefined,
                        ]),
                    ),
                },
            }),
        );

    const canImport =
        abilities.canImport &&
        results.some(({ sheet }) => sheet.pending.length > 0);

    return (
        <>
            <Head title="Results" />
            <div className="flex flex-1 flex-col gap-5 p-4 md:p-6">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <h1 className="text-2xl font-semibold">Results</h1>
                    {results.length > 0 && (
                        <SheetTools
                            demoUrl={
                                canImport ? resultDemo.url({ query }) : null
                            }
                            importUrl={
                                canImport ? resultImport.url({ query }) : null
                            }
                            importTitle="Import all Final marks"
                            importHint="The demo workbook has one worksheet for each open class. Fill it in and upload it once."
                            exportUrl={resultExport.url({ query })}
                            printUrl={resultPrint.url({ query })}
                        />
                    )}
                </div>

                <div className="flex flex-wrap gap-3">
                    <SelectField
                        className="w-44"
                        label="Batch"
                        value={filters.batch_id}
                        options={batches.map((batch) => ({
                            value: batch.id,
                            label: batch.label,
                        }))}
                        onChange={(value) =>
                            choose({ batch_id: value, program_id: '' })
                        }
                    />
                    <SelectField
                        className="w-full sm:w-72"
                        label="Course"
                        placeholder="Whole batch"
                        value={filters.program_id}
                        options={programs.map((program) => ({
                            value: program.id,
                            label: `${program.code} – ${program.name}`,
                        }))}
                        onChange={(value) => choose({ program_id: value })}
                    />
                    <SelectField
                        className="w-52"
                        label="Result of"
                        placeholder="Full course (final result)"
                        value={filters.semester_id}
                        options={semesters.map((semester) => ({
                            value: semester.id,
                            label: semester.name,
                        }))}
                        onChange={(value) => choose({ semester_id: value })}
                    />
                </div>

                {results.length === 0 ? (
                    <EmptyState title="No classes for this choice">
                        Choose another batch, course or semester, or add its
                        classes first.
                    </EmptyState>
                ) : (
                    results.map((item) => (
                        <CourseResultSection
                            key={item.program?.id ?? 0}
                            item={item}
                            batchId={filters.batch_id}
                            showSemester={filters.semester_id === null}
                            onPublish={
                                abilities.canPublish &&
                                filters.semester_id !== null
                                    ? () => setPublishing(item)
                                    : null
                            }
                        />
                    ))
                )}
            </div>

            {publishing && (
                <PublishDialog
                    batchId={filters.batch_id}
                    programId={publishing.program?.id ?? null}
                    semesterId={filters.semester_id}
                    isRepublish={publishing.published !== null}
                    onClose={() => setPublishing(null)}
                />
            )}
        </>
    );
}

/**
 * The result of one course of the batch, with what is still missing from it.
 */
function CourseResultSection({
    item: { program, sheet, published },
    batchId,
    showSemester,
    onPublish,
}: {
    item: CourseResult;
    batchId: number | null;
    showSemester: boolean;
    onPublish: (() => void) | null;
}) {
    const { auth } = usePage().props;
    const isComplete =
        sheet.rows.length > 0 &&
        sheet.pending.length === 0 &&
        sheet.missing.length === 0;

    return (
        <section
            className="space-y-4 border-t pt-5"
            aria-label={program?.name ?? 'Whole batch'}
        >
            <div className="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h2 className="text-lg font-semibold">
                        {program?.name ?? 'Whole batch'}
                    </h2>
                    {published && (
                        <p className="text-sm text-muted-foreground">
                            Published on {published.published_at}. Transcripts
                            and certificates use this copy.
                        </p>
                    )}
                </div>
                {onPublish && isComplete && (
                    <Button size="sm" onClick={onPublish}>
                        <BadgeCheck />
                        {published ? 'Publish again' : 'Publish'}
                    </Button>
                )}
            </div>

            {sheet.missing.length > 0 && (
                <div className="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-amber-600/40 bg-amber-500/10 px-4 py-3 text-sm">
                    <p>
                        <strong>No class yet for:</strong>{' '}
                        {sheet.missing
                            .map(
                                (subject) =>
                                    `${subject.subject} (${subject.semester})`,
                            )
                            .join(', ')}
                    </p>
                    {auth.can?.manageOfferings && batchId && program && (
                        <Button asChild size="sm" variant="outline">
                            <Link href={batchCourseShow([batchId, program.id])}>
                                Assign teachers
                            </Link>
                        </Button>
                    )}
                </div>
            )}

            {sheet.pending.length > 0 && (
                <PendingSheets pending={sheet.pending} />
            )}
            {sheet.subjects.length === 0 ? (
                <p className="text-sm text-muted-foreground">
                    The result appears here as soon as the office accepts a
                    Final sheet.
                </p>
            ) : (
                <ResultTable result={sheet} showSemester={showSemester} />
            )}
        </section>
    );
}

function PendingSheets({ pending }: { pending: ResultSheet['pending'] }) {
    return (
        <div className="rounded-lg border">
            <h3 className="border-b px-4 py-3 text-sm font-semibold">
                Waiting for {pending.length} Final{' '}
                {pending.length === 1 ? 'sheet' : 'sheets'}
            </h3>
            <ul className="divide-y">
                {pending.map((item) => (
                    <li
                        key={item.offering_id}
                        className="flex flex-wrap items-center gap-x-4 gap-y-1 px-4 py-2.5 text-sm"
                    >
                        <span className="min-w-48 flex-1">
                            <span className="font-medium">{item.subject}</span>{' '}
                            <span className="text-muted-foreground">
                                {item.semester} · {item.teacher}
                            </span>
                        </span>
                        <SheetStatus label={item.label} />
                        <Button asChild size="sm" variant="outline">
                            <Link href={marksEdit(item.offering_id)}>
                                {item.label === 'Submitted'
                                    ? 'Check and accept'
                                    : 'Open sheet'}
                            </Link>
                        </Button>
                    </li>
                ))}
            </ul>
        </div>
    );
}

function ResultTable({
    result,
    showSemester,
}: {
    result: ResultSheet;
    showSemester: boolean;
}) {
    const { summary } = result;

    return (
        <div className="space-y-3">
            <div className="flex flex-wrap items-baseline justify-between gap-2">
                <h3 className="text-sm font-semibold">
                    {result.title}
                    {(result.pending.length > 0 || result.missing.length > 0) &&
                        ' (not complete yet)'}
                </h3>
                <p className="text-sm text-muted-foreground tabular-nums">
                    {summary.students} students · {summary.passed} passed ·{' '}
                    {summary.failed} failed
                    {summary.other > 0 && ` · ${summary.other} DO/BT/ENA`}
                </p>
            </div>
            <div className="overflow-x-auto rounded-lg border">
                <table className="w-full text-sm">
                    <thead className="bg-muted/60 text-xs">
                        <tr>
                            <th
                                scope="col"
                                className="sticky left-0 z-10 min-w-44 bg-muted px-3 py-2 text-left font-medium"
                            >
                                Student
                            </th>
                            {result.subjects.map((subject) => (
                                <th
                                    key={subject.offering_id}
                                    scope="col"
                                    className="min-w-28 px-2 py-2 text-center font-medium"
                                >
                                    {subject.name}
                                    {showSemester && (
                                        <span className="block font-normal text-muted-foreground">
                                            {subject.semester}
                                        </span>
                                    )}
                                </th>
                            ))}
                            <th scope="col" className="px-3 py-2 font-medium">
                                Grand total
                            </th>
                            <th scope="col" className="px-3 py-2 font-medium">
                                Average
                            </th>
                            <th scope="col" className="px-3 py-2 font-medium">
                                Grade
                            </th>
                            <th scope="col" className="px-3 py-2 font-medium">
                                Status
                            </th>
                        </tr>
                    </thead>
                    <tbody className="divide-y">
                        {result.rows.map((row) => (
                            <tr key={row.student_id}>
                                <th
                                    scope="row"
                                    className="sticky left-0 z-10 bg-background px-3 py-2 text-left font-medium"
                                >
                                    <Link
                                        href={studentShow(row.student_id)}
                                        className="underline-offset-4 hover:underline"
                                    >
                                        {row.student_name}
                                    </Link>
                                    <span className="block text-xs font-normal text-muted-foreground tabular-nums">
                                        {row.student_code}
                                    </span>
                                </th>
                                {row.cells.map((cell, index) => (
                                    <td
                                        key={result.subjects[index].offering_id}
                                        className="px-2 text-center tabular-nums"
                                    >
                                        {cell.total ?? '—'}
                                        <span className="ml-2 text-muted-foreground">
                                            {cell.grade !== '-' && cell.grade}
                                        </span>
                                    </td>
                                ))}
                                <td className="px-3 text-center font-semibold tabular-nums">
                                    {row.grand_total}
                                </td>
                                <td className="px-3 text-center tabular-nums">
                                    {row.average.toFixed(2)}
                                </td>
                                <td className="px-3 text-center font-medium">
                                    {row.grade}
                                </td>
                                <td
                                    title={row.reasons.join(', ') || undefined}
                                    className={cn(
                                        'px-3 text-center font-semibold',
                                        row.status === 'PASS' &&
                                            'text-emerald-700 dark:text-emerald-400',
                                        row.status === 'FAIL' &&
                                            'text-red-700 dark:text-red-400',
                                    )}
                                >
                                    {row.status}
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
        </div>
    );
}

function PublishDialog({
    batchId,
    programId,
    semesterId,
    isRepublish,
    onClose,
}: {
    batchId: number | null;
    programId: number | null;
    semesterId: number | null;
    isRepublish: boolean;
    onClose: () => void;
}) {
    const [reason, setReason] = useState('');
    const [error, setError] = useState<string | null>(null);
    const [processing, setProcessing] = useState(false);

    const publish = () =>
        router.post(
            resultPublish.url(),
            {
                batch_id: batchId,
                program_id: programId,
                semester_id: semesterId,
                reason: reason || null,
            },
            {
                onStart: () => setProcessing(true),
                onFinish: () => setProcessing(false),
                onSuccess: onClose,
                onError: (errors) => setError(Object.values(errors)[0]),
            },
        );

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Publish this semester result?</DialogTitle>
                    <DialogDescription>
                        Transcripts and certificates are made from the published
                        copy. If a mark changes later, publish again.
                    </DialogDescription>
                </DialogHeader>
                {isRepublish && (
                    <div className="space-y-2">
                        <Label htmlFor="publish-reason">
                            Why are you publishing it again?
                        </Label>
                        <Input
                            id="publish-reason"
                            value={reason}
                            maxLength={500}
                            onChange={(event) => setReason(event.target.value)}
                        />
                    </div>
                )}
                {error && (
                    <p role="alert" className="text-sm text-destructive">
                        {error}
                    </p>
                )}
                <DialogFooter>
                    <Button
                        onClick={publish}
                        disabled={processing || (isRepublish && !reason.trim())}
                    >
                        {processing ? 'Publishing…' : 'Publish result'}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}

ResultsIndex.layout = {
    breadcrumbs: [{ title: 'Results', href: resultsIndex() }],
};
