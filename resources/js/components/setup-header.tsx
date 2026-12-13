import { Link, usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { SheetTools } from '@/components/sheet-tools';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { cn } from '@/lib/utils';
import { index as batchesIndex } from '@/routes/batches';
import { edit as instituteEdit } from '@/routes/institute';
import { index as programsIndex } from '@/routes/programs';
import { index as semestersIndex } from '@/routes/semesters';
import {
    demo as sheetDemo,
    exportMethod as sheetExport,
    importMethod as sheetImport,
    print as sheetPrint,
} from '@/routes/sheets';
import { index as subjectsIndex } from '@/routes/subjects';

/**
 * Title, sheet buttons and tabs for the lists that are set up once and rarely change.
 */
export function SetupHeader({
    title,
    module,
    children,
}: {
    title: string;
    module?: 'batches' | 'programs' | 'semesters' | 'subjects';
    children?: ReactNode;
}) {
    const { auth } = usePage().props;
    const { isCurrentOrParentUrl } = useCurrentUrl();
    const canImport = auth.can?.manageCatalog ?? false;

    const tabs = [
        { title: 'Batches', href: batchesIndex.url() },
        { title: 'Courses', href: programsIndex.url() },
        { title: 'Subjects', href: subjectsIndex.url() },
        { title: 'Semesters', href: semestersIndex.url() },
        ...(auth.can?.manageSettings
            ? [{ title: 'Institute', href: instituteEdit.url() }]
            : []),
    ];

    return (
        <header className="space-y-4">
            <div className="flex flex-wrap items-center justify-between gap-3">
                <h1 className="text-2xl font-semibold">{title}</h1>
                {module ? (
                    <SheetTools
                        demoUrl={canImport ? sheetDemo.url(module) : null}
                        importUrl={canImport ? sheetImport.url(module) : null}
                        importTitle={`Import ${title.toLowerCase()}`}
                        exportUrl={sheetExport.url(module)}
                        printUrl={sheetPrint.url(module)}
                    >
                        {children}
                    </SheetTools>
                ) : (
                    children
                )}
            </div>
            <nav
                aria-label="Setup pages"
                className="flex gap-1 overflow-x-auto overflow-y-hidden border-b"
            >
                {tabs.map((tab) => {
                    const active = isCurrentOrParentUrl(tab.href);

                    return (
                        <Link
                            key={tab.title}
                            href={tab.href}
                            aria-current={active ? 'page' : undefined}
                            className={cn(
                                'border-b-2 border-transparent px-3 py-2.5 text-sm font-medium whitespace-nowrap text-muted-foreground hover:text-foreground',
                                active && 'border-primary text-foreground',
                            )}
                        >
                            {tab.title}
                        </Link>
                    );
                })}
            </nav>
        </header>
    );
}
