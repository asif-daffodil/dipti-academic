import { Head, Link } from '@inertiajs/react';
import { ClipboardCheck, FileText } from 'lucide-react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { edit as marksEdit } from '@/routes/marks';
import { index as offeringsIndex } from '@/routes/offerings';
import { show as showTabulation } from '@/routes/tabulations';

type OfferingShowProps = {
    offering: {
        id: number;
        assessment_type: string;
        shift: string;
        schedule: string | null;
        room: string | null;
        course_duration: string | null;
        class_duration: string | null;
        status: string;
        marks_workflow_status: string;
        workflow_comment: string | null;
        batch: { label: string };
        subject: { code: string; name: string };
        semester: { name: string };
        teacher?: { name: string } | null;
        assessment_scheme?: { name: string; code: string } | null;
        programs: Array<{ id: number; code: string; name: string }>;
        workflow_logs: Array<{
            id: number;
            action: string;
            from_status: string;
            to_status: string;
            comment: string | null;
            created_at: string;
            actor?: { name: string } | null;
        }>;
    };
};

export default function OfferingsShow({ offering }: OfferingShowProps) {
    return (
        <>
            <Head
                title={`${offering.subject.name} — ${offering.batch.label}`}
            />
            <div className="flex flex-1 flex-col gap-6 p-4 md:p-6">
                <div className="flex flex-wrap items-center justify-between gap-4">
                    <div>
                        <h1 className="text-2xl font-semibold">
                            {offering.subject.name} ({offering.subject.code})
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            {offering.batch.label} • {offering.semester.name} •{' '}
                            {offering.assessment_type} • {offering.shift}
                        </p>
                    </div>
                    <div className="flex gap-2">
                        <Button asChild size="sm">
                            <Link href={marksEdit(offering.id)}>
                                <ClipboardCheck className="mr-1.5 h-4 w-4" />
                                Marks Grid
                            </Link>
                        </Button>
                        <Button asChild size="sm" variant="outline">
                            <Link href={showTabulation(offering.id)}>
                                <FileText className="mr-1.5 h-4 w-4" />
                                Tabulation Sheet
                            </Link>
                        </Button>
                    </div>
                </div>

                <div className="grid gap-4 md:grid-cols-3">
                    <Card>
                        <CardHeader>
                            <CardTitle className="text-sm">
                                Instructor & Schedule
                            </CardTitle>
                        </CardHeader>
                        <CardContent className="space-y-1 text-sm">
                            <p>
                                <strong>Teacher:</strong>{' '}
                                {offering.teacher?.name ?? 'Unassigned'}
                            </p>
                            <p>
                                <strong>Schedule:</strong>{' '}
                                {offering.schedule ?? '-'}
                            </p>
                            <p>
                                <strong>Room:</strong> {offering.room ?? '-'}
                            </p>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader>
                            <CardTitle className="text-sm">
                                Assessment Scheme
                            </CardTitle>
                        </CardHeader>
                        <CardContent className="space-y-1 text-sm">
                            <p>
                                <strong>Scheme:</strong>{' '}
                                {offering.assessment_scheme?.name ?? 'Unset'}
                            </p>
                            <p>
                                <strong>Workflow:</strong>{' '}
                                <Badge variant="secondary">
                                    {offering.marks_workflow_status.toUpperCase()}
                                </Badge>
                            </p>
                            {offering.workflow_comment && (
                                <p className="text-xs text-muted-foreground">
                                    Comment: {offering.workflow_comment}
                                </p>
                            )}
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader>
                            <CardTitle className="text-sm">
                                Programs Covered
                            </CardTitle>
                        </CardHeader>
                        <CardContent className="flex flex-wrap gap-1.5">
                            {offering.programs.map((p) => (
                                <Badge key={p.id} variant="outline">
                                    {p.code}
                                </Badge>
                            ))}
                        </CardContent>
                    </Card>
                </div>

                <Card>
                    <CardHeader>
                        <CardTitle>Workflow Transition History</CardTitle>
                    </CardHeader>
                    <CardContent>
                        {offering.workflow_logs.length === 0 ? (
                            <p className="text-sm text-muted-foreground">
                                No workflow transitions recorded yet.
                            </p>
                        ) : (
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead>Action</TableHead>
                                        <TableHead>Transition</TableHead>
                                        <TableHead>Actor</TableHead>
                                        <TableHead>Comment / Reason</TableHead>
                                        <TableHead>Timestamp</TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {offering.workflow_logs.map((log) => (
                                        <TableRow key={log.id}>
                                            <TableCell className="font-medium uppercase">
                                                {log.action}
                                            </TableCell>
                                            <TableCell>
                                                {log.from_status} →{' '}
                                                {log.to_status}
                                            </TableCell>
                                            <TableCell>
                                                {log.actor?.name ?? 'System'}
                                            </TableCell>
                                            <TableCell>
                                                {log.comment ?? '-'}
                                            </TableCell>
                                            <TableCell className="text-xs text-muted-foreground">
                                                {log.created_at}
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

OfferingsShow.layout = {
    breadcrumbs: [{ title: 'Offerings', href: offeringsIndex() }],
};
