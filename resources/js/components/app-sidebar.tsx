import { Link, usePage } from '@inertiajs/react';
import {
    Activity,
    Award,
    BadgeCheck,
    BarChart3,
    BookOpen,
    Building2,
    CalendarCheck2,
    CalendarRange,
    ClipboardCheck,
    ClipboardList,
    FileSpreadsheet,
    GraduationCap,
    History,
    Layers,
    LayoutGrid,
    PhoneCall,
    School,
    Upload,
    UserCheck,
    Users,
} from 'lucide-react';
import AppLogo from '@/components/app-logo';
import { NavUser } from '@/components/nav-user';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarGroup,
    SidebarGroupLabel,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { dashboard } from '@/routes';
import { index as activitiesIndex } from '@/routes/activities';
import { index as attendanceIndex } from '@/routes/attendance';
import { index as attendanceImportsIndex } from '@/routes/attendance-imports';
import { index as auditLogsIndex } from '@/routes/audit-logs';
import { index as batchesIndex } from '@/routes/batches';
import { index as certificatesIndex } from '@/routes/certificates';
import { index as enrollmentsIndex } from '@/routes/enrollments';
import { index as followUpsIndex } from '@/routes/follow-ups';
import { edit as instituteEdit } from '@/routes/institute';
import { index as marksIndex } from '@/routes/marks';
import { index as offeringsIndex } from '@/routes/offerings';
import { index as programsIndex } from '@/routes/programs';
import { index as activityReportsIndex } from '@/routes/reports/activities';
import { index as attendanceReportsIndex } from '@/routes/reports/attendance';
import { index as resultsIndex } from '@/routes/results';
import { index as rosterImportsIndex } from '@/routes/roster-imports';
import { index as semestersIndex } from '@/routes/semesters';
import { index as studentsIndex } from '@/routes/students';
import { index as subjectsIndex } from '@/routes/subjects';
import { index as transcriptsIndex } from '@/routes/transcripts';
import type { NavItem } from '@/types';

type NavSection = {
    label: string;
    items: NavItem[];
};

export function AppSidebar() {
    const { auth } = usePage().props;
    const { isCurrentOrParentUrl, isCurrentUrl } = useCurrentUrl();
    const can = auth.can;

    const sections: NavSection[] = [
        {
            label: 'Operations',
            items: [
                {
                    title: 'Dashboard',
                    href: dashboard(),
                    icon: LayoutGrid,
                },
                {
                    title: 'Attendance',
                    href: attendanceIndex(),
                    icon: CalendarCheck2,
                },
                ...(can?.viewActivities
                    ? [
                          {
                              title: 'Class Activities',
                              href: activitiesIndex(),
                              icon: ClipboardList,
                          },
                      ]
                    : []),
                {
                    title: 'Marks & Workflow',
                    href: marksIndex(),
                    icon: ClipboardCheck,
                },
                {
                    title: 'Offerings',
                    href: offeringsIndex(),
                    icon: School,
                },
            ],
        },
    ];

    if (can?.importAttendance) {
        sections[0].items.push({
            title: 'Attendance Import',
            href: attendanceImportsIndex(),
            icon: Upload,
        });
    }

    if (can?.viewStudents || can?.importRoster) {
        const rosterItems: NavItem[] = [
            {
                title: 'Students',
                href: studentsIndex(),
                icon: Users,
            },
            {
                title: 'Enrollments',
                href: enrollmentsIndex(),
                icon: UserCheck,
            },
        ];

        if (can.importRoster) {
            rosterItems.push({
                title: 'Roster Import',
                href: rosterImportsIndex(),
                icon: Upload,
            });
        }

        sections.push({
            label: 'Roster',
            items: rosterItems,
        });
    }

    if (can?.viewCatalog) {
        sections.push({
            label: 'Catalog',
            items: [
                {
                    title: 'Programs & Tracks',
                    href: programsIndex(),
                    icon: GraduationCap,
                },
                {
                    title: 'Subjects',
                    href: subjectsIndex(),
                    icon: BookOpen,
                },
                {
                    title: 'Batches',
                    href: batchesIndex(),
                    icon: Layers,
                },
                {
                    title: 'Semesters',
                    href: semestersIndex(),
                    icon: CalendarRange,
                },
            ],
        });
    }

    const resultItems: NavItem[] = [];
    if (can?.viewResults) {
        resultItems.push({
            title: 'Semester Results',
            href: resultsIndex(),
            icon: FileSpreadsheet,
        });
    }
    if (can?.viewReports) {
        resultItems.push(
            {
                title: 'Attendance Reports',
                href: attendanceReportsIndex(),
                icon: BarChart3,
            },
            {
                title: 'Activity Reports',
                href: activityReportsIndex(),
                icon: Activity,
            },
        );
    }
    if (can?.viewFollowUps) {
        resultItems.push({
            title: 'Follow-Up Queue',
            href: followUpsIndex(),
            icon: PhoneCall,
        });
    }
    if (can?.viewTranscripts) {
        resultItems.push({
            title: 'Transcripts',
            href: transcriptsIndex(),
            icon: Award,
        });
    }
    if (can?.viewCertificates) {
        resultItems.push({
            title: 'Certificates',
            href: certificatesIndex(),
            icon: BadgeCheck,
        });
    }
    if (can?.viewAuditLogs) {
        resultItems.push({
            title: 'Audit Logs',
            href: auditLogsIndex(),
            icon: History,
        });
    }
    if (can?.manageSettings) {
        resultItems.push({
            title: 'Institute Settings',
            href: instituteEdit(),
            icon: Building2,
        });
    }

    if (resultItems.length > 0) {
        sections.push({
            label: 'Results & Governance',
            items: resultItems,
        });
    }

    return (
        <Sidebar collapsible="icon" variant="inset">
            <SidebarHeader>
                <SidebarMenu>
                    <SidebarMenuItem>
                        <SidebarMenuButton size="lg" asChild>
                            <Link href={dashboard()} prefetch>
                                <AppLogo />
                            </Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                </SidebarMenu>
            </SidebarHeader>

            <SidebarContent>
                {sections.map((section) => (
                    <SidebarGroup key={section.label} className="px-2 py-0">
                        <SidebarGroupLabel>{section.label}</SidebarGroupLabel>
                        <SidebarMenu>
                            {section.items.map((item) => {
                                const active =
                                    item.title === 'Dashboard'
                                        ? isCurrentUrl(item.href)
                                        : isCurrentOrParentUrl(item.href);

                                return (
                                    <SidebarMenuItem key={item.title}>
                                        <SidebarMenuButton
                                            asChild
                                            isActive={active}
                                            tooltip={{ children: item.title }}
                                        >
                                            <Link href={item.href} prefetch>
                                                {item.icon && <item.icon />}
                                                <span>{item.title}</span>
                                            </Link>
                                        </SidebarMenuButton>
                                    </SidebarMenuItem>
                                );
                            })}
                        </SidebarMenu>
                    </SidebarGroup>
                ))}
            </SidebarContent>

            <SidebarFooter>
                <NavUser />
            </SidebarFooter>
        </Sidebar>
    );
}
