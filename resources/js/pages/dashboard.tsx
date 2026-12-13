import { Head, Link, usePage } from '@inertiajs/react';
import { ClassTable } from '@/components/class-table';
import { EmptyState } from '@/components/data-table';
import { Button } from '@/components/ui/button';
import { dashboard } from '@/routes';
import { edit as marksEdit } from '@/routes/marks';
import { index as classesIndex } from '@/routes/offerings';
import type { ClassListItem } from '@/types/classes';

type SubmittedSheet = {
    offering_id: number;
    title: string;
    exam: string;
    batch_label: string;
    teacher_name: string;
    submitted_at: string | null;
};

type DashboardProps = {
    classes: ClassListItem[];
    classesCount: number;
    totals: { students: number; teachers: number; batches: number } | null;
    setupSteps: Array<{ title: string; count: number; href: string }>;
    sheetsToAccept: SubmittedSheet[];
};

export default function Dashboard({
    classes,
    classesCount,
    totals,
    setupSteps,
    sheetsToAccept,
}: DashboardProps) {
    const { auth } = usePage().props;

    return (
        <>
            <Head title="Dashboard" />
            <div className="flex flex-1 flex-col gap-8 p-4 md:p-6">
                <header>
                    <h1 className="text-2xl font-semibold">
                        Welcome, {auth.user?.name}
                    </h1>
                    <p className="text-sm text-muted-foreground tabular-nums">
                        {totals
                            ? `${classesCount} running classes · ${totals.students} students · ${totals.teachers} teachers · ${totals.batches} batches`
                            : 'Take attendance and enter marks for your classes here.'}
                    </p>
                </header>

                {sheetsToAccept.length > 0 && (
                    <section
                        className="rounded-lg border border-amber-600/40"
                        aria-labelledby="accept-title"
                    >
                        <h2
                            id="accept-title"
                            className="border-b border-amber-600/40 bg-amber-500/10 px-4 py-3 text-sm font-semibold"
                        >
                            {sheetsToAccept.length} mark{' '}
                            {sheetsToAccept.length === 1 ? 'sheet' : 'sheets'}{' '}
                            to check
                        </h2>
                        <ul className="divide-y">
                            {sheetsToAccept.map((sheet) => (
                                <li
                                    key={sheet.offering_id}
                                    className="flex flex-wrap items-center gap-3 px-4 py-2.5 text-sm"
                                >
                                    <span className="min-w-48 flex-1">
                                        <span className="font-medium">
                                            {sheet.title}, {sheet.exam}
                                        </span>
                                        <span className="block text-xs text-muted-foreground">
                                            {[
                                                sheet.batch_label,
                                                sheet.teacher_name,
                                                sheet.submitted_at,
                                            ]
                                                .filter(Boolean)
                                                .join(' · ')}
                                        </span>
                                    </span>
                                    <Button asChild size="sm">
                                        <Link
                                            href={marksEdit(sheet.offering_id)}
                                        >
                                            Check sheet
                                        </Link>
                                    </Button>
                                </li>
                            ))}
                        </ul>
                    </section>
                )}

                {setupSteps.length > 0 && (
                    <section
                        className="space-y-3"
                        aria-labelledby="steps-title"
                    >
                        <h2
                            id="steps-title"
                            className="text-base font-semibold"
                        >
                            Work in this order
                        </h2>
                        <ol className="grid gap-2 sm:grid-cols-2 xl:grid-cols-4">
                            {setupSteps.map((step, index) => (
                                <li key={step.title}>
                                    <Link
                                        href={step.href}
                                        className="flex h-full items-center gap-3 rounded-lg border px-4 py-3 text-sm hover:bg-muted/60"
                                    >
                                        <span className="text-muted-foreground tabular-nums">
                                            {index + 1}
                                        </span>
                                        <span className="flex-1 font-medium">
                                            {step.title}
                                        </span>
                                        <span className="text-muted-foreground tabular-nums">
                                            {step.count}
                                        </span>
                                    </Link>
                                </li>
                            ))}
                        </ol>
                    </section>
                )}

                <section className="space-y-3" aria-labelledby="classes-title">
                    <div className="flex items-center justify-between gap-3">
                        <h2
                            id="classes-title"
                            className="text-base font-semibold"
                        >
                            {totals ? 'Running classes' : 'My classes'}
                        </h2>
                        {classesCount > classes.length && (
                            <Button asChild size="sm" variant="ghost">
                                <Link href={classesIndex()}>
                                    See all {classesCount}
                                </Link>
                            </Button>
                        )}
                    </div>
                    {classes.length === 0 ? (
                        <EmptyState title="No running classes">
                            {totals
                                ? 'Assign teachers to start taking attendance.'
                                : 'The academic office will assign your classes.'}
                        </EmptyState>
                    ) : (
                        <ClassTable classes={classes} />
                    )}
                </section>
            </div>
        </>
    );
}

Dashboard.layout = {
    breadcrumbs: [{ title: 'Dashboard', href: dashboard() }],
};
