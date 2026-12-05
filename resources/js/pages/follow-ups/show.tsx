import { Head, Link, router } from '@inertiajs/react';
import { ArrowLeft, Calendar, CheckCircle2, PhoneCall } from 'lucide-react';
import { useState } from 'react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Textarea } from '@/components/ui/textarea';
import {
    index as followUpsIndex,
    update as updateFollowUpRoute,
} from '@/routes/follow-ups';
import { store as storeFollowUpLogRoute } from '@/routes/follow-ups/logs';

type FollowUpLogRow = {
    id: number;
    logged_at: string | null;
    outcome_code: string | null;
    remarks: string;
    next_action_date: string | null;
    contacted_phone: string | null;
    source: string;
    source_sheet: string | null;
    logged_by?: { id: number; name: string } | null;
};

type FollowUpCaseDetail = {
    id: number;
    status: string;
    trigger_type: string;
    absent_count: number;
    last_absent_date: string | null;
    next_action_date: string | null;
    summary_note: string | null;
    opened_at: string;
    resolved_at: string | null;
    resolution_reason: string | null;
    auto_closed: boolean;
    assigned_to: number | null;
    student: {
        id: number;
        student_code: string;
        name: string;
        phone: string | null;
        email: string | null;
    };
    offering: {
        id: number;
        subject?: { name: string };
        batch?: { label: string };
    } | null;
    assignee: { id: number; name: string } | null;
    logs: FollowUpLogRow[];
};

export default function FollowUpShow({
    followUpCase,
    assignees,
    statusOptions,
    outcomeOptions,
    canManage,
}: {
    followUpCase: FollowUpCaseDetail;
    assignees: Array<{ id: number; name: string }>;
    statusOptions: Array<{ value: string; label: string }>;
    outcomeOptions: Array<{ value: string; label: string }>;
    canManage: boolean;
}) {
    const [caseStatus, setCaseStatus] = useState(followUpCase.status);
    const [assignedTo, setAssignedTo] = useState(
        followUpCase.assigned_to ? String(followUpCase.assigned_to) : 'none',
    );
    const [nextActionDate, setNextActionDate] = useState(
        followUpCase.next_action_date?.slice(0, 10) ?? '',
    );
    const [resolutionReason, setResolutionReason] = useState(
        followUpCase.resolution_reason ?? '',
    );

    const [logDate, setLogDate] = useState(
        new Date().toISOString().slice(0, 10),
    );
    const [outcomeCode, setOutcomeCode] = useState(
        outcomeOptions[0]?.value ?? 'PHR',
    );
    const [remarks, setRemarks] = useState('');
    const [logPhone, setLogPhone] = useState(followUpCase.student.phone ?? '');
    const [logNextDate, setLogNextDate] = useState('');

    const saveCaseMeta = (e: React.FormEvent) => {
        e.preventDefault();
        router.patch(updateFollowUpRoute.url(followUpCase.id), {
            status: caseStatus,
            assigned_to: assignedTo !== 'none' ? Number(assignedTo) : null,
            next_action_date: nextActionDate || null,
            resolution_reason: resolutionReason || null,
        });
    };

    const submitLog = (e: React.FormEvent) => {
        e.preventDefault();
        router.post(
            storeFollowUpLogRoute.url(followUpCase.id),
            {
                logged_at: logDate,
                outcome_code: outcomeCode,
                remarks,
                contacted_phone: logPhone || null,
                next_action_date: logNextDate || null,
            },
            {
                onSuccess: () => {
                    setRemarks('');
                    setLogNextDate('');
                },
            },
        );
    };

    return (
        <>
            <Head title={`Follow-Up Case #${followUpCase.id}`} />
            <div className="flex flex-1 flex-col gap-6 p-4 md:p-6">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <div>
                        <Button
                            asChild
                            variant="ghost"
                            size="sm"
                            className="mb-1 px-0"
                        >
                            <Link href={followUpsIndex()}>
                                <ArrowLeft className="mr-1.5 h-4 w-4" />
                                All Follow-Up Cases
                            </Link>
                        </Button>
                        <div className="flex flex-wrap items-center gap-2">
                            <h1 className="text-2xl font-semibold">
                                Case #{followUpCase.id} —{' '}
                                {followUpCase.student.name}
                            </h1>
                            <Badge
                                variant={
                                    followUpCase.status === 'resolved'
                                        ? 'secondary'
                                        : 'default'
                                }
                            >
                                {followUpCase.status}
                                {followUpCase.auto_closed
                                    ? ' (Auto-Closed)'
                                    : ''}
                            </Badge>
                        </div>
                        <p className="text-sm text-muted-foreground">
                            ID: {followUpCase.student.student_code} • Phone:{' '}
                            {followUpCase.student.phone ?? '—'} • Trigger:{' '}
                            {followUpCase.trigger_type} • Absences:{' '}
                            {followUpCase.absent_count}
                            {followUpCase.offering
                                ? ` • ${followUpCase.offering.batch?.label} — ${followUpCase.offering.subject?.name}`
                                : ''}
                        </p>
                    </div>
                </div>

                {followUpCase.resolution_reason && (
                    <Card className="border-emerald-200 bg-emerald-50/50 dark:bg-emerald-950/20">
                        <CardContent className="flex items-center gap-2 py-3 text-sm">
                            <CheckCircle2 className="h-4 w-4 text-emerald-600" />
                            <span>{followUpCase.resolution_reason}</span>
                        </CardContent>
                    </Card>
                )}

                <div className="grid gap-6 lg:grid-cols-3">
                    <Card className="lg:col-span-1">
                        <CardHeader>
                            <CardTitle>Case Governance</CardTitle>
                            <CardDescription>
                                Assign follow-up owner, status, and scheduled
                                next action.
                            </CardDescription>
                        </CardHeader>
                        <CardContent>
                            <form onSubmit={saveCaseMeta} className="space-y-3">
                                <div className="space-y-1">
                                    <Label>Status</Label>
                                    <Select
                                        value={caseStatus}
                                        disabled={!canManage}
                                        onValueChange={setCaseStatus}
                                    >
                                        <SelectTrigger>
                                            <SelectValue />
                                        </SelectTrigger>
                                        <SelectContent>
                                            {statusOptions.map((s) => (
                                                <SelectItem
                                                    key={s.value}
                                                    value={s.value}
                                                >
                                                    {s.label}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                </div>
                                <div className="space-y-1">
                                    <Label>Assignee</Label>
                                    <Select
                                        value={assignedTo}
                                        disabled={!canManage}
                                        onValueChange={setAssignedTo}
                                    >
                                        <SelectTrigger>
                                            <SelectValue />
                                        </SelectTrigger>
                                        <SelectContent>
                                            <SelectItem value="none">
                                                Unassigned
                                            </SelectItem>
                                            {assignees.map((a) => (
                                                <SelectItem
                                                    key={a.id}
                                                    value={String(a.id)}
                                                >
                                                    {a.name}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                </div>
                                <div className="space-y-1">
                                    <Label>Next Action Date</Label>
                                    <Input
                                        type="date"
                                        disabled={!canManage}
                                        value={nextActionDate}
                                        onChange={(e) =>
                                            setNextActionDate(e.target.value)
                                        }
                                    />
                                </div>
                                {caseStatus === 'resolved' && (
                                    <div className="space-y-1">
                                        <Label>Resolution Reason</Label>
                                        <Input
                                            disabled={!canManage}
                                            value={resolutionReason}
                                            onChange={(e) =>
                                                setResolutionReason(
                                                    e.target.value,
                                                )
                                            }
                                        />
                                    </div>
                                )}
                                {canManage && (
                                    <Button type="submit" className="w-full">
                                        Save Case Updates
                                    </Button>
                                )}
                            </form>
                        </CardContent>
                    </Card>

                    <div className="space-y-6 lg:col-span-2">
                        {canManage && (
                            <Card>
                                <CardHeader>
                                    <CardTitle>
                                        Log Call / Follow-Up Entry
                                    </CardTitle>
                                    <CardDescription>
                                        Record dated call outcomes and free-text
                                        notes in Bangla or English.
                                    </CardDescription>
                                </CardHeader>
                                <CardContent>
                                    <form
                                        onSubmit={submitLog}
                                        className="space-y-3"
                                    >
                                        <div className="grid gap-3 sm:grid-cols-3">
                                            <div className="space-y-1">
                                                <Label>Call Date</Label>
                                                <Input
                                                    type="date"
                                                    required
                                                    value={logDate}
                                                    onChange={(e) =>
                                                        setLogDate(
                                                            e.target.value,
                                                        )
                                                    }
                                                />
                                            </div>
                                            <div className="space-y-1">
                                                <Label>Outcome Code</Label>
                                                <Select
                                                    value={outcomeCode}
                                                    onValueChange={
                                                        setOutcomeCode
                                                    }
                                                >
                                                    <SelectTrigger>
                                                        <SelectValue />
                                                    </SelectTrigger>
                                                    <SelectContent>
                                                        {outcomeOptions.map(
                                                            (opt) => (
                                                                <SelectItem
                                                                    key={
                                                                        opt.value
                                                                    }
                                                                    value={
                                                                        opt.value
                                                                    }
                                                                >
                                                                    {opt.label}
                                                                </SelectItem>
                                                            ),
                                                        )}
                                                    </SelectContent>
                                                </Select>
                                            </div>
                                            <div className="space-y-1">
                                                <Label>Next Action Date</Label>
                                                <Input
                                                    type="date"
                                                    value={logNextDate}
                                                    onChange={(e) =>
                                                        setLogNextDate(
                                                            e.target.value,
                                                        )
                                                    }
                                                />
                                            </div>
                                        </div>

                                        <div className="grid gap-3 sm:grid-cols-3">
                                            <div className="space-y-1 sm:col-span-1">
                                                <Label>Phone Called</Label>
                                                <Input
                                                    value={logPhone}
                                                    onChange={(e) =>
                                                        setLogPhone(
                                                            e.target.value,
                                                        )
                                                    }
                                                />
                                            </div>
                                            <div className="space-y-1 sm:col-span-2">
                                                <Label>
                                                    Remarks (Bangla / English)
                                                </Label>
                                                <Textarea
                                                    required
                                                    rows={2}
                                                    placeholder="উদাঃ শিক্ষার্থী অসুস্থ / Will attend from next class"
                                                    value={remarks}
                                                    onChange={(e) =>
                                                        setRemarks(
                                                            e.target.value,
                                                        )
                                                    }
                                                />
                                            </div>
                                        </div>

                                        <Button type="submit">
                                            <PhoneCall className="mr-1.5 h-4 w-4" />
                                            Add Call Log
                                        </Button>
                                    </form>
                                </CardContent>
                            </Card>
                        )}

                        <Card>
                            <CardHeader>
                                <CardTitle>
                                    Follow-Up Log Timeline (
                                    {followUpCase.logs.length})
                                </CardTitle>
                            </CardHeader>
                            <CardContent className="space-y-3">
                                {followUpCase.logs.length === 0 && (
                                    <p className="text-sm text-muted-foreground">
                                        No call log entries yet.
                                    </p>
                                )}
                                {followUpCase.logs.map((log) => (
                                    <div
                                        key={log.id}
                                        className="rounded-lg border p-3"
                                    >
                                        <div className="flex flex-wrap items-center justify-between gap-2">
                                            <div className="flex items-center gap-2">
                                                {log.outcome_code && (
                                                    <Badge variant="default">
                                                        {log.outcome_code}
                                                    </Badge>
                                                )}
                                                <span className="flex items-center gap-1 text-xs font-medium">
                                                    <Calendar className="h-3 w-3" />
                                                    {log.logged_at?.slice(
                                                        0,
                                                        10,
                                                    ) ?? 'Undated'}
                                                </span>
                                                <Badge
                                                    variant="outline"
                                                    className="text-[10px]"
                                                >
                                                    {log.source}
                                                    {log.source_sheet
                                                        ? ` (${log.source_sheet})`
                                                        : ''}
                                                </Badge>
                                            </div>
                                            <span className="text-xs text-muted-foreground">
                                                {log.logged_by?.name ??
                                                    'System'}
                                                {log.contacted_phone
                                                    ? ` • ${log.contacted_phone}`
                                                    : ''}
                                            </span>
                                        </div>
                                        <p className="mt-2 text-sm whitespace-pre-wrap">
                                            {log.remarks}
                                        </p>
                                    </div>
                                ))}
                            </CardContent>
                        </Card>
                    </div>
                </div>
            </div>
        </>
    );
}
