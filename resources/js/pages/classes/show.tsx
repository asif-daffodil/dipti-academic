import { Head, Link } from '@inertiajs/react';
import { CalendarCheck2, ClipboardCheck, ClipboardList } from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { ClassHeader } from '@/components/class-header';
import { DataTable, EmptyState, Td, Th } from '@/components/data-table';
import { SheetStatus } from '@/components/sheet-status';
import { show as attendanceShow } from '@/routes/attendance';
import { edit as marksEdit } from '@/routes/marks';
import { index as classesIndex, mid as midSheet } from '@/routes/offerings';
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
    students,
}: {
    classHeader: ClassHeaderData;
    daysHeld: number;
    students: ClassStudent[];
}) {
    return (
        <>
            <Head title={classHeader.title} />
            <div className="flex flex-1 flex-col gap-6 p-4 md:p-6">
                <ClassHeader data={classHeader} active="students" />

                <div className="grid gap-3 sm:grid-cols-3">
                    <JobLink
                        href={attendanceShow.url(classHeader.id)}
                        icon={CalendarCheck2}
                        title="Take attendance"
                    >
                        {daysHeld} {daysHeld === 1 ? 'day' : 'days'} so far
                    </JobLink>
                    {classHeader.mid && (
                        <JobLink
                            href={midSheet.url(classHeader.id)}
                            icon={ClipboardList}
                            title="Enter Mid marks"
                        >
                            <SheetStatus label={classHeader.mid.label} />
                        </JobLink>
                    )}
                    <JobLink
                        href={marksEdit.url(classHeader.final.id)}
                        icon={ClipboardCheck}
                        title="Enter Final marks"
                    >
                        <SheetStatus label={classHeader.final.label} />
                    </JobLink>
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
                                    <Th>Program</Th>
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

function JobLink({
    href,
    icon: Icon,
    title,
    children,
}: {
    href: string;
    icon: LucideIcon;
    title: string;
    children: React.ReactNode;
}) {
    return (
        <Link
            href={href}
            className="flex items-center gap-4 rounded-lg border p-4 outline-none hover:bg-muted/50 focus-visible:ring-[3px] focus-visible:ring-ring/50"
        >
            <Icon className="size-6 shrink-0" aria-hidden />
            <span>
                <span className="block font-medium">{title}</span>
                <span className="text-sm text-muted-foreground">
                    {children}
                </span>
            </span>
        </Link>
    );
}

ClassShow.layout = {
    breadcrumbs: [{ title: 'Classes', href: classesIndex() }],
};
