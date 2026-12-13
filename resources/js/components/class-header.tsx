import { Link } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { SheetStatus } from '@/components/sheet-status';
import { cn } from '@/lib/utils';
import { show as attendanceShow } from '@/routes/attendance';
import { show as classWorkShow } from '@/routes/class-work';
import { edit as marksEdit } from '@/routes/marks';
import { mid as midSheet, show as classShow } from '@/routes/offerings';
import type { ClassHeaderData } from '@/types/classes';

export type ClassTab =
    | 'students'
    | 'attendance'
    | 'class-tests'
    | 'assignments'
    | 'mid'
    | 'final';

type Tab = { key: ClassTab; title: string; href: string; status?: string };

/**
 * Title and tabs shared by every page of one class: the work during the semester, then the exams.
 */
export function ClassHeader({
    data,
    active,
    actions,
}: {
    data: ClassHeaderData;
    active: ClassTab;
    actions?: ReactNode;
}) {
    const groups: Array<{ title: string; tabs: Tab[] }> = [
        {
            title: 'Class',
            tabs: [
                {
                    key: 'students',
                    title: 'Students',
                    href: classShow.url(data.id),
                },
                {
                    key: 'attendance',
                    title: 'Attendance',
                    href: attendanceShow.url(data.id),
                },
                {
                    key: 'class-tests',
                    title: 'Class tests',
                    href: classWorkShow.url([data.id, 'class-tests']),
                },
                {
                    key: 'assignments',
                    title: 'Assignments',
                    href: classWorkShow.url([data.id, 'assignments']),
                },
            ],
        },
        {
            title: 'Exam',
            tabs: [
                ...(data.mid
                    ? [
                          {
                              key: 'mid' as const,
                              title: 'Mid',
                              href: midSheet.url(data.id),
                              status: data.mid.label,
                          },
                      ]
                    : []),
                {
                    key: 'final',
                    title: 'Final',
                    href: marksEdit.url(data.final.id),
                    status: data.final.label,
                },
            ],
        },
    ];

    return (
        <header className="space-y-4">
            <div className="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h1 className="text-2xl font-semibold text-balance">
                        {data.title}
                    </h1>
                    <p className="text-sm text-muted-foreground">
                        {[
                            data.batch_label,
                            data.courses
                                .map((course) => course.code)
                                .join(', '),
                            data.semester_name,
                            data.shift_label,
                            data.teacher_name,
                            data.schedule,
                        ]
                            .filter(Boolean)
                            .join(' · ')}
                    </p>
                </div>
                {actions}
            </div>
            <nav
                aria-label="Class pages"
                className="flex gap-x-8 overflow-x-auto overflow-y-hidden border-b"
            >
                {groups.map((group) => (
                    <div
                        key={group.title}
                        role="group"
                        aria-label={group.title}
                    >
                        <p className="px-3 text-xs font-medium text-muted-foreground">
                            {group.title}
                        </p>
                        <div className="flex gap-1">
                            {group.tabs.map((tab) => (
                                <Link
                                    key={tab.key}
                                    href={tab.href}
                                    aria-current={
                                        active === tab.key ? 'page' : undefined
                                    }
                                    className={cn(
                                        'flex items-center gap-2 border-b-2 border-transparent px-3 py-2.5 text-sm font-medium whitespace-nowrap text-muted-foreground hover:text-foreground',
                                        active === tab.key &&
                                            'border-primary text-foreground',
                                    )}
                                >
                                    {tab.title}
                                    {tab.status && (
                                        <SheetStatus label={tab.status} />
                                    )}
                                </Link>
                            ))}
                        </div>
                    </div>
                ))}
            </nav>
        </header>
    );
}
