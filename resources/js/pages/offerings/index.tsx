import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { ClipboardCheck, Eye, FileText, Plus, Search } from 'lucide-react';
import { useState } from 'react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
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
import { edit as marksEdit } from '@/routes/marks';
import {
    index as offeringsIndex,
    show as showOffering,
    store as storeOffering,
} from '@/routes/offerings';
import { show as showTabulation } from '@/routes/tabulations';
import type { EnumOption, PaginatedData, TrackRecord } from '@/types/academic';

type OfferingRow = {
    id: number;
    assessment_type: string;
    shift: string;
    schedule: string | null;
    status: string;
    marks_workflow_status: string;
    batch: { id: number; label: string };
    subject: { id: number; code: string; name: string };
    semester: { id: number; name: string };
    teacher?: { id: number; name: string } | null;
    assessment_scheme?: { id: number; name: string } | null;
};

export default function OfferingsIndex({
    offerings,
    filters,
    batches,
    subjects,
    semesters,
    teachers,
    tracks,
    programs,
    schemes,
    assessmentTypes,
    shifts,
    statuses,
}: {
    offerings: PaginatedData<OfferingRow>;
    filters: {
        search: string;
        batch_id: number | null;
        semester_id: number | null;
    };
    batches: Array<{ id: number; label: string }>;
    subjects: Array<{ id: number; code: string; name: string }>;
    semesters: Array<{ id: number; name: string }>;
    teachers: Array<{ id: number; name: string }>;
    tracks: TrackRecord[];
    programs: Array<{ id: number; code: string; name: string }>;
    schemes: Array<{ id: number; code: string; name: string; version: number }>;
    assessmentTypes: EnumOption[];
    shifts: EnumOption[];
    statuses: EnumOption[];
}) {
    const { auth } = usePage().props;
    const canManage = auth.can?.manageOfferings ?? false;

    const [search, setSearch] = useState(filters.search);
    const [batchId, setBatchId] = useState(
        filters.batch_id ? String(filters.batch_id) : 'all',
    );
    const [dialogOpen, setDialogOpen] = useState(false);

    const form = useForm({
        batch_id: String(batches[0]?.id ?? ''),
        subject_id: String(subjects[0]?.id ?? ''),
        semester_id: String(semesters[0]?.id ?? ''),
        teacher_id: teachers[0] ? String(teachers[0].id) : 'none',
        track_id: tracks[0] ? 'none' : 'none',
        assessment_scheme_id: schemes[0] ? String(schemes[0].id) : 'none',
        assessment_type: assessmentTypes[0]?.value ?? 'final',
        shift: shifts[1]?.value ?? 'afternoon',
        schedule: '',
        room: '',
        status: statuses[1]?.value ?? 'active',
        program_ids: programs[0] ? [programs[0].id] : ([] as number[]),
    });

    const applyFilter = () => {
        router.get(
            offeringsIndex.url({
                query: {
                    search: search || undefined,
                    batch_id: batchId !== 'all' ? batchId : undefined,
                },
            }),
            {},
            { preserveState: true, replace: true },
        );
    };

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        router.post(
            storeOffering.url(),
            {
                ...form.data,
                teacher_id:
                    form.data.teacher_id === 'none'
                        ? null
                        : Number(form.data.teacher_id),
                track_id:
                    form.data.track_id === 'none'
                        ? null
                        : Number(form.data.track_id),
                assessment_scheme_id:
                    form.data.assessment_scheme_id === 'none'
                        ? null
                        : Number(form.data.assessment_scheme_id),
            },
            { onSuccess: () => setDialogOpen(false) },
        );
    };

    return (
        <>
            <Head title="Course Offerings" />
            <div className="flex flex-1 flex-col gap-6 p-4 md:p-6">
                <div className="flex flex-wrap items-center justify-between gap-4">
                    <div>
                        <h1 className="text-2xl font-semibold">
                            Course Offerings
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            Batch × Subject × Semester × Teacher assignments and
                            grading workflows.
                        </p>
                    </div>
                    {canManage && (
                        <Button onClick={() => setDialogOpen(true)}>
                            <Plus className="mr-2 h-4 w-4" /> New Offering
                        </Button>
                    )}
                </div>

                <div className="flex flex-wrap gap-3">
                    <Input
                        placeholder="Search subject..."
                        value={search}
                        onChange={(e) => setSearch(e.target.value)}
                        className="max-w-xs"
                    />
                    <Select value={batchId} onValueChange={setBatchId}>
                        <SelectTrigger className="w-[180px]">
                            <SelectValue placeholder="Batch" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="all">All batches</SelectItem>
                            {batches.map((b) => (
                                <SelectItem key={b.id} value={String(b.id)}>
                                    {b.label}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                    <Button variant="secondary" onClick={applyFilter}>
                        <Search className="mr-2 h-4 w-4" /> Filter
                    </Button>
                </div>

                <Card>
                    <CardContent className="pt-6">
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Batch / Sem</TableHead>
                                    <TableHead>Subject</TableHead>
                                    <TableHead>Type / Shift</TableHead>
                                    <TableHead>Teacher</TableHead>
                                    <TableHead>Marks Status</TableHead>
                                    <TableHead className="text-right">
                                        Actions
                                    </TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {offerings.data.map((o) => (
                                    <TableRow key={o.id}>
                                        <TableCell>
                                            <div className="font-medium">
                                                {o.batch.label}
                                            </div>
                                            <div className="text-xs text-muted-foreground">
                                                {o.semester.name}
                                            </div>
                                        </TableCell>
                                        <TableCell>
                                            <div className="font-medium">
                                                {o.subject.name}
                                            </div>
                                            <div className="text-xs text-muted-foreground">
                                                {o.assessment_scheme?.name ??
                                                    'No scheme'}
                                            </div>
                                        </TableCell>
                                        <TableCell>
                                            <Badge variant="outline">
                                                {o.assessment_type} • {o.shift}
                                            </Badge>
                                        </TableCell>
                                        <TableCell>
                                            {o.teacher?.name ?? 'Unassigned'}
                                        </TableCell>
                                        <TableCell>
                                            <Badge variant="secondary">
                                                {o.marks_workflow_status.toUpperCase()}
                                            </Badge>
                                        </TableCell>
                                        <TableCell className="space-x-1 text-right">
                                            <Button
                                                asChild
                                                size="sm"
                                                variant="ghost"
                                            >
                                                <Link href={showOffering(o.id)}>
                                                    <Eye className="h-4 w-4" />
                                                </Link>
                                            </Button>
                                            <Button
                                                asChild
                                                size="sm"
                                                variant="outline"
                                            >
                                                <Link href={marksEdit(o.id)}>
                                                    <ClipboardCheck className="mr-1 h-3.5 w-3.5" />
                                                    Marks
                                                </Link>
                                            </Button>
                                            <Button
                                                asChild
                                                size="sm"
                                                variant="ghost"
                                            >
                                                <Link
                                                    href={showTabulation(o.id)}
                                                >
                                                    <FileText className="h-4 w-4" />
                                                </Link>
                                            </Button>
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    </CardContent>
                </Card>

                <Dialog open={dialogOpen} onOpenChange={setDialogOpen}>
                    <DialogContent className="max-w-xl">
                        <DialogHeader>
                            <DialogTitle>Create Course Offering</DialogTitle>
                            <DialogDescription>
                                Assign batch, subject, semester, instructor, and
                                scheme.
                            </DialogDescription>
                        </DialogHeader>
                        <form onSubmit={submit} className="space-y-4">
                            <div className="grid gap-3 sm:grid-cols-2">
                                <div className="space-y-1">
                                    <Label>Batch</Label>
                                    <Select
                                        value={form.data.batch_id}
                                        onValueChange={(v) =>
                                            form.setData('batch_id', v)
                                        }
                                    >
                                        <SelectTrigger>
                                            <SelectValue />
                                        </SelectTrigger>
                                        <SelectContent>
                                            {batches.map((b) => (
                                                <SelectItem
                                                    key={b.id}
                                                    value={String(b.id)}
                                                >
                                                    {b.label}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                </div>
                                <div className="space-y-1">
                                    <Label>Subject</Label>
                                    <Select
                                        value={form.data.subject_id}
                                        onValueChange={(v) =>
                                            form.setData('subject_id', v)
                                        }
                                    >
                                        <SelectTrigger>
                                            <SelectValue />
                                        </SelectTrigger>
                                        <SelectContent>
                                            {subjects.map((s) => (
                                                <SelectItem
                                                    key={s.id}
                                                    value={String(s.id)}
                                                >
                                                    {s.code} — {s.name}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                </div>
                                <div className="space-y-1">
                                    <Label>Semester</Label>
                                    <Select
                                        value={form.data.semester_id}
                                        onValueChange={(v) =>
                                            form.setData('semester_id', v)
                                        }
                                    >
                                        <SelectTrigger>
                                            <SelectValue />
                                        </SelectTrigger>
                                        <SelectContent>
                                            {semesters.map((s) => (
                                                <SelectItem
                                                    key={s.id}
                                                    value={String(s.id)}
                                                >
                                                    {s.name}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                </div>
                                <div className="space-y-1">
                                    <Label>Teacher</Label>
                                    <Select
                                        value={form.data.teacher_id}
                                        onValueChange={(v) =>
                                            form.setData('teacher_id', v)
                                        }
                                    >
                                        <SelectTrigger>
                                            <SelectValue />
                                        </SelectTrigger>
                                        <SelectContent>
                                            <SelectItem value="none">
                                                Unassigned
                                            </SelectItem>
                                            {teachers.map((t) => (
                                                <SelectItem
                                                    key={t.id}
                                                    value={String(t.id)}
                                                >
                                                    {t.name}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                </div>
                                <div className="space-y-1">
                                    <Label>Assessment Type</Label>
                                    <Select
                                        value={form.data.assessment_type}
                                        onValueChange={(v) =>
                                            form.setData('assessment_type', v)
                                        }
                                    >
                                        <SelectTrigger>
                                            <SelectValue />
                                        </SelectTrigger>
                                        <SelectContent>
                                            {assessmentTypes.map((at) => (
                                                <SelectItem
                                                    key={at.value}
                                                    value={at.value}
                                                >
                                                    {at.label}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                </div>
                                <div className="space-y-1">
                                    <Label>Scheme</Label>
                                    <Select
                                        value={form.data.assessment_scheme_id}
                                        onValueChange={(v) =>
                                            form.setData(
                                                'assessment_scheme_id',
                                                v,
                                            )
                                        }
                                    >
                                        <SelectTrigger>
                                            <SelectValue />
                                        </SelectTrigger>
                                        <SelectContent>
                                            {schemes.map((sc) => (
                                                <SelectItem
                                                    key={sc.id}
                                                    value={String(sc.id)}
                                                >
                                                    {sc.name}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                </div>
                            </div>
                            <DialogFooter>
                                <Button type="submit">Create Offering</Button>
                            </DialogFooter>
                        </form>
                    </DialogContent>
                </Dialog>
            </div>
        </>
    );
}

OfferingsIndex.layout = {
    breadcrumbs: [{ title: 'Offerings', href: offeringsIndex() }],
};
