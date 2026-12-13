import { Head, Link } from '@inertiajs/react';
import {
    BookOpenCheck,
    CalendarCheck2,
    ClipboardCheck,
    ClipboardList,
    PencilLine,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import type { ReactNode } from 'react';
import { ClassHeader } from '@/components/class-header';
import { DataTable, EmptyState, Td, Th } from '@/components/data-table';
import { SheetStatus } from '@/components/sheet-status';
import { classBreadcrumbs } from '@/lib/class-breadcrumbs';
import { show as attendanceShow } from '@/routes/attendance';
import { show as classWorkShow } from '@/routes/class-work';
import { edit as marksEdit } from '@/routes/marks';
import { mid as midSheet } from '@/routes/offerings';
import type { ClassHeaderData } from '@/types/classes';

type ClassStudent = {
    id: number;
    student_code: string;
    name: string;
    phone: string | null;
    program: string;
    status: string;
};

export default function ClassShow({
    classHeader,
    daysHeld,
    workCounts,
    finalParts,
    students,
}: {
    classHeader: ClassHeaderData;
    daysHeld: number;
    workCounts: Array<{
        kind: 'class-tests' | 'assignments';
        label: string;
        count: number;
    }>;
    /** What the Final tabulation sheet is made of. */
    finalParts: string[];
    students: ClassStudent[];
}) {
    return (
        <>
            <Head title={classHeader.title} />
            <div className="flex flex-1 flex-col gap-6 p-4 md:p-6">
                <ClassHeader data={classHeader} active="students" />

                <div className="grid gap-x-8 gap-y-6 lg:grid-cols-2">
                    <JobList title="Class">
                        <JobLink
                            href={attendanceShow.url(classHeader.id)}
                            icon={CalendarCheck2}
                            title="Attendance"
                        >
                            {daysHeld} {daysHeld === 1 ? 'day' : 'days'} so far
                        </JobLink>
                        {workCounts.map((work) => (
                            <JobLink
                                key={work.kind}
                                href={classWorkShow.url([
                                    classHeader.id,
                                    work.kind,
                                ])}
                                icon={
                                    work.kind === 'class-tests'
                                        ? PencilLine
                                        : BookOpenCheck
                                }
                                title={work.label}
                            >
                                {work.count === 0
                                    ? 'None yet'
                                    : `${work.count} so far`}
                            </JobLink>
                        ))}
                    </JobList>
                    <JobList title="Exam">
                        {classHeader.mid && (
                            <JobLink
                                href={midSheet.url(classHeader.id)}
                                icon={ClipboardList}
                                title="Mid"
                            >
                                <SheetStatus label={classHeader.mid.label} />
                            </JobLink>
                        )}
                        <JobLink
                            href={marksEdit.url(classHeader.final.id)}
                            icon={ClipboardCheck}
                            title="Final"
                            detail={finalParts.join(', ')}
                        >
                            <SheetStatus label={classHeader.final.label} />
                        </JobLink>
                    </JobList>
                </div>

                <section className="space-y-3">
                    <h2 className="text-base font-semibold">
                        {students.length}{' '}
                        {students.length === 1 ? 'student' : 'students'}
                    </h2>
                    {students.length === 0 ? (
                        <EmptyState title="No students in this class">
                            Add or import students into{' '}
                            {classHeader.batch_label} and they appear here.
                        </EmptyState>
                    ) : (
                        <DataTable
                            head={
                                <>
                                    <Th className="w-12 text-center">SL</Th>
                                    <Th>ID</Th>
                                    <Th>Name</Th>
                                    <Th>Course</Th>
                                    <Th>Phone</Th>
                                    <Th>Status</Th>
                                </>
                            }
                        >
                            {students.map((student, index) => (
                                <tr key={student.id}>
                                    <Td className="text-center text-muted-foreground tabular-nums">
                                        {index + 1}
                                    </Td>
                                    <Td className="tabular-nums">
                                        {student.student_code}
                                    </Td>
                                    <Td className="font-medium">
                                        {student.name}
                                    </Td>
                                    <Td>{student.program}</Td>
                                    <Td className="tabular-nums">
                                        {student.phone ?? '—'}
                                    </Td>
                                    <Td>{student.status}</Td>
                                </tr>
                            ))}
                        </DataTable>
                    )}
                </section>
            </div>
        </>
    );
}

function JobList({ title, children }: { title: string; children: ReactNode }) {
    return (
        <section aria-label={title}>
            <h2 className="mb-2 text-base font-semibold">{title}</h2>
            <ul className="divide-y rounded-lg border">{children}</ul>
        </section>
    );
}

function JobLink({
    href,
    icon: Icon,
    title,
    detail,
    children,
}: {
    href: string;
    icon: LucideIcon;
    title: string;
    detail?: string;
    children: ReactNode;
}) {
    return (
        <li>
            <Link
                href={href}
                className="flex items-center gap-4 px-4 py-3 outline-none hover:bg-muted/50 focus-visible:ring-[3px] focus-visible:ring-ring/50"
            >
                <Icon className="size-5 shrink-0" aria-hidden />
                <span className="flex-1">
                    <span className="block font-medium">{title}</span>
                    {detail && (
                        <span className="text-sm text-muted-foreground">
                            {detail}
                        </span>
                    )}
                </span>
                <span className="text-sm text-muted-foreground">
                    {children}
                </span>
            </Link>
        </li>
    );
}

ClassShow.layout = classBreadcrumbs;
