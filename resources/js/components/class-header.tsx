import { Link } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { SheetStatus } from '@/components/sheet-status';
import { cn } from '@/lib/utils';
import { show as attendanceShow } from '@/routes/attendance';
import { edit as marksEdit } from '@/routes/marks';
import { mid as midSheet, show as classShow } from '@/routes/offerings';
import type { ClassHeaderData } from '@/types/classes';

export type ClassTab = 'students' | 'attendance' | 'mid' | 'final';

/**
 * Title and tabs shared by every page of one class.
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
    const tabs: Array<{
        key: ClassTab;
        title: string;
        href: string;
        status?: string;
    }> = [
        { key: 'students', title: 'Students', href: classShow.url(data.id) },
        {
            key: 'attendance',
            title: 'Attendance',
            href: attendanceShow.url(data.id),
        },
        ...(data.mid
            ? [
                  {
                      key: 'mid' as const,
                      title: 'Mid marks',
                      href: midSheet.url(data.id),
                      status: data.mid.label,
                  },
              ]
            : []),
        {
            key: 'final',
            title: 'Final marks',
            href: marksEdit.url(data.final.id),
            status: data.final.label,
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
                className="flex gap-1 overflow-x-auto overflow-y-hidden border-b"
            >
                {tabs.map((tab) => (
                    <Link
                        key={tab.key}
                        href={tab.href}
                        aria-current={active === tab.key ? 'page' : undefined}
                        className={cn(
                            'flex items-center gap-2 border-b-2 border-transparent px-3 py-2.5 text-sm font-medium whitespace-nowrap text-muted-foreground hover:text-foreground',
                            active === tab.key &&
                                'border-primary text-foreground',
                        )}
                    >
                        {tab.title}
                        {tab.status && <SheetStatus label={tab.status} />}
                    </Link>
                ))}
            </nav>
        </header>
    );
}
