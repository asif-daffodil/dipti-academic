import { Head, Link, usePage } from '@inertiajs/react';
import {
    Activity,
    ArrowRightLeft,
    Award,
    BadgeCheck,
    BarChart3,
    CalendarRange,
    ClipboardList,
    History,
    LineChart,
    PhoneCall,
    School,
    Settings2,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { more } from '@/routes';
import { index as activitiesIndex } from '@/routes/activities';
import { index as auditLogsIndex } from '@/routes/audit-logs';
import { index as certificatesIndex } from '@/routes/certificates';
import { index as enrollmentsIndex } from '@/routes/enrollments';
import { index as followUpsIndex } from '@/routes/follow-ups';
import { edit as instituteEdit } from '@/routes/institute';
import { index as classesIndex } from '@/routes/offerings';
import { performance as performanceReport } from '@/routes/reports';
import { index as activityReportsIndex } from '@/routes/reports/activities';
import { index as attendanceReportsIndex } from '@/routes/reports/attendance';
import { index as semestersIndex } from '@/routes/semesters';
import { index as transcriptsIndex } from '@/routes/transcripts';

type MoreItem = {
    title: string;
    detail: string;
    href: string;
    icon: LucideIcon;
    show: boolean | undefined;
};

export default function More() {
    const { auth } = usePage().props;
    const can = auth.can;

    const items: MoreItem[] = [
        {
            title: 'All classes',
            detail: 'Every class of every batch in one list.',
            href: classesIndex.url(),
            icon: School,
            show: !can?.isTeacher,
        },
        {
            title: 'Semesters',
            detail: 'Semester names and their order.',
            href: semestersIndex.url(),
            icon: CalendarRange,
            show: can?.viewCatalog && !can.isTeacher,
        },
        {
            title: 'Institute settings',
            detail: 'Name, address and rules of the institute.',
            href: instituteEdit.url(),
            icon: Settings2,
            show: can?.manageSettings,
        },
        {
            title: 'Transcripts',
            detail: 'Make a transcript from a published result.',
            href: transcriptsIndex.url(),
            icon: Award,
            show: can?.viewTranscripts,
        },
        {
            title: 'Certificates',
            detail: 'Give and verify course certificates.',
            href: certificatesIndex.url(),
            icon: BadgeCheck,
            show: can?.viewCertificates,
        },
        {
            title: 'Batch transfer',
            detail: 'Move a student to another batch, or change drop-out status.',
            href: enrollmentsIndex.url(),
            icon: ArrowRightLeft,
            show: can?.viewStudents,
        },
        {
            title: 'Other class work',
            detail: 'Presentations, projects and lab tasks with submission dates.',
            href: activitiesIndex.url(),
            icon: ClipboardList,
            show: can?.viewActivities,
        },
        {
            title: 'Follow-up calls',
            detail: 'Students who are often absent and the calls made.',
            href: followUpsIndex.url(),
            icon: PhoneCall,
            show: can?.viewFollowUps,
        },
        {
            title: 'Attendance report',
            detail: 'Attendance of every class together.',
            href: attendanceReportsIndex.url(),
            icon: BarChart3,
            show: can?.viewReports,
        },
        {
            title: 'Activity report',
            detail: 'Submitted and missing class work.',
            href: activityReportsIndex.url(),
            icon: Activity,
            show: can?.viewReports,
        },
        {
            title: 'Performance',
            detail: 'Charts of pass rate, grades and risk.',
            href: performanceReport.url(),
            icon: LineChart,
            show: true,
        },
        {
            title: 'Change history',
            detail: 'Who changed what, and when.',
            href: auditLogsIndex.url(),
            icon: History,
            show: can?.viewAuditLogs,
        },
    ];

    return (
        <>
            <Head title="More" />
            <div className="flex flex-1 flex-col gap-5 p-4 md:p-6">
                <h1 className="text-2xl font-semibold">More</h1>
                <ul className="grid gap-x-6 gap-y-1 sm:grid-cols-2 lg:grid-cols-3">
                    {items
                        .filter((item) => item.show)
                        .map((item) => (
                            <li key={item.title}>
                                <Link
                                    href={item.href}
                                    className="flex items-start gap-3 rounded-md p-3 outline-none hover:bg-muted focus-visible:ring-[3px] focus-visible:ring-ring/50"
                                >
                                    <item.icon
                                        className="mt-0.5 size-5 shrink-0"
                                        aria-hidden
                                    />
                                    <span>
                                        <span className="block font-medium">
                                            {item.title}
                                        </span>
                                        <span className="text-sm text-muted-foreground">
                                            {item.detail}
                                        </span>
                                    </span>
                                </Link>
                            </li>
                        ))}
                </ul>
            </div>
        </>
    );
}

More.layout = {
    breadcrumbs: [{ title: 'More', href: more() }],
};
