import { Link, usePage } from '@inertiajs/react';
import {
    BookOpen,
    FileSpreadsheet,
    GraduationCap,
    Layers,
    LayoutGrid,
    MoreHorizontal,
    School,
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
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { dashboard, more } from '@/routes';
import { index as batchesIndex } from '@/routes/batches';
import { index as classesIndex } from '@/routes/offerings';
import { index as programsIndex } from '@/routes/programs';
import { index as resultsIndex } from '@/routes/results';
import { index as studentsIndex } from '@/routes/students';
import { index as subjectsIndex } from '@/routes/subjects';
import { index as teachersIndex } from '@/routes/teachers';
import type { NavItem } from '@/types';

export function AppSidebar() {
    const { auth } = usePage().props;
    const { currentUrl, isCurrentOrParentUrl } = useCurrentUrl();
    const can = auth.can;

    const isIn = (...paths: string[]) =>
        paths.some((path) => currentUrl.startsWith(path));

    const isInClass = isIn('/classes', '/attendance', '/marks');

    const items: Array<NavItem & { active: boolean }> = [
        {
            title: 'Dashboard',
            href: dashboard(),
            icon: LayoutGrid,
            active: currentUrl === dashboard.url(),
        },
        ...(can?.isTeacher
            ? [
                  {
                      title: 'Classes',
                      href: classesIndex(),
                      icon: School,
                      active: isInClass,
                  },
              ]
            : [
                  {
                      title: 'Batches',
                      href: batchesIndex(),
                      icon: Layers,
                      active: isInClass || isIn('/batches'),
                  },
                  {
                      title: 'Courses',
                      href: programsIndex(),
                      icon: GraduationCap,
                      active: isIn('/programs'),
                  },
                  {
                      title: 'Subjects',
                      href: subjectsIndex(),
                      icon: BookOpen,
                      active: isIn('/subjects'),
                  },
              ]),
        ...(can?.viewStudents
            ? [
                  {
                      title: 'Students',
                      href: studentsIndex(),
                      icon: Users,
                      active: isCurrentOrParentUrl(studentsIndex()),
                  },
              ]
            : []),
        ...(can?.viewTeachers
            ? [
                  {
                      title: 'Teachers',
                      href: teachersIndex(),
                      icon: UserCheck,
                      active: isCurrentOrParentUrl(teachersIndex()),
                  },
              ]
            : []),
        ...(can?.viewResults
            ? [
                  {
                      title: 'Results',
                      href: resultsIndex(),
                      icon: FileSpreadsheet,
                      active: isCurrentOrParentUrl(resultsIndex()),
                  },
              ]
            : []),
        {
            title: 'More',
            href: more(),
            icon: MoreHorizontal,
            active: isIn(
                '/more',
                '/semesters',
                '/settings/institute',
                '/activities',
                '/reports',
                '/follow-ups',
                '/transcripts',
                '/certificates',
                '/enrollments',
                '/audit-logs',
            ),
        },
    ];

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
                <SidebarGroup className="px-2 py-0">
                    <SidebarMenu>
                        {items.map((item) => (
                            <SidebarMenuItem key={item.title}>
                                <SidebarMenuButton
                                    asChild
                                    isActive={item.active}
                                    tooltip={{ children: item.title }}
                                >
                                    <Link href={item.href} prefetch>
                                        {item.icon && <item.icon />}
                                        <span>{item.title}</span>
                                    </Link>
                                </SidebarMenuButton>
                            </SidebarMenuItem>
                        ))}
                    </SidebarMenu>
                </SidebarGroup>
            </SidebarContent>

            <SidebarFooter>
                <NavUser />
            </SidebarFooter>
        </Sidebar>
    );
}
