import { Head, Link } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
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
import { index as resultsIndex } from '@/routes/results';

type StudentResultProps = {
    resultRun: {
        id: number;
        assessment_type: string;
        batch: { label: string };
        semester: { name: string };
    };
    student: {
        id: number;
        student_code: string;
        name: string;
    };
    studentResult: {
        grand_total: number;
        max_total: number;
        average: number;
        grade: string;
        status_code: string | null;
        reasons: string[] | null;
        subject_results: Array<{
            subject_code: string;
            subject_name: string;
            scheme_code: string;
            group_totals: Record<
                string,
                { label: string; raw: number; scaled: number }
            >;
            total: number;
            grade: string;
            status_code: string | null;
            reasons: string[];
        }>;
    };
};

export default function ResultsStudentShow({
    resultRun,
    student,
    studentResult,
}: StudentResultProps) {
    return (
        <>
            <Head
                title={`${student.student_code} — ${resultRun.semester.name} Result`}
            />
            <div className="flex flex-1 flex-col gap-6 p-4 md:p-6">
                <div className="flex items-center justify-between">
                    <div>
                        <h1 className="text-2xl font-semibold">
                            {student.name} ({student.student_code})
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            {resultRun.batch.label} • {resultRun.semester.name}{' '}
                            ({resultRun.assessment_type})
                        </p>
                    </div>
                    <Button asChild size="sm" variant="outline">
                        <Link href={resultsIndex()}>
                            <ArrowLeft className="mr-1.5 h-4 w-4" /> Back to
                            Results
                        </Link>
                    </Button>
                </div>

                <div className="grid gap-4 sm:grid-cols-4">
                    <Card>
                        <CardHeader className="pb-2">
                            <CardDescription>Grand Total</CardDescription>
                            <CardTitle>
                                {studentResult.grand_total} /{' '}
                                {studentResult.max_total}
                            </CardTitle>
                        </CardHeader>
                    </Card>
                    <Card>
                        <CardHeader className="pb-2">
                            <CardDescription>Average</CardDescription>
                            <CardTitle>{studentResult.average}%</CardTitle>
                        </CardHeader>
                    </Card>
                    <Card>
                        <CardHeader className="pb-2">
                            <CardDescription>Overall Grade</CardDescription>
                            <CardTitle>{studentResult.grade}</CardTitle>
                        </CardHeader>
                    </Card>
                    <Card>
                        <CardHeader className="pb-2">
                            <CardDescription>Status</CardDescription>
                            <CardTitle>
                                <Badge variant="outline">
                                    {studentResult.status_code ?? '-'}
                                </Badge>
                            </CardTitle>
                        </CardHeader>
                    </Card>
                </div>

                <Card>
                    <CardHeader>
                        <CardTitle>Subject Breakdown</CardTitle>
                    </CardHeader>
                    <CardContent>
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Subject</TableHead>
                                    <TableHead>Group Totals</TableHead>
                                    <TableHead className="text-center">
                                        Total
                                    </TableHead>
                                    <TableHead className="text-center">
                                        Grade
                                    </TableHead>
                                    <TableHead>Notes / Reasons</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {studentResult.subject_results.map((sr, i) => (
                                    <TableRow key={i}>
                                        <TableCell>
                                            <span className="font-mono text-xs text-muted-foreground">
                                                {sr.subject_code}
                                            </span>{' '}
                                            {sr.subject_name}
                                        </TableCell>
                                        <TableCell className="text-xs">
                                            {Object.values(
                                                sr.group_totals ?? {},
                                            )
                                                .map(
                                                    (g) =>
                                                        `${g.label}: ${g.scaled}`,
                                                )
                                                .join(', ')}
                                        </TableCell>
                                        <TableCell className="text-center font-mono font-semibold">
                                            {sr.total}
                                        </TableCell>
                                        <TableCell className="text-center">
                                            <Badge variant="outline">
                                                {sr.grade}
                                            </Badge>
                                        </TableCell>
                                        <TableCell className="text-xs text-muted-foreground">
                                            {(sr.reasons ?? []).join('; ') ||
                                                '-'}
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    </CardContent>
                </Card>
            </div>
        </>
    );
}

ResultsStudentShow.layout = {
    breadcrumbs: [{ title: 'Semester Results', href: resultsIndex() }],
};
