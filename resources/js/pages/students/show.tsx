import { Head, Link } from '@inertiajs/react';
import { ArrowRightLeft, Download } from 'lucide-react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { student as studentResultRoute } from '@/routes/results';
import { index as studentsIndex } from '@/routes/students';
import { pdf as transcriptPdf } from '@/routes/transcripts';

type StudentDetail = {
    id: number;
    student_code: string;
    name: string;
    phone: string | null;
    secondary_phone: string | null;
    email: string | null;
    status: string;
    notes: string | null;
    enrollments: Array<{
        id: number;
        status: string;
        study_mode: string;
        accounts_status: string;
        status_reason: string | null;
        batch: { id: number; label: string };
        program: { id: number; code: string; name: string };
        track?: { code: string; name: string } | null;
        transferred_from_batch?: { label: string } | null;
        transferred_to_batch?: { label: string } | null;
    }>;
    transcripts: Array<{
        id: number;
        transcript_number: string;
        version: number;
        is_current: boolean;
        issued_at: string;
    }>;
};

type SemesterResultRow = {
    id: number;
    result_run_id: number;
    grand_total: number;
    max_total: number;
    average: number;
    grade: string;
    status_code: string | null;
    result_run: {
        id: number;
        assessment_type: string;
        batch: { label: string };
        semester: { name: string };
    };
};

export default function StudentsShow({
    student,
    semesterResults,
}: {
    student: StudentDetail;
    semesterResults: SemesterResultRow[];
}) {
    return (
        <>
            <Head title={`${student.student_code} — ${student.name}`} />
            <div className="flex flex-1 flex-col gap-6 p-4 md:p-6">
                <div className="flex flex-wrap items-center justify-between gap-4">
                    <div>
                        <h1 className="text-2xl font-semibold">
                            {student.name}
                        </h1>
                        <p className="font-mono text-sm text-muted-foreground">
                            {student.student_code} • Phone:{' '}
                            {student.phone ?? 'N/A'} • Email:{' '}
                            {student.email ?? 'N/A'}
                        </p>
                    </div>
                    <Badge variant="outline">
                        {student.status.toUpperCase()}
                    </Badge>
                </div>

                <Card>
                    <CardHeader>
                        <CardTitle>Enrollments & Transfer Chain</CardTitle>
                        <CardDescription>
                            Track active, DO, BT (with source/destination
                            batch), and completed enrollments.
                        </CardDescription>
                    </CardHeader>
                    <CardContent>
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Program</TableHead>
                                    <TableHead>Batch</TableHead>
                                    <TableHead>Mode / Accounts</TableHead>
                                    <TableHead>Status</TableHead>
                                    <TableHead>Transfer Link</TableHead>
                                    <TableHead>Reason</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {student.enrollments.map((e) => (
                                    <TableRow key={e.id}>
                                        <TableCell className="font-medium">
                                            {e.program.code}
                                            {e.track
                                                ? ` (${e.track.code})`
                                                : ''}
                                        </TableCell>
                                        <TableCell>{e.batch.label}</TableCell>
                                        <TableCell>
                                            {e.study_mode} / {e.accounts_status}
                                        </TableCell>
                                        <TableCell>
                                            <Badge variant="secondary">
                                                {e.status.toUpperCase()}
                                            </Badge>
                                        </TableCell>
                                        <TableCell>
                                            {e.transferred_from_batch && (
                                                <span className="inline-flex items-center gap-1 text-xs">
                                                    <ArrowRightLeft className="h-3 w-3" />{' '}
                                                    From{' '}
                                                    {
                                                        e.transferred_from_batch
                                                            .label
                                                    }
                                                </span>
                                            )}
                                            {e.transferred_to_batch && (
                                                <span className="inline-flex items-center gap-1 text-xs">
                                                    <ArrowRightLeft className="h-3 w-3" />{' '}
                                                    To{' '}
                                                    {
                                                        e.transferred_to_batch
                                                            .label
                                                    }
                                                </span>
                                            )}
                                        </TableCell>
                                        <TableCell className="text-xs text-muted-foreground">
                                            {e.status_reason ?? '-'}
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle>Semester Results</CardTitle>
                    </CardHeader>
                    <CardContent>
                        {semesterResults.length === 0 ? (
                            <p className="text-sm text-muted-foreground">
                                No generated semester results recorded yet.
                            </p>
                        ) : (
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead>Semester</TableHead>
                                        <TableHead>Batch</TableHead>
                                        <TableHead>Grand Total</TableHead>
                                        <TableHead>Average</TableHead>
                                        <TableHead>Grade</TableHead>
                                        <TableHead>Status</TableHead>
                                        <TableHead className="text-right">
                                            Details
                                        </TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {semesterResults.map((res) => (
                                        <TableRow key={res.id}>
                                            <TableCell>
                                                {res.result_run.semester.name} (
                                                {res.result_run.assessment_type}
                                                )
                                            </TableCell>
                                            <TableCell>
                                                {res.result_run.batch.label}
                                            </TableCell>
                                            <TableCell>
                                                {res.grand_total} /{' '}
                                                {res.max_total}
                                            </TableCell>
                                            <TableCell>
                                                {res.average}%
                                            </TableCell>
                                            <TableCell className="font-semibold">
                                                {res.grade}
                                            </TableCell>
                                            <TableCell>
                                                <Badge variant="outline">
                                                    {res.status_code ?? '-'}
                                                </Badge>
                                            </TableCell>
                                            <TableCell className="text-right">
                                                <Button
                                                    asChild
                                                    size="sm"
                                                    variant="outline"
                                                >
                                                    <Link
                                                        href={studentResultRoute(
                                                            [
                                                                res.result_run_id,
                                                                student.id,
                                                            ],
                                                        )}
                                                    >
                                                        View Breakdown
                                                    </Link>
                                                </Button>
                                            </TableCell>
                                        </TableRow>
                                    ))}
                                </TableBody>
                            </Table>
                        )}
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle>Issued Transcripts</CardTitle>
                    </CardHeader>
                    <CardContent>
                        {student.transcripts.length === 0 ? (
                            <p className="text-sm text-muted-foreground">
                                No transcripts issued yet.
                            </p>
                        ) : (
                            <div className="space-y-2">
                                {student.transcripts.map((t) => (
                                    <div
                                        key={t.id}
                                        className="flex items-center justify-between rounded-md border p-3"
                                    >
                                        <div>
                                            <span className="font-mono font-semibold">
                                                {t.transcript_number}
                                            </span>{' '}
                                            <Badge variant="outline">
                                                v{t.version}
                                            </Badge>{' '}
                                            {!t.is_current && (
                                                <Badge variant="secondary">
                                                    Superseded
                                                </Badge>
                                            )}
                                        </div>
                                        <Button
                                            asChild
                                            size="sm"
                                            variant="secondary"
                                        >
                                            <a
                                                href={transcriptPdf.url(t.id)}
                                                target="_blank"
                                                rel="noreferrer"
                                            >
                                                <Download className="mr-1.5 h-3.5 w-3.5" />
                                                Download PDF
                                            </a>
                                        </Button>
                                    </div>
                                ))}
                            </div>
                        )}
                    </CardContent>
                </Card>
            </div>
        </>
    );
}

StudentsShow.layout = {
    breadcrumbs: [{ title: 'Students', href: studentsIndex() }],
};
