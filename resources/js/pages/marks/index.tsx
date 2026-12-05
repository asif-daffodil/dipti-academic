import { Head, Link } from '@inertiajs/react';
import { ClipboardCheck, FileText } from 'lucide-react';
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
import { edit as marksEdit, index as marksIndex } from '@/routes/marks';
import { show as tabulationShow } from '@/routes/tabulations';

type MarksOfferingSummary = {
    id: number;
    batch_label: string;
    subject_code: string;
    subject_name: string;
    semester_name: string;
    assessment_type: string;
    assessment_type_label: string;
    shift_label: string;
    teacher_name: string;
    workflow_status: string;
    workflow_label: string;
    workflow_comment: string | null;
};

export default function MarksIndex({
    offerings,
}: {
    offerings: MarksOfferingSummary[];
}) {
    return (
        <>
            <Head title="Marks Entry & Verification" />
            <div className="flex flex-1 flex-col gap-6 p-4 md:p-6">
                <div>
                    <h1 className="text-2xl font-semibold">
                        Marks Entry & Workflow
                    </h1>
                    <p className="text-sm text-muted-foreground">
                        Select an offering to enter marks, sync attendance,
                        transition approvals, or export tabulation sheets.
                    </p>
                </div>

                <Card>
                    <CardHeader>
                        <CardTitle>Available Offerings</CardTitle>
                        <CardDescription>
                            Teachers see only offerings assigned to them.
                        </CardDescription>
                    </CardHeader>
                    <CardContent>
                        {offerings.length === 0 ? (
                            <p className="py-6 text-sm text-muted-foreground">
                                No course offerings assigned to your account.
                            </p>
                        ) : (
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead>Batch</TableHead>
                                        <TableHead>Subject</TableHead>
                                        <TableHead>Semester / Exam</TableHead>
                                        <TableHead>Shift</TableHead>
                                        <TableHead>Instructor</TableHead>
                                        <TableHead>Workflow</TableHead>
                                        <TableHead className="text-right">
                                            Actions
                                        </TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {offerings.map((o) => (
                                        <TableRow key={o.id}>
                                            <TableCell className="font-medium">
                                                {o.batch_label}
                                            </TableCell>
                                            <TableCell>
                                                <span className="font-mono text-xs text-muted-foreground">
                                                    {o.subject_code}
                                                </span>{' '}
                                                {o.subject_name}
                                            </TableCell>
                                            <TableCell>
                                                {o.semester_name} (
                                                {o.assessment_type_label})
                                            </TableCell>
                                            <TableCell>
                                                {o.shift_label}
                                            </TableCell>
                                            <TableCell>
                                                {o.teacher_name}
                                            </TableCell>
                                            <TableCell>
                                                <Badge variant="outline">
                                                    {o.workflow_label}
                                                </Badge>
                                                {o.workflow_comment && (
                                                    <div className="mt-1 max-w-xs truncate text-xs text-muted-foreground">
                                                        {o.workflow_comment}
                                                    </div>
                                                )}
                                            </TableCell>
                                            <TableCell className="space-x-2 text-right">
                                                <Button asChild size="sm">
                                                    <Link
                                                        href={marksEdit(o.id)}
                                                    >
                                                        <ClipboardCheck className="mr-1.5 h-3.5 w-3.5" />
                                                        Open Grid
                                                    </Link>
                                                </Button>
                                                <Button
                                                    asChild
                                                    size="sm"
                                                    variant="outline"
                                                >
                                                    <Link
                                                        href={tabulationShow(
                                                            o.id,
                                                        )}
                                                    >
                                                        <FileText className="mr-1.5 h-3.5 w-3.5" />
                                                        Tabulation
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
            </div>
        </>
    );
}

MarksIndex.layout = {
    breadcrumbs: [{ title: 'Marks & Workflow', href: marksIndex() }],
};
