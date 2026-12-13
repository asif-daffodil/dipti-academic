import { Link, usePage } from '@inertiajs/react';
import {
    FileSpreadsheet,
    LayoutGrid,
    MoreHorizontal,
    School,
    Settings2,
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
import { index as resultsIndex } from '@/routes/results';
import { index as studentsIndex } from '@/routes/students';
import { index as teachersIndex } from '@/routes/teachers';
import type { NavItem } from '@/types';

export function AppSidebar() {
    const { auth } = usePage().props;
    const { currentUrl, isCurrentOrParentUrl } = useCurrentUrl();
    const can = auth.can;

    const isIn = (...paths: string[]) =>
        paths.some((path) => currentUrl.startsWith(path));

    const items: Array<NavItem & { active: boolean }> = [
        {
            title: 'Dashboard',
            href: dashboard(),
            icon: LayoutGrid,
            active: currentUrl === dashboard.url(),
        },
        {
            title: 'Classes',
            href: classesIndex(),
            icon: School,
            active: isIn('/classes', '/attendance', '/marks'),
        },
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
        ...(can?.viewCatalog && !can.isTeacher
            ? [
                  {
                      title: 'Setup',
                      href: batchesIndex(),
                      icon: Settings2,
                      active: isIn(
                          '/batches',
                          '/subjects',
                          '/programs',
                          '/semesters',
                          '/settings/institute',
                      ),
                  },
              ]
            : []),
        {
            title: 'More',
            href: more(),
            icon: MoreHorizontal,
            active: isIn(
                '/more',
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
