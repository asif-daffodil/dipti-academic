import { router, useHttp } from '@inertiajs/react';
import { FileDown, Upload } from 'lucide-react';
import { useState } from 'react';
import { SelectField } from '@/components/select-field';
import { ImportErrors } from '@/components/sheet-tools';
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
import { commit, preview } from '@/routes/attendance-imports';

type StudentRef = {
    student_code: string;
    name?: string;
    student_name?: string;
};

type ImportPreview = {
    available_sheets: string[];
    selected_sheet: string | null;
    reconciliation: {
        students_in_file: number;
        matched_students: number;
        unmatched_students: StudentRef[];
        missing_from_file: StudentRef[];
        sessions_detected: number;
        locked_sessions_count: number;
        warnings: Array<{ message: string }>;
    };
};

type UploadData = {
    offering_id: number;
    credit_mode: string;
    sheet_name: string;
    file: File | null;
};

/**
 * Import one attendance worksheet. DIPTI workbooks hold a worksheet per subject, so the file is
 * read first and the person picks the right one before anything is saved.
 */
export function AttendanceImportDialog({
    classId,
    demoUrl,
    onClose,
}: {
    classId: number;
    demoUrl: string;
    onClose: () => void;
}) {
    const [file, setFile] = useState<File | null>(null);
    const [sheetName, setSheetName] = useState('');
    const [found, setFound] = useState<ImportPreview | null>(null);
    const [errors, setErrors] = useState<string[]>([]);
    const [saving, setSaving] = useState(false);
    const reader = useHttp<UploadData, ImportPreview>({
        offering_id: classId,
        credit_mode: 'cell_value',
        sheet_name: '',
        file: null,
    });

    const payload = (selectedFile: File, sheet: string): UploadData => ({
        offering_id: classId,
        credit_mode: 'cell_value',
        sheet_name: sheet,
        file: selectedFile,
    });

    const read = (selectedFile: File, sheet: string) => {
        setErrors([]);
        reader.transform(() => payload(selectedFile, sheet));
        reader
            .post(preview.url(), {
                onSuccess: (response) => {
                    setFound(response);
                    setSheetName(response.selected_sheet ?? '');
                },
            })
            .catch(() => {
                setFound(null);
                setErrors([
                    'This file could not be read. Save it as .xlsx and try again.',
                ]);
            });
    };

    const save = () => {
        if (!file) {
            return;
        }

        router.post(commit.url(), payload(file, sheetName), {
            forceFormData: true,
            onStart: () => setSaving(true),
            onFinish: () => setSaving(false),
            onSuccess: onClose,
            onError: (messages) => setErrors(Object.values(messages)),
        });
    };

    const summary = found?.reconciliation;
    const messages = [
        ...errors,
        ...Object.values(reader.errors).map((message) => String(message)),
    ];

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent className="max-h-[90vh] overflow-y-auto">
                <DialogHeader>
                    <DialogTitle>Import attendance</DialogTitle>
                    <DialogDescription>
                        Use the demo sheet, or the Excel attendance file you
                        already keep.
                    </DialogDescription>
                </DialogHeader>
                <div className="space-y-4">
                    <div className="space-y-2">
                        <Label htmlFor="attendance-file">
                            Excel file (.xlsx)
                        </Label>
                        <Input
                            id="attendance-file"
                            type="file"
                            accept=".xlsx"
                            onChange={(event) => {
                                const selected = event.target.files?.[0];
                                setFile(selected ?? null);
                                setFound(null);

                                if (selected) {
                                    read(selected, '');
                                }
                            }}
                        />
                    </div>

                    {reader.processing && (
                        <p role="status" className="text-sm">
                            Reading the file…
                        </p>
                    )}

                    {found && found.available_sheets.length > 1 && file && (
                        <SelectField
                            label="Which worksheet is this class?"
                            value={sheetName}
                            options={found.available_sheets.map((name) => ({
                                value: name,
                                label: name,
                            }))}
                            onChange={(value) => {
                                setSheetName(value);
                                read(file, value);
                            }}
                        />
                    )}

                    {summary && !reader.processing && (
                        <div className="space-y-2 rounded-md border p-3 text-sm">
                            <p className="font-medium">
                                {summary.matched_students} of{' '}
                                {summary.students_in_file} students matched,{' '}
                                {summary.sessions_detected} class days found.
                            </p>
                            <StudentNotes
                                title="Not in this class, will be skipped"
                                students={summary.unmatched_students}
                            />
                            <StudentNotes
                                title="In the class but not in the file"
                                students={summary.missing_from_file}
                            />
                            {summary.locked_sessions_count > 0 && (
                                <p>
                                    {summary.locked_sessions_count} old days are
                                    closed for teachers and stay as they are.
                                </p>
                            )}
                            {summary.warnings.slice(0, 5).map((warning) => (
                                <p key={warning.message}>{warning.message}</p>
                            ))}
                        </div>
                    )}
                    <ImportErrors messages={messages} />
                </div>
                <DialogFooter className="gap-2">
                    <Button asChild variant="ghost">
                        <a href={demoUrl}>
                            <FileDown /> Demo sheet
                        </a>
                    </Button>
                    <Button
                        onClick={save}
                        disabled={
                            saving ||
                            reader.processing ||
                            !summary ||
                            summary.matched_students === 0
                        }
                    >
                        <Upload /> {saving ? 'Importing…' : 'Import'}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}

function StudentNotes({
    title,
    students,
}: {
    title: string;
    students: StudentRef[];
}) {
    if (students.length === 0) {
        return null;
    }

    const names = students
        .slice(0, 6)
        .map((student) =>
            [student.student_code, student.name ?? student.student_name]
                .filter(Boolean)
                .join(' '),
        )
        .join(', ');

    return (
        <p>
            {title} ({students.length}): {names}
            {students.length > 6 && '…'}
        </p>
    );
}
