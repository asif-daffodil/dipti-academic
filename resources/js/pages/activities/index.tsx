import { Head, Link, usePage } from '@inertiajs/react';
import { BarChart3, ClipboardList, FolderKanban } from 'lucide-react';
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
import {
    index as activitiesIndex,
    show as activityShow,
} from '@/routes/activities';
import { index as activityReportsIndex } from '@/routes/reports/activities';

type ActivityOfferingRow = {
    id: number;
    batch_label: string;
    subject_code: string;
    subject_name: string;
    semester_name: string;
    shift_label: string;
    teacher_name: string;
    scheme_name: string;
    marks_workflow_status: string;
    marks_workflow_label: string;
    activities_count: number;
    submissions_count: number;
    ungraded_count: number;
    missing_ans_count: number;
};

export default function ActivitiesIndex({
    offerings,
}: {
    offerings: ActivityOfferingRow[];
}) {
    const { auth } = usePage().props;
    const isTeacher = auth.can?.isTeacher ?? false;

    return (
        <>
            <Head title="Class Activities" />
            <div className="flex flex-1 flex-col gap-6 p-4 md:p-6">
                <div className="flex flex-wrap items-center justify-between gap-4">
                    <div>
                        <h1 className="text-2xl font-semibold tracking-tight">
                            Class Activities &amp; Submissions
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            {isTeacher
                                ? 'Create homework, assignments, quizzes, presentations, projects, and lab tasks for your assigned offerings.'
                                : 'Browse course offerings to inspect class activities, submission statuses, and 2026 component mappings.'}
                        </p>
                    </div>
                    <Button asChild variant="outline" size="sm">
                        <Link href={activityReportsIndex()}>
                            <BarChart3 className="mr-1.5 h-4 w-4" />
                            Activity &amp; Participation Report
                        </Link>
                    </Button>
                </div>

                <Card>
                    <CardHeader>
                        <CardTitle className="flex items-center gap-2 text-base">
                            <FolderKanban className="h-4 w-4" />
                            Scoped Course Offerings ({offerings.length})
                        </CardTitle>
                        <CardDescription>
                            Open an offering to add activities, grade
                            submissions in a grid, mark ANS, or map scores into
                            2026 marks components.
                        </CardDescription>
                    </CardHeader>
                    <CardContent>
                        {offerings.length === 0 ? (
                            <p className="py-6 text-sm text-muted-foreground">
                                No offerings found in your scope.
                            </p>
                        ) : (
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead>Batch</TableHead>
                                        <TableHead>Subject</TableHead>
                                        <TableHead>Semester / Shift</TableHead>
                                        <TableHead>Teacher</TableHead>
                                        <TableHead className="text-center">
                                            Activities
                                        </TableHead>
                                        <TableHead className="text-center">
                                            Ungraded
                                        </TableHead>
                                        <TableHead className="text-center">
                                            Missing / ANS
                                        </TableHead>
                                        <TableHead>Marks Status</TableHead>
                                        <TableHead className="text-right">
                                            Action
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
                                                <div className="font-medium">
                                                    {o.subject_name}
                                                </div>
                                                <div className="text-xs text-muted-foreground">
                                                    {o.subject_code} ·{' '}
                                                    {o.scheme_name}
                                                </div>
                                            </TableCell>
                                            <TableCell>
                                                <div>{o.semester_name}</div>
                                                <div className="text-xs text-muted-foreground">
                                                    {o.shift_label}
                                                </div>
                                            </TableCell>
                                            <TableCell>
                                                {o.teacher_name}
                                            </TableCell>
                                            <TableCell className="text-center">
                                                <Badge variant="secondary">
                                                    {o.activities_count}
                                                </Badge>
                                            </TableCell>
                                            <TableCell className="text-center">
                                                {o.ungraded_count > 0 ? (
                                                    <Badge variant="outline">
                                                        {o.ungraded_count}
                                                    </Badge>
                                                ) : (
                                                    <span className="text-xs text-muted-foreground">
                                                        0
                                                    </span>
                                                )}
                                            </TableCell>
                                            <TableCell className="text-center">
                                                {o.missing_ans_count > 0 ? (
                                                    <Badge variant="destructive">
                                                        {o.missing_ans_count}
                                                    </Badge>
                                                ) : (
                                                    <span className="text-xs text-muted-foreground">
                                                        0
                                                    </span>
                                                )}
                                            </TableCell>
                                            <TableCell>
                                                <Badge variant="outline">
                                                    {o.marks_workflow_label}
                                                </Badge>
                                            </TableCell>
                                            <TableCell className="text-right">
                                                <Button asChild size="sm">
                                                    <Link
                                                        href={activityShow(
                                                            o.id,
                                                        )}
                                                    >
                                                        <ClipboardList className="mr-1.5 h-3.5 w-3.5" />
                                                        Manage Activities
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

ActivitiesIndex.layout = {
    breadcrumbs: [
        {
            title: 'Class Activities',
            href: activitiesIndex(),
        },
    ],
};
