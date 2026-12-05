import { Head, Link } from '@inertiajs/react';
import { ArrowLeft, Download } from 'lucide-react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { edit as marksEdit, index as marksIndex } from '@/routes/marks';
import { docx, pdf, xlsx } from '@/routes/tabulations';

type TabulationPayload = {
    institute_name: string;
    semester_heading: string;
    batch_line: string;
    subject_line: string;
    date_line: string;
    teacher_line: string;
    include_total_column: boolean;
    components: Array<{ key: string; label: string; max: number }>;
    total_max: number;
    pass_on: number | null;
    rows: Array<{
        sl: number;
        student_code: string;
        student_name: string;
        cells: Record<string, string>;
        total_display: string;
        grade: string;
        passed: boolean;
    }>;
    signatures: string[];
};

export default function TabulationShow({
    offeringId,
    workflowStatus,
    tabulation,
}: {
    offeringId: number;
    workflowStatus: string;
    tabulation: TabulationPayload;
}) {
    return (
        <>
            <Head title={`Tabulation — ${tabulation.subject_line}`} />
            <div className="flex flex-1 flex-col gap-6 p-4 md:p-6">
                <div className="flex flex-wrap items-center justify-between gap-4">
                    <div className="flex items-center gap-2">
                        <Button asChild size="sm" variant="ghost">
                            <Link href={marksEdit(offeringId)}>
                                <ArrowLeft className="mr-1.5 h-4 w-4" />
                                Back to Grid
                            </Link>
                        </Button>
                        <Badge variant="outline">{workflowStatus}</Badge>
                    </div>
                    <div className="flex flex-wrap gap-2">
                        <Button asChild size="sm" variant="outline">
                            <a href={docx.url(offeringId)}>
                                <Download className="mr-1.5 h-4 w-4" /> Export
                                DOCX
                            </a>
                        </Button>
                        <Button asChild size="sm" variant="outline">
                            <a href={xlsx.url(offeringId)}>
                                <Download className="mr-1.5 h-4 w-4" /> Export
                                XLSX
                            </a>
                        </Button>
                        <Button asChild size="sm">
                            <a href={pdf.url(offeringId)}>
                                <Download className="mr-1.5 h-4 w-4" /> Export
                                PDF
                            </a>
                        </Button>
                    </div>
                </div>

                <Card>
                    <CardContent className="space-y-4 pt-6">
                        <div className="space-y-0.5 text-center">
                            <h2 className="text-lg font-bold">
                                {tabulation.institute_name}
                            </h2>
                            <div className="font-semibold">
                                {tabulation.semester_heading}
                            </div>
                            <div className="text-sm">
                                {tabulation.batch_line} •{' '}
                                {tabulation.subject_line}
                            </div>
                            <div className="text-xs text-muted-foreground">
                                {tabulation.date_line}
                            </div>
                        </div>
                        <div className="text-sm font-semibold">
                            {tabulation.teacher_line}
                        </div>

                        <Table>
                            <TableHeader>
                                <TableRow className="bg-muted/50">
                                    <TableHead>SL NO</TableHead>
                                    <TableHead>STUDENT ID</TableHead>
                                    <TableHead>STUDENT NAME</TableHead>
                                    {tabulation.components.map((c) => (
                                        <TableHead
                                            key={c.key}
                                            className="text-center"
                                        >
                                            {c.label}
                                        </TableHead>
                                    ))}
                                    {tabulation.include_total_column && (
                                        <TableHead className="text-center">
                                            Total Marks
                                        </TableHead>
                                    )}
                                </TableRow>
                                <TableRow className="bg-muted/30 text-xs font-semibold">
                                    <TableCell colSpan={3}>MARKS ON</TableCell>
                                    {tabulation.components.map((c) => (
                                        <TableCell
                                            key={c.key}
                                            className="text-center"
                                        >
                                            {c.max}
                                        </TableCell>
                                    ))}
                                    {tabulation.include_total_column && (
                                        <TableCell className="text-center">
                                            {tabulation.total_max}
                                        </TableCell>
                                    )}
                                </TableRow>
                                {tabulation.pass_on !== null && (
                                    <TableRow className="bg-muted/20 text-xs font-semibold">
                                        <TableCell colSpan={3}>
                                            PASS ON
                                        </TableCell>
                                        <TableCell
                                            colSpan={
                                                tabulation.components.length +
                                                (tabulation.include_total_column
                                                    ? 1
                                                    : 0)
                                            }
                                            className="text-center"
                                        >
                                            {tabulation.pass_on}
                                        </TableCell>
                                    </TableRow>
                                )}
                            </TableHeader>
                            <TableBody>
                                {tabulation.rows.map((r) => (
                                    <TableRow key={r.student_code}>
                                        <TableCell>{r.sl}</TableCell>
                                        <TableCell className="font-mono text-xs">
                                            {r.student_code}
                                        </TableCell>
                                        <TableCell>{r.student_name}</TableCell>
                                        {tabulation.components.map((c) => (
                                            <TableCell
                                                key={c.key}
                                                className="text-center font-mono text-xs"
                                            >
                                                {r.cells[c.key] ?? ''}
                                            </TableCell>
                                        ))}
                                        {tabulation.include_total_column && (
                                            <TableCell className="text-center font-mono font-semibold">
                                                {r.total_display}
                                            </TableCell>
                                        )}
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>

                        <div className="grid gap-8 pt-10 text-center sm:grid-cols-3">
                            {tabulation.signatures.map((sig) => (
                                <div key={sig} className="space-y-1">
                                    <div className="mx-auto w-44 border-t border-foreground/40" />
                                    <div className="text-sm font-medium">
                                        {sig}
                                    </div>
                                </div>
                            ))}
                        </div>
                    </CardContent>
                </Card>
            </div>
        </>
    );
}

TabulationShow.layout = {
    breadcrumbs: [{ title: 'Marks & Workflow', href: marksIndex() }],
};
