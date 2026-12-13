import { usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { SheetTools } from '@/components/sheet-tools';
import {
    demo as sheetDemo,
    exportMethod as sheetExport,
    importMethod as sheetImport,
    print as sheetPrint,
} from '@/routes/sheets';

/**
 * Title and sheet buttons of the lists that are set up once and rarely change.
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
    const canImport = auth.can?.manageCatalog ?? false;

    return (
        <header className="flex flex-wrap items-center justify-between gap-3">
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
        </header>
    );
}
