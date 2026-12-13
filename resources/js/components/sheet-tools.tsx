import { router } from '@inertiajs/react';
import { FileDown, FileSpreadsheet, Printer, Upload } from 'lucide-react';
import type { ReactNode } from 'react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

type ImportField = {
    name: string;
    label: string;
    type: 'text' | 'password';
    hint?: string;
};

type SheetToolsProps = {
    demoUrl?: string | null;
    importUrl?: string | null;
    exportUrl?: string | null;
    printUrl?: string | null;
    importTitle?: string;
    importHint?: string;
    importFields?: ImportField[];
    /** Replaces the standard import window, for example when a worksheet must be chosen. */
    onImportClick?: () => void;
    children?: ReactNode;
};

/**
 * The same four buttons on every page: demo sheet, import, Excel export and print.
 */
export function SheetTools({
    demoUrl,
    importUrl,
    exportUrl,
    printUrl,
    importTitle = 'Import from Excel',
    importHint = 'Download the demo sheet, fill it in, then upload it here.',
    importFields = [],
    onImportClick,
    children,
}: SheetToolsProps) {
    const [open, setOpen] = useState(false);

    return (
        <div className="flex flex-wrap items-center gap-2">
            {demoUrl && (
                <Button asChild variant="outline" size="sm">
                    <a href={demoUrl}>
                        <FileDown /> Demo sheet
                    </a>
                </Button>
            )}
            {(importUrl || onImportClick) && (
                <Button
                    variant="outline"
                    size="sm"
                    onClick={onImportClick ?? (() => setOpen(true))}
                >
                    <Upload /> Import
                </Button>
            )}
            {exportUrl && (
                <Button asChild variant="outline" size="sm">
                    <a href={exportUrl}>
                        <FileSpreadsheet /> Excel
                    </a>
                </Button>
            )}
            {printUrl && (
                <Button asChild variant="outline" size="sm">
                    <a href={printUrl} target="_blank" rel="noreferrer">
                        <Printer /> Print
                    </a>
                </Button>
            )}
            {children}

            {importUrl && open && (
                <ImportDialog
                    url={importUrl}
                    title={importTitle}
                    hint={importHint}
                    demoUrl={demoUrl}
                    fields={importFields}
                    onClose={() => setOpen(false)}
                />
            )}
        </div>
    );
}

function ImportDialog({
    url,
    title,
    hint,
    demoUrl,
    fields,
    onClose,
}: {
    url: string;
    title: string;
    hint: string;
    demoUrl?: string | null;
    fields: ImportField[];
    onClose: () => void;
}) {
    const [file, setFile] = useState<File | null>(null);
    const [values, setValues] = useState<Record<string, string>>({});
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [processing, setProcessing] = useState(false);

    const submit = (event: React.FormEvent) => {
        event.preventDefault();
        router.post(
            url,
            { ...values, file },
            {
                forceFormData: true,
                preserveScroll: true,
                onStart: () => setProcessing(true),
                onFinish: () => setProcessing(false),
                onSuccess: onClose,
                onError: setErrors,
            },
        );
    };

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>{title}</DialogTitle>
                    <DialogDescription>{hint}</DialogDescription>
                </DialogHeader>
                <form onSubmit={submit} className="space-y-4">
                    <div className="space-y-2">
                        <Label htmlFor="import-file">Excel file (.xlsx)</Label>
                        <Input
                            id="import-file"
                            type="file"
                            accept=".xlsx"
                            required
                            onChange={(event) => {
                                setFile(event.target.files?.[0] ?? null);
                                setErrors({});
                            }}
                        />
                    </div>
                    {fields.map((field) => (
                        <div key={field.name} className="space-y-2">
                            <Label htmlFor={`import-${field.name}`}>
                                {field.label}
                            </Label>
                            <Input
                                id={`import-${field.name}`}
                                type={field.type}
                                autoComplete="new-password"
                                required
                                value={values[field.name] ?? ''}
                                onChange={(event) =>
                                    setValues({
                                        ...values,
                                        [field.name]: event.target.value,
                                    })
                                }
                            />
                            {field.hint && (
                                <p className="text-xs text-muted-foreground">
                                    {field.hint}
                                </p>
                            )}
                        </div>
                    ))}
                    <ImportErrors messages={Object.values(errors)} />
                    <DialogFooter className="gap-2">
                        {demoUrl && (
                            <Button asChild type="button" variant="ghost">
                                <a href={demoUrl}>
                                    <FileDown /> Demo sheet
                                </a>
                            </Button>
                        )}
                        <Button type="submit" disabled={processing || !file}>
                            <Upload />
                            {processing ? 'Importing…' : 'Import'}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

export function ImportErrors({ messages }: { messages: string[] }) {
    if (messages.length === 0) {
        return null;
    }

    return (
        <div
            role="alert"
            className="max-h-56 overflow-y-auto rounded-md border border-destructive/40 bg-destructive/5 p-3 text-sm"
        >
            <p className="font-medium">
                Nothing was imported. Fix this and try again:
            </p>
            <p className="mt-1 whitespace-pre-line">{messages.join('\n')}</p>
        </div>
    );
}
