import { Head, Link, router } from '@inertiajs/react';
import {
    AlertTriangle,
    ArrowLeft,
    ArrowRightLeft,
    CheckCircle2,
    FileSpreadsheet,
    Plus,
    Save,
    Trash2,
    UserX,
} from 'lucide-react';
import { useEffect, useState } from 'react';
import { toast } from 'sonner';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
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
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { Textarea } from '@/components/ui/textarea';
import {
    destroy as destroyActivityRoute,
    index as activitiesIndex,
    show as activityShow,
    store as storeActivityRoute,
} from '@/routes/activities';
import {
    apply as applyMappingRoute,
    preview as previewMappingRoute,
} from '@/routes/activities/mappings';
import {
    bulkNotSubmitted as bulkNotSubmittedRoute,
    save as saveSubmissionsRoute,
} from '@/routes/activities/submissions';
import { edit as marksEdit } from '@/routes/marks';
import { index as activityReportsIndex } from '@/routes/reports/activities';

type OfferingMeta = {
    id: number;
    batch_label: string;
    subject_code: string;
    subject_name: string;
    semester_name: string;
    teacher_name: string;
    scheme_name: string;
    marks_workflow_status: string;
    marks_workflow_label: string;
};

type SubmissionItem = {
    id: number;
    status: string;
    status_label: string;
    is_late: boolean;
    is_ans: boolean;
    submitted_at: string | null;
    marks_obtained: number | null;
    feedback: string | null;
    graded_at: string | null;
};

type ActivityRow = {
    id: number;
    offering_id: number;
    type: string;
    type_label: string;
    title: string;
    description: string | null;
    due_at: string | null;
    due_display: string | null;
    is_overdue: boolean;
    max_marks: number;
    is_published: boolean;
    submissions: Record<number, SubmissionItem>;
};

type RosterRow = {
    enrollment_id: number;
    student_id: number;
    student_code: string;
    student_name: string;
    enrollment_status: string;
    enrollment_status_label: string;
};

type MappableComponent = {
    key: string;
    label: string;
    max: number;
    default_activity_types: string[];
    last_mapping: {
        activity_types: string[];
        include_homework: boolean;
        applied_rows_count: number;
        confirmed_at: string | null;
        confirmed_by_name: string | null;
        notes: string | null;
    } | null;
};

type OptionItem = {
    value: string;
    label: string;
};

type GridEntryDraft = {
    enrollment_id: number;
    status: string;
    submitted_at: string;
    marks_obtained: string;
    is_ans: boolean;
    feedback: string;
};

type MappingPreviewPayload = {
    component_key: string;
    component_label: string;
    component_max: number;
    activity_types: string[];
    include_homework: boolean;
    activities_count: number;
    total_activity_max: number;
    can_apply: boolean;
    rows: Array<{
        enrollment_id: number;
        student_code: string;
        student_name: string;
        enrollment_status: string;
        graded_count: number;
        missing_or_ans_count: number;
        earned_sum: number;
        possible_sum: number;
        percentage: number;
        current_score: number | string | null;
        proposed_score: number;
        diff: number;
    }>;
};

function getXsrfToken(): string {
    const match = document.cookie
        .split('; ')
        .find((row) => row.startsWith('XSRF-TOKEN='));

    return match ? decodeURIComponent(match.split('=')[1] ?? '') : '';
}

export default function ActivitiesShow({
    offering,
    activities,
    roster,
    mappableComponents,
    activityTypes,
    submissionStatuses,
    defaults,
    abilities,
}: {
    offering: OfferingMeta;
    activities: ActivityRow[];
    roster: RosterRow[];
    mappableComponents: MappableComponent[];
    activityTypes: OptionItem[];
    submissionStatuses: OptionItem[];
    defaults: {
        max_marks: number;
        include_homework_in_assignment_mapping: boolean;
    };
    abilities: {
        canManage: boolean;
        canMapComponents: boolean;
    };
}) {
    const [selectedActivityId, setSelectedActivityId] = useState<number | null>(
        activities[0]?.id ?? null,
    );
    const [createOpen, setCreateOpen] = useState(false);
    const [createForm, setCreateForm] = useState({
        type: activityTypes[0]?.value ?? 'assignment',
        title: '',
        description: '',
        due_at: '',
        max_marks: String(defaults.max_marks ?? 10),
    });

    const selectedActivity =
        activities.find((a) => a.id === selectedActivityId) ??
        activities[0] ??
        null;

    const buildDrafts = (
        act: ActivityRow | null,
    ): Record<number, GridEntryDraft> => {
        const next: Record<number, GridEntryDraft> = {};
        for (const row of roster) {
            const existing = act?.submissions?.[row.enrollment_id];
            next[row.enrollment_id] = {
                enrollment_id: row.enrollment_id,
                status: existing?.status ?? 'submitted',
                submitted_at: existing?.submitted_at ?? '',
                marks_obtained: existing?.is_ans
                    ? 'ANS'
                    : existing?.marks_obtained !== null &&
                        existing?.marks_obtained !== undefined
                      ? String(existing.marks_obtained)
                      : '',
                is_ans: existing?.is_ans ?? false,
                feedback: existing?.feedback ?? '',
            };
        }
        return next;
    };

    const [drafts, setDrafts] = useState<Record<number, GridEntryDraft>>(() =>
        buildDrafts(selectedActivity),
    );
    const [savingGrid, setSavingGrid] = useState(false);

    useEffect(() => {
        if (!activities.some((a) => a.id === selectedActivityId)) {
            setSelectedActivityId(activities[0]?.id ?? null);
        }
    }, [activities, selectedActivityId]);

    useEffect(() => {
        setDrafts(buildDrafts(selectedActivity));
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [selectedActivityId, activities]);

    // Mapping state
    const [selectedCompKey, setSelectedCompKey] = useState<string>(
        mappableComponents[0]?.key ?? '',
    );
    const currentCompMeta =
        mappableComponents.find((c) => c.key === selectedCompKey) ??
        mappableComponents[0] ??
        null;
    const [mappingTypes, setMappingTypes] = useState<string[]>(
        currentCompMeta?.default_activity_types ?? [],
    );
    const [includeHomework, setIncludeHomework] = useState<boolean>(
        defaults.include_homework_in_assignment_mapping,
    );
    const [mappingNotes, setMappingNotes] = useState<string>('');
    const [mappingPreview, setMappingPreview] =
        useState<MappingPreviewPayload | null>(null);
    const [loadingPreview, setLoadingPreview] = useState(false);
    const [applyingMapping, setApplyingMapping] = useState(false);

    useEffect(() => {
        if (currentCompMeta) {
            setMappingTypes(currentCompMeta.default_activity_types);
            setMappingPreview(null);
        }
    }, [selectedCompKey, currentCompMeta]);

    const handleCreateActivity = (e: React.FormEvent) => {
        e.preventDefault();
        router.post(
            storeActivityRoute(offering.id).url,
            {
                type: createForm.type,
                title: createForm.title,
                description: createForm.description || null,
                due_at: createForm.due_at || null,
                max_marks: Number(createForm.max_marks) || defaults.max_marks,
                is_published: true,
            },
            {
                onSuccess: () => {
                    setCreateOpen(false);
                    setCreateForm({
                        type: activityTypes[0]?.value ?? 'assignment',
                        title: '',
                        description: '',
                        due_at: '',
                        max_marks: String(defaults.max_marks ?? 10),
                    });
                },
            },
        );
    };

    const handleDeleteActivity = (act: ActivityRow) => {
        router.delete(destroyActivityRoute(act.id).url);
    };

    const updateDraft = (
        enrollmentId: number,
        patch: Partial<GridEntryDraft>,
    ) => {
        setDrafts((prev) => ({
            ...prev,
            [enrollmentId]: {
                ...prev[enrollmentId],
                ...patch,
            },
        }));
    };

    const handleSaveGrid = () => {
        if (!selectedActivity) {
            return;
        }
        setSavingGrid(true);
        const entries = roster.map((r) => {
            const d = drafts[r.enrollment_id];
            const isAnsToken =
                d.is_ans ||
                d.marks_obtained.trim().toUpperCase() === 'ANS' ||
                d.status === 'missing';

            return {
                enrollment_id: r.enrollment_id,
                status: isAnsToken
                    ? 'missing'
                    : d.marks_obtained.trim() !== ''
                      ? 'graded'
                      : d.status || 'submitted',
                submitted_at: isAnsToken ? null : d.submitted_at || null,
                marks_obtained: isAnsToken
                    ? null
                    : d.marks_obtained.trim() !== ''
                      ? d.marks_obtained.trim()
                      : null,
                is_ans: isAnsToken,
                is_late: !isAnsToken && d.status === 'late',
                feedback: d.feedback || null,
            };
        });

        router.post(
            saveSubmissionsRoute(selectedActivity.id).url,
            { entries },
            {
                preserveScroll: true,
                onFinish: () => setSavingGrid(false),
            },
        );
    };

    const handleBulkNotSubmitted = () => {
        if (!selectedActivity) {
            return;
        }
        router.post(
            bulkNotSubmittedRoute(selectedActivity.id).url,
            { overwrite_existing: false },
            { preserveScroll: true },
        );
    };

    const handlePreviewMapping = async () => {
        if (!selectedCompKey) {
            return;
        }
        setLoadingPreview(true);
        try {
            const res = await fetch(previewMappingRoute(offering.id).url, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-XSRF-TOKEN': getXsrfToken(),
                },
                body: JSON.stringify({
                    component_key: selectedCompKey,
                    activity_types: mappingTypes,
                    include_homework: includeHomework,
                }),
            });
            if (!res.ok) {
                toast.error('Unable to preview mapping for this component.');
                return;
            }
            const json = (await res.json()) as MappingPreviewPayload;
            setMappingPreview(json);
        } finally {
            setLoadingPreview(false);
        }
    };

    const handleApplyMapping = () => {
        if (!selectedCompKey || !mappingPreview?.can_apply) {
            return;
        }
        setApplyingMapping(true);
        router.post(
            applyMappingRoute(offering.id).url,
            {
                component_key: selectedCompKey,
                activity_types: mappingTypes,
                include_homework: includeHomework,
                notes: mappingNotes || null,
                confirm: true,
            },
            {
                preserveScroll: true,
                onFinish: () => setApplyingMapping(false),
                onSuccess: () => {
                    setMappingPreview(null);
                    setMappingNotes('');
                },
            },
        );
    };

    return (
        <>
            <Head title={`Activities — ${offering.subject_name}`} />
            <div className="flex flex-1 flex-col gap-6 p-4 md:p-6">
                <div className="flex flex-wrap items-center justify-between gap-4">
                    <div className="space-y-1">
                        <div className="flex items-center gap-2">
                            <Button asChild variant="ghost" size="sm">
                                <Link href={activitiesIndex()}>
                                    <ArrowLeft className="mr-1 h-4 w-4" />
                                    All Offerings
                                </Link>
                            </Button>
                            <Badge variant="outline">
                                {offering.marks_workflow_label}
                            </Badge>
                        </div>
                        <h1 className="text-2xl font-semibold tracking-tight">
                            {offering.batch_label} — {offering.subject_name} (
                            {offering.subject_code})
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            {offering.semester_name} · Teacher:{' '}
                            {offering.teacher_name} · Scheme:{' '}
                            {offering.scheme_name}
                        </p>
                    </div>
                    <div className="flex flex-wrap gap-2">
                        <Button asChild variant="outline" size="sm">
                            <Link
                                href={activityReportsIndex({
                                    query: { offering_id: offering.id },
                                })}
                            >
                                <FileSpreadsheet className="mr-1.5 h-4 w-4" />
                                Activity Report
                            </Link>
                        </Button>
                        <Button asChild variant="outline" size="sm">
                            <Link href={marksEdit(offering.id)}>
                                Open Marks Grid
                            </Link>
                        </Button>
                        {abilities.canManage && (
                            <Button
                                size="sm"
                                onClick={() => setCreateOpen(true)}
                            >
                                <Plus className="mr-1.5 h-4 w-4" />
                                New Activity
                            </Button>
                        )}
                    </div>
                </div>

                {activities.length === 0 ? (
                    <Card>
                        <CardHeader>
                            <CardTitle>No activities yet</CardTitle>
                            <CardDescription>
                                Create a homework, assignment, project,
                                presentation, quiz, or lab task to start
                                tracking submissions and performance.
                            </CardDescription>
                        </CardHeader>
                    </Card>
                ) : (
                    <Tabs defaultValue="grid" className="space-y-4">
                        <TabsList>
                            <TabsTrigger value="grid">
                                Submission &amp; Grading Grid
                            </TabsTrigger>
                            <TabsTrigger value="matrix">
                                Offering Activity Matrix ({activities.length})
                            </TabsTrigger>
                            <TabsTrigger value="mapping">
                                Map to 2026 Marks Components
                            </TabsTrigger>
                        </TabsList>

                        <TabsContent value="grid" className="space-y-4">
                            <div className="flex flex-wrap gap-2">
                                {activities.map((act) => {
                                    const isSelected =
                                        act.id === selectedActivity?.id;
                                    const subValues = Object.values(
                                        act.submissions ?? {},
                                    );
                                    const lateCnt = subValues.filter(
                                        (s) => s.is_late,
                                    ).length;
                                    const missCnt = subValues.filter(
                                        (s) =>
                                            s.status === 'missing' || s.is_ans,
                                    ).length;

                                    return (
                                        <Button
                                            key={act.id}
                                            size="sm"
                                            variant={
                                                isSelected
                                                    ? 'default'
                                                    : 'outline'
                                            }
                                            onClick={() =>
                                                setSelectedActivityId(act.id)
                                            }
                                            className="h-auto gap-2 py-1.5"
                                        >
                                            <span>
                                                [{act.type_label}] {act.title} (
                                                {act.max_marks}m)
                                            </span>
                                            {lateCnt > 0 && (
                                                <Badge variant="secondary">
                                                    L:{lateCnt}
                                                </Badge>
                                            )}
                                            {missCnt > 0 && (
                                                <Badge variant="destructive">
                                                    ANS:{missCnt}
                                                </Badge>
                                            )}
                                        </Button>
                                    );
                                })}
                            </div>

                            {selectedActivity && (
                                <Card>
                                    <CardHeader className="flex flex-row flex-wrap items-center justify-between gap-4">
                                        <div>
                                            <CardTitle className="text-base">
                                                [{selectedActivity.type_label}]{' '}
                                                {selectedActivity.title}
                                            </CardTitle>
                                            <CardDescription>
                                                Max Marks:{' '}
                                                {selectedActivity.max_marks} ·
                                                Due:{' '}
                                                {selectedActivity.due_display ??
                                                    'No deadline'}{' '}
                                                {selectedActivity.is_overdue && (
                                                    <Badge
                                                        variant="destructive"
                                                        className="ml-2"
                                                    >
                                                        Past Due
                                                    </Badge>
                                                )}
                                            </CardDescription>
                                        </div>
                                        {abilities.canManage && (
                                            <div className="flex flex-wrap gap-2">
                                                <Button
                                                    type="button"
                                                    variant="outline"
                                                    size="sm"
                                                    onClick={
                                                        handleBulkNotSubmitted
                                                    }
                                                >
                                                    <UserX className="mr-1.5 h-4 w-4" />
                                                    Bulk Not Submitted (ANS)
                                                </Button>
                                                <Button
                                                    type="button"
                                                    size="sm"
                                                    disabled={savingGrid}
                                                    onClick={handleSaveGrid}
                                                >
                                                    <Save className="mr-1.5 h-4 w-4" />
                                                    {savingGrid
                                                        ? 'Saving...'
                                                        : 'Save Submissions'}
                                                </Button>
                                                <Button
                                                    type="button"
                                                    variant="ghost"
                                                    size="sm"
                                                    onClick={() =>
                                                        handleDeleteActivity(
                                                            selectedActivity,
                                                        )
                                                    }
                                                >
                                                    <Trash2 className="h-4 w-4 text-destructive" />
                                                </Button>
                                            </div>
                                        )}
                                    </CardHeader>
                                    <CardContent>
                                        <Table>
                                            <TableHeader>
                                                <TableRow>
                                                    <TableHead>
                                                        Student ID
                                                    </TableHead>
                                                    <TableHead>Name</TableHead>
                                                    <TableHead>
                                                        Status
                                                    </TableHead>
                                                    <TableHead>
                                                        Submitted At
                                                    </TableHead>
                                                    <TableHead>
                                                        Marks / ANS (/
                                                        {
                                                            selectedActivity.max_marks
                                                        }
                                                        )
                                                    </TableHead>
                                                    <TableHead>
                                                        Feedback
                                                    </TableHead>
                                                </TableRow>
                                            </TableHeader>
                                            <TableBody>
                                                {roster.map((r) => {
                                                    const d =
                                                        drafts[r.enrollment_id];
                                                    const stored =
                                                        selectedActivity
                                                            .submissions?.[
                                                            r.enrollment_id
                                                        ];
                                                    if (!d) {
                                                        return null;
                                                    }
                                                    return (
                                                        <TableRow
                                                            key={
                                                                r.enrollment_id
                                                            }
                                                        >
                                                            <TableCell className="font-mono text-xs">
                                                                {r.student_code}
                                                            </TableCell>
                                                            <TableCell>
                                                                <div className="font-medium">
                                                                    {
                                                                        r.student_name
                                                                    }
                                                                </div>
                                                                <div className="flex gap-1 pt-0.5">
                                                                    {stored?.is_late && (
                                                                        <Badge variant="outline">
                                                                            Late
                                                                        </Badge>
                                                                    )}
                                                                    {stored?.is_ans && (
                                                                        <Badge variant="destructive">
                                                                            ANS
                                                                        </Badge>
                                                                    )}
                                                                </div>
                                                            </TableCell>
                                                            <TableCell>
                                                                <Select
                                                                    disabled={
                                                                        !abilities.canManage
                                                                    }
                                                                    value={
                                                                        d.status
                                                                    }
                                                                    onValueChange={(
                                                                        val,
                                                                    ) =>
                                                                        updateDraft(
                                                                            r.enrollment_id,
                                                                            {
                                                                                status: val,
                                                                                is_ans:
                                                                                    val ===
                                                                                    'missing',
                                                                                marks_obtained:
                                                                                    val ===
                                                                                    'missing'
                                                                                        ? 'ANS'
                                                                                        : d.marks_obtained ===
                                                                                            'ANS'
                                                                                          ? ''
                                                                                          : d.marks_obtained,
                                                                            },
                                                                        )
                                                                    }
                                                                >
                                                                    <SelectTrigger className="w-32">
                                                                        <SelectValue />
                                                                    </SelectTrigger>
                                                                    <SelectContent>
                                                                        {submissionStatuses.map(
                                                                            (
                                                                                st,
                                                                            ) => (
                                                                                <SelectItem
                                                                                    key={
                                                                                        st.value
                                                                                    }
                                                                                    value={
                                                                                        st.value
                                                                                    }
                                                                                >
                                                                                    {
                                                                                        st.label
                                                                                    }
                                                                                </SelectItem>
                                                                            ),
                                                                        )}
                                                                    </SelectContent>
                                                                </Select>
                                                            </TableCell>
                                                            <TableCell>
                                                                <Input
                                                                    type="datetime-local"
                                                                    disabled={
                                                                        !abilities.canManage ||
                                                                        d.is_ans ||
                                                                        d.status ===
                                                                            'missing'
                                                                    }
                                                                    value={
                                                                        d.submitted_at
                                                                    }
                                                                    onChange={(
                                                                        e,
                                                                    ) =>
                                                                        updateDraft(
                                                                            r.enrollment_id,
                                                                            {
                                                                                submitted_at:
                                                                                    e
                                                                                        .target
                                                                                        .value,
                                                                            },
                                                                        )
                                                                    }
                                                                    className="w-44"
                                                                />
                                                            </TableCell>
                                                            <TableCell>
                                                                <Input
                                                                    disabled={
                                                                        !abilities.canManage
                                                                    }
                                                                    placeholder={`0..${selectedActivity.max_marks} or ANS`}
                                                                    value={
                                                                        d.marks_obtained
                                                                    }
                                                                    onChange={(
                                                                        e,
                                                                    ) => {
                                                                        const raw =
                                                                            e
                                                                                .target
                                                                                .value;
                                                                        const ans =
                                                                            raw
                                                                                .trim()
                                                                                .toUpperCase() ===
                                                                            'ANS';
                                                                        updateDraft(
                                                                            r.enrollment_id,
                                                                            {
                                                                                marks_obtained:
                                                                                    raw,
                                                                                is_ans: ans,
                                                                                status: ans
                                                                                    ? 'missing'
                                                                                    : raw.trim() !==
                                                                                        ''
                                                                                      ? 'graded'
                                                                                      : d.status,
                                                                            },
                                                                        );
                                                                    }}
                                                                    className="w-32"
                                                                />
                                                            </TableCell>
                                                            <TableCell>
                                                                <Input
                                                                    disabled={
                                                                        !abilities.canManage
                                                                    }
                                                                    placeholder="Teacher remarks..."
                                                                    value={
                                                                        d.feedback
                                                                    }
                                                                    onChange={(
                                                                        e,
                                                                    ) =>
                                                                        updateDraft(
                                                                            r.enrollment_id,
                                                                            {
                                                                                feedback:
                                                                                    e
                                                                                        .target
                                                                                        .value,
                                                                            },
                                                                        )
                                                                    }
                                                                />
                                                            </TableCell>
                                                        </TableRow>
                                                    );
                                                })}
                                            </TableBody>
                                        </Table>
                                    </CardContent>
                                </Card>
                            )}
                        </TabsContent>

                        <TabsContent value="matrix">
                            <Card>
                                <CardHeader>
                                    <CardTitle className="text-base">
                                        Students &times; Activities Overview
                                    </CardTitle>
                                    <CardDescription>
                                        Cross-check earned marks, late flags,
                                        and ANS missing items across all
                                        activities in this offering.
                                    </CardDescription>
                                </CardHeader>
                                <CardContent className="overflow-x-auto">
                                    <Table>
                                        <TableHeader>
                                            <TableRow>
                                                <TableHead>
                                                    Student ID
                                                </TableHead>
                                                <TableHead>Name</TableHead>
                                                {activities.map((a) => (
                                                    <TableHead
                                                        key={a.id}
                                                        className="text-center"
                                                    >
                                                        <div>{a.title}</div>
                                                        <div className="text-xs font-normal text-muted-foreground">
                                                            {a.type_label} · /
                                                            {a.max_marks}
                                                        </div>
                                                    </TableHead>
                                                ))}
                                            </TableRow>
                                        </TableHeader>
                                        <TableBody>
                                            {roster.map((r) => (
                                                <TableRow key={r.enrollment_id}>
                                                    <TableCell className="font-mono text-xs">
                                                        {r.student_code}
                                                    </TableCell>
                                                    <TableCell className="font-medium">
                                                        {r.student_name}
                                                    </TableCell>
                                                    {activities.map((a) => {
                                                        const sub =
                                                            a.submissions?.[
                                                                r.enrollment_id
                                                            ];
                                                        return (
                                                            <TableCell
                                                                key={a.id}
                                                                className="text-center text-xs"
                                                            >
                                                                {!sub ? (
                                                                    <span className="text-muted-foreground">
                                                                        —
                                                                    </span>
                                                                ) : sub.is_ans ||
                                                                  sub.status ===
                                                                      'missing' ? (
                                                                    <Badge variant="destructive">
                                                                        ANS
                                                                    </Badge>
                                                                ) : sub.status ===
                                                                  'graded' ? (
                                                                    <span>
                                                                        {
                                                                            sub.marks_obtained
                                                                        }
                                                                        {sub.is_late &&
                                                                            ' (L)'}
                                                                    </span>
                                                                ) : (
                                                                    <Badge variant="outline">
                                                                        {
                                                                            sub.status_label
                                                                        }
                                                                    </Badge>
                                                                )}
                                                            </TableCell>
                                                        );
                                                    })}
                                                </TableRow>
                                            ))}
                                        </TableBody>
                                    </Table>
                                </CardContent>
                            </Card>
                        </TabsContent>

                        <TabsContent value="mapping" className="space-y-4">
                            <Card>
                                <CardHeader>
                                    <CardTitle className="flex items-center gap-2 text-base">
                                        <ArrowRightLeft className="h-4 w-4" />
                                        Optional Activity-to-2026 Component
                                        Mapping
                                    </CardTitle>
                                    <CardDescription>
                                        Preview scaled activity averages into
                                        2026 Assignment, Presentation, Quiz, or
                                        Practical marks components. Applied only
                                        upon explicit confirmation and never
                                        overwritten silently.
                                    </CardDescription>
                                </CardHeader>
                                <CardContent className="space-y-4">
                                    {mappableComponents.length === 0 ? (
                                        <Alert>
                                            <AlertTriangle className="h-4 w-4" />
                                            <AlertDescription>
                                                Effective scheme (
                                                {offering.scheme_name}) does not
                                                expose Assignment, Presentation,
                                                Quiz, or Practical components.
                                            </AlertDescription>
                                        </Alert>
                                    ) : (
                                        <>
                                            <div className="grid gap-4 md:grid-cols-3">
                                                <div className="space-y-1.5">
                                                    <Label>
                                                        Target 2026 Component
                                                    </Label>
                                                    <Select
                                                        value={selectedCompKey}
                                                        onValueChange={
                                                            setSelectedCompKey
                                                        }
                                                    >
                                                        <SelectTrigger>
                                                            <SelectValue />
                                                        </SelectTrigger>
                                                        <SelectContent>
                                                            {mappableComponents.map(
                                                                (comp) => (
                                                                    <SelectItem
                                                                        key={
                                                                            comp.key
                                                                        }
                                                                        value={
                                                                            comp.key
                                                                        }
                                                                    >
                                                                        {
                                                                            comp.label
                                                                        }{' '}
                                                                        (Max{' '}
                                                                        {
                                                                            comp.max
                                                                        }
                                                                        )
                                                                    </SelectItem>
                                                                ),
                                                            )}
                                                        </SelectContent>
                                                    </Select>
                                                </div>

                                                <div className="space-y-1.5">
                                                    <Label>
                                                        Included Activity Types
                                                    </Label>
                                                    <div className="flex flex-wrap gap-3 rounded-md border p-2">
                                                        {activityTypes.map(
                                                            (t) => {
                                                                const checked =
                                                                    mappingTypes.includes(
                                                                        t.value,
                                                                    );
                                                                return (
                                                                    <label
                                                                        key={
                                                                            t.value
                                                                        }
                                                                        className="flex items-center gap-1.5 text-xs"
                                                                    >
                                                                        <Checkbox
                                                                            checked={
                                                                                checked
                                                                            }
                                                                            onCheckedChange={(
                                                                                c,
                                                                            ) => {
                                                                                setMappingTypes(
                                                                                    (
                                                                                        prev,
                                                                                    ) =>
                                                                                        c
                                                                                            ? Array.from(
                                                                                                  new Set(
                                                                                                      [
                                                                                                          ...prev,
                                                                                                          t.value,
                                                                                                      ],
                                                                                                  ),
                                                                                              )
                                                                                            : prev.filter(
                                                                                                  (
                                                                                                      x,
                                                                                                  ) =>
                                                                                                      x !==
                                                                                                      t.value,
                                                                                              ),
                                                                                );
                                                                            }}
                                                                        />
                                                                        <span>
                                                                            {
                                                                                t.label
                                                                            }
                                                                        </span>
                                                                    </label>
                                                                );
                                                            },
                                                        )}
                                                    </div>
                                                </div>

                                                <div className="space-y-2">
                                                    <Label>
                                                        Options &amp;
                                                        Confirmation
                                                    </Label>
                                                    <label className="flex items-center gap-2 text-xs">
                                                        <Checkbox
                                                            checked={
                                                                includeHomework
                                                            }
                                                            onCheckedChange={(
                                                                c,
                                                            ) =>
                                                                setIncludeHomework(
                                                                    Boolean(c),
                                                                )
                                                            }
                                                        />
                                                        <span>
                                                            Include Homework by
                                                            default for
                                                            Assignment
                                                        </span>
                                                    </label>
                                                    <Button
                                                        type="button"
                                                        variant="outline"
                                                        size="sm"
                                                        disabled={
                                                            loadingPreview
                                                        }
                                                        onClick={
                                                            handlePreviewMapping
                                                        }
                                                    >
                                                        {loadingPreview
                                                            ? 'Calculating...'
                                                            : 'Preview Mapped Marks'}
                                                    </Button>
                                                </div>
                                            </div>

                                            {currentCompMeta?.last_mapping && (
                                                <Alert>
                                                    <CheckCircle2 className="h-4 w-4" />
                                                    <AlertDescription>
                                                        Last confirmed:{' '}
                                                        {
                                                            currentCompMeta
                                                                .last_mapping
                                                                .confirmed_at
                                                        }{' '}
                                                        by{' '}
                                                        {currentCompMeta
                                                            .last_mapping
                                                            .confirmed_by_name ??
                                                            'Teacher'}{' '}
                                                        (
                                                        {
                                                            currentCompMeta
                                                                .last_mapping
                                                                .applied_rows_count
                                                        }{' '}
                                                        rows)
                                                    </AlertDescription>
                                                </Alert>
                                            )}

                                            {mappingPreview && (
                                                <div className="space-y-3 rounded-lg border p-4">
                                                    <div className="flex flex-wrap items-center justify-between gap-4">
                                                        <div>
                                                            <h3 className="text-sm font-medium">
                                                                Preview:{' '}
                                                                {
                                                                    mappingPreview.component_label
                                                                }{' '}
                                                                (Max{' '}
                                                                {
                                                                    mappingPreview.component_max
                                                                }
                                                                )
                                                            </h3>
                                                            <p className="text-xs text-muted-foreground">
                                                                {
                                                                    mappingPreview.activities_count
                                                                }{' '}
                                                                matching
                                                                activity(ies) ·
                                                                Total possible:{' '}
                                                                {
                                                                    mappingPreview.total_activity_max
                                                                }
                                                            </p>
                                                        </div>
                                                        {abilities.canMapComponents && (
                                                            <div className="flex flex-wrap items-center gap-2">
                                                                <Input
                                                                    placeholder="Confirmation note (optional)"
                                                                    value={
                                                                        mappingNotes
                                                                    }
                                                                    onChange={(
                                                                        e,
                                                                    ) =>
                                                                        setMappingNotes(
                                                                            e
                                                                                .target
                                                                                .value,
                                                                        )
                                                                    }
                                                                    className="w-56"
                                                                />
                                                                <Button
                                                                    type="button"
                                                                    size="sm"
                                                                    disabled={
                                                                        !mappingPreview.can_apply ||
                                                                        applyingMapping
                                                                    }
                                                                    onClick={
                                                                        handleApplyMapping
                                                                    }
                                                                >
                                                                    <CheckCircle2 className="mr-1.5 h-4 w-4" />
                                                                    {applyingMapping
                                                                        ? 'Applying...'
                                                                        : 'Confirm & Apply to Marks Sheet'}
                                                                </Button>
                                                            </div>
                                                        )}
                                                    </div>

                                                    <Table>
                                                        <TableHeader>
                                                            <TableRow>
                                                                <TableHead>
                                                                    Student ID
                                                                </TableHead>
                                                                <TableHead>
                                                                    Name
                                                                </TableHead>
                                                                <TableHead className="text-right">
                                                                    Earned /
                                                                    Possible
                                                                </TableHead>
                                                                <TableHead className="text-right">
                                                                    Activity %
                                                                </TableHead>
                                                                <TableHead className="text-right">
                                                                    Current Mark
                                                                </TableHead>
                                                                <TableHead className="text-right">
                                                                    Proposed
                                                                    Mark
                                                                </TableHead>
                                                                <TableHead className="text-right">
                                                                    Diff
                                                                </TableHead>
                                                            </TableRow>
                                                        </TableHeader>
                                                        <TableBody>
                                                            {mappingPreview.rows.map(
                                                                (r) => (
                                                                    <TableRow
                                                                        key={
                                                                            r.enrollment_id
                                                                        }
                                                                    >
                                                                        <TableCell className="font-mono text-xs">
                                                                            {
                                                                                r.student_code
                                                                            }
                                                                        </TableCell>
                                                                        <TableCell>
                                                                            {
                                                                                r.student_name
                                                                            }
                                                                        </TableCell>
                                                                        <TableCell className="text-right">
                                                                            {
                                                                                r.earned_sum
                                                                            }{' '}
                                                                            /{' '}
                                                                            {
                                                                                r.possible_sum
                                                                            }
                                                                        </TableCell>
                                                                        <TableCell className="text-right">
                                                                            {
                                                                                r.percentage
                                                                            }
                                                                            %
                                                                        </TableCell>
                                                                        <TableCell className="text-right">
                                                                            {r.current_score ??
                                                                                '—'}
                                                                        </TableCell>
                                                                        <TableCell className="text-right font-semibold">
                                                                            {
                                                                                r.proposed_score
                                                                            }
                                                                        </TableCell>
                                                                        <TableCell className="text-right">
                                                                            {r.diff >=
                                                                            0
                                                                                ? `+${r.diff}`
                                                                                : r.diff}
                                                                        </TableCell>
                                                                    </TableRow>
                                                                ),
                                                            )}
                                                        </TableBody>
                                                    </Table>
                                                </div>
                                            )}
                                        </>
                                    )}
                                </CardContent>
                            </Card>
                        </TabsContent>
                    </Tabs>
                )}
            </div>

            <Dialog open={createOpen} onOpenChange={setCreateOpen}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Create Class Activity</DialogTitle>
                        <DialogDescription>
                            Add homework, assignment, project, presentation,
                            quiz, or lab task for {offering.subject_name}.
                        </DialogDescription>
                    </DialogHeader>
                    <form onSubmit={handleCreateActivity} className="space-y-4">
                        <div className="space-y-1.5">
                            <Label>Activity Type</Label>
                            <Select
                                value={createForm.type}
                                onValueChange={(v) =>
                                    setCreateForm((prev) => ({
                                        ...prev,
                                        type: v,
                                    }))
                                }
                            >
                                <SelectTrigger>
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    {activityTypes.map((t) => (
                                        <SelectItem
                                            key={t.value}
                                            value={t.value}
                                        >
                                            {t.label}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </div>

                        <div className="space-y-1.5">
                            <Label htmlFor="act-title">Title</Label>
                            <Input
                                id="act-title"
                                required
                                placeholder="e.g. REST API Mini Project"
                                value={createForm.title}
                                onChange={(e) =>
                                    setCreateForm((prev) => ({
                                        ...prev,
                                        title: e.target.value,
                                    }))
                                }
                            />
                        </div>

                        <div className="grid gap-3 sm:grid-cols-2">
                            <div className="space-y-1.5">
                                <Label htmlFor="act-due">
                                    Due Date &amp; Time
                                </Label>
                                <Input
                                    id="act-due"
                                    type="datetime-local"
                                    value={createForm.due_at}
                                    onChange={(e) =>
                                        setCreateForm((prev) => ({
                                            ...prev,
                                            due_at: e.target.value,
                                        }))
                                    }
                                />
                            </div>
                            <div className="space-y-1.5">
                                <Label htmlFor="act-max">Max Marks</Label>
                                <Input
                                    id="act-max"
                                    type="number"
                                    min="1"
                                    step="0.5"
                                    required
                                    value={createForm.max_marks}
                                    onChange={(e) =>
                                        setCreateForm((prev) => ({
                                            ...prev,
                                            max_marks: e.target.value,
                                        }))
                                    }
                                />
                            </div>
                        </div>

                        <div className="space-y-1.5">
                            <Label htmlFor="act-desc">
                                Instructions / Description
                            </Label>
                            <Textarea
                                id="act-desc"
                                rows={3}
                                value={createForm.description}
                                onChange={(e) =>
                                    setCreateForm((prev) => ({
                                        ...prev,
                                        description: e.target.value,
                                    }))
                                }
                            />
                        </div>

                        <DialogFooter>
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() => setCreateOpen(false)}
                            >
                                Cancel
                            </Button>
                            <Button type="submit">Create Activity</Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </>
    );
}

ActivitiesShow.layout = {
    breadcrumbs: [
        { title: 'Class Activities', href: activitiesIndex() },
        { title: 'Manage Offering', href: activityShow(1) },
    ],
};
