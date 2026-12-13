import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { Pencil, Plus, Search, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { SetupHeader } from '@/components/setup-header';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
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
import {
    destroy as destroyProgram,
    index as programsIndex,
    show as showProgram,
    store as storeProgram,
    update as updateProgram,
} from '@/routes/programs';
import { destroy as destroyTrack, store as storeTrack } from '@/routes/tracks';
import type { EnumOption, ProgramRecord } from '@/types/academic';

export default function ProgramsIndex({
    programs,
    filters,
    credentialTypes,
}: {
    programs: ProgramRecord[];
    filters: { search: string; credential_type: string };
    credentialTypes: EnumOption[];
}) {
    const { auth } = usePage().props;
    const canManage = auth.can?.manageCatalog ?? false;
    const canEdit = auth.can?.editCatalog ?? false;

    const [search, setSearch] = useState(filters.search);
    const [credType, setCredType] = useState(filters.credential_type || 'all');
    const [dialogOpen, setDialogOpen] = useState(false);
    const [editing, setEditing] = useState<ProgramRecord | null>(null);
    const [trackDialogProgram, setTrackDialogProgram] =
        useState<ProgramRecord | null>(null);

    const form = useForm({
        code: '',
        name: '',
        credential_type: credentialTypes[0]?.value ?? 'diploma',
        duration_months: '12',
        has_tracks: false,
        is_active: true,
    });

    const trackForm = useForm({
        program_id: 0,
        code: '',
        name: '',
        is_active: true,
    });

    const applyFilter = () => {
        router.get(
            programsIndex.url({
                query: {
                    search: search || undefined,
                    credential_type: credType !== 'all' ? credType : undefined,
                },
            }),
            {},
            { preserveState: true, replace: true },
        );
    };

    const openCreate = () => {
        setEditing(null);
        form.reset();
        setDialogOpen(true);
    };

    const openEdit = (program: ProgramRecord) => {
        setEditing(program);
        form.setData({
            code: program.code,
            name: program.name,
            credential_type: program.credential_type,
            duration_months: program.duration_months
                ? String(program.duration_months)
                : '',
            has_tracks: program.has_tracks,
            is_active: program.is_active,
        });
        setDialogOpen(true);
    };

    const submitProgram = (e: React.FormEvent) => {
        e.preventDefault();
        if (editing) {
            form.patch(updateProgram.url(editing.id), {
                onSuccess: () => setDialogOpen(false),
            });
        } else {
            form.post(storeProgram.url(), {
                onSuccess: () => setDialogOpen(false),
            });
        }
    };

    const submitTrack = (e: React.FormEvent) => {
        e.preventDefault();
        trackForm.post(storeTrack.url(), {
            onSuccess: () => {
                trackForm.setData({
                    program_id: trackForm.data.program_id,
                    code: '',
                    name: '',
                    is_active: true,
                });
                setTrackDialogProgram(null);
            },
        });
    };

    return (
        <>
            <Head title="Courses" />
            <div className="flex flex-1 flex-col gap-6 p-4 md:p-6">
                <SetupHeader title="Courses" module="programs">
                    {canManage && (
                        <Button size="sm" onClick={openCreate}>
                            <Plus /> New course
                        </Button>
                    )}
                </SetupHeader>

                <Card>
                    <CardHeader>
                        <CardTitle className="text-base">Filters</CardTitle>
                    </CardHeader>
                    <CardContent className="flex flex-wrap gap-3">
                        <Input
                            placeholder="Search code or name..."
                            value={search}
                            onChange={(e) => setSearch(e.target.value)}
                            className="max-w-xs"
                        />
                        <Select
                            value={credType}
                            onValueChange={(v) => setCredType(v)}
                        >
                            <SelectTrigger className="w-[200px]">
                                <SelectValue placeholder="Credential type" />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="all">All types</SelectItem>
                                {credentialTypes.map((ct) => (
                                    <SelectItem key={ct.value} value={ct.value}>
                                        {ct.label}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                        <Button variant="secondary" onClick={applyFilter}>
                            <Search className="mr-2 h-4 w-4" /> Apply
                        </Button>
                    </CardContent>
                </Card>

                <Card>
                    <CardContent className="pt-6">
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Code</TableHead>
                                    <TableHead>Course name</TableHead>
                                    <TableHead>Subjects</TableHead>
                                    <TableHead>Type</TableHead>
                                    <TableHead>Tracks</TableHead>
                                    <TableHead>Status</TableHead>
                                    <TableHead className="text-right">
                                        Actions
                                    </TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {programs.map((program) => (
                                    <TableRow key={program.id}>
                                        <TableCell className="font-mono font-semibold">
                                            {program.code}
                                        </TableCell>
                                        <TableCell>{program.name}</TableCell>
                                        <TableCell>
                                            <Button
                                                asChild
                                                size="sm"
                                                variant="outline"
                                            >
                                                <Link
                                                    href={showProgram(
                                                        program.id,
                                                    )}
                                                >
                                                    {program.program_subjects_count
                                                        ? `${program.program_subjects_count} subjects`
                                                        : 'Add subjects'}
                                                </Link>
                                            </Button>
                                        </TableCell>
                                        <TableCell>
                                            <Badge variant="outline">
                                                {program.credential_type}
                                            </Badge>
                                        </TableCell>
                                        <TableCell>
                                            <div className="flex flex-wrap items-center gap-1.5">
                                                {(program.tracks ?? []).map(
                                                    (track) => (
                                                        <Badge
                                                            key={track.id}
                                                            variant="secondary"
                                                            className="gap-1"
                                                        >
                                                            {track.code} (
                                                            {track.name})
                                                            {canManage && (
                                                                <button
                                                                    type="button"
                                                                    className="ml-1 text-destructive"
                                                                    onClick={() =>
                                                                        router.delete(
                                                                            destroyTrack.url(
                                                                                track.id,
                                                                            ),
                                                                        )
                                                                    }
                                                                    aria-label={`Delete track ${track.code}`}
                                                                >
                                                                    ×
                                                                </button>
                                                            )}
                                                        </Badge>
                                                    ),
                                                )}
                                                {canManage && (
                                                    <Button
                                                        size="sm"
                                                        variant="ghost"
                                                        onClick={() => {
                                                            setTrackDialogProgram(
                                                                program,
                                                            );
                                                            trackForm.setData({
                                                                program_id:
                                                                    program.id,
                                                                code: '',
                                                                name: '',
                                                                is_active: true,
                                                            });
                                                        }}
                                                    >
                                                        + Track
                                                    </Button>
                                                )}
                                            </div>
                                        </TableCell>
                                        <TableCell>
                                            <Badge
                                                variant={
                                                    program.is_active
                                                        ? 'default'
                                                        : 'secondary'
                                                }
                                            >
                                                {program.is_active
                                                    ? 'Active'
                                                    : 'Inactive'}
                                            </Badge>
                                        </TableCell>
                                        <TableCell className="space-x-2 text-right">
                                            {canEdit && (
                                                <Button
                                                    size="sm"
                                                    variant="ghost"
                                                    onClick={() =>
                                                        openEdit(program)
                                                    }
                                                >
                                                    <Pencil className="h-4 w-4" />
                                                </Button>
                                            )}
                                            {canManage && (
                                                <Button
                                                    size="sm"
                                                    variant="ghost"
                                                    onClick={() =>
                                                        router.delete(
                                                            destroyProgram.url(
                                                                program.id,
                                                            ),
                                                        )
                                                    }
                                                >
                                                    <Trash2 className="h-4 w-4 text-destructive" />
                                                </Button>
                                            )}
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    </CardContent>
                </Card>

                <Dialog open={dialogOpen} onOpenChange={setDialogOpen}>
                    <DialogContent>
                        <DialogHeader>
                            <DialogTitle>
                                {editing ? 'Edit course' : 'New course'}
                            </DialogTitle>
                            <DialogDescription>
                                For example DSE, Diploma in Software
                                Engineering.
                            </DialogDescription>
                        </DialogHeader>
                        <form onSubmit={submitProgram} className="space-y-4">
                            <div className="grid gap-3 sm:grid-cols-2">
                                <div className="space-y-1">
                                    <Label htmlFor="prog-code">Code</Label>
                                    <Input
                                        id="prog-code"
                                        value={form.data.code}
                                        onChange={(e) =>
                                            form.setData('code', e.target.value)
                                        }
                                        required
                                    />
                                    {form.errors.code && (
                                        <p className="text-xs text-destructive">
                                            {form.errors.code}
                                        </p>
                                    )}
                                </div>
                                <div className="space-y-1">
                                    <Label htmlFor="prog-cred">Type</Label>
                                    <Select
                                        value={form.data.credential_type}
                                        onValueChange={(v) =>
                                            form.setData('credential_type', v)
                                        }
                                    >
                                        <SelectTrigger id="prog-cred">
                                            <SelectValue />
                                        </SelectTrigger>
                                        <SelectContent>
                                            {credentialTypes.map((ct) => (
                                                <SelectItem
                                                    key={ct.value}
                                                    value={ct.value}
                                                >
                                                    {ct.label}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                </div>
                            </div>
                            <div className="space-y-1">
                                <Label htmlFor="prog-name">Name</Label>
                                <Input
                                    id="prog-name"
                                    value={form.data.name}
                                    onChange={(e) =>
                                        form.setData('name', e.target.value)
                                    }
                                    required
                                />
                            </div>
                            <div className="space-y-1">
                                <Label htmlFor="prog-dur">
                                    Duration (months)
                                </Label>
                                <Input
                                    id="prog-dur"
                                    type="number"
                                    value={form.data.duration_months}
                                    onChange={(e) =>
                                        form.setData(
                                            'duration_months',
                                            e.target.value,
                                        )
                                    }
                                />
                            </div>
                            <div className="flex items-center gap-6">
                                <label className="flex items-center gap-2 text-sm">
                                    <Checkbox
                                        checked={form.data.has_tracks}
                                        onCheckedChange={(checked) =>
                                            form.setData(
                                                'has_tracks',
                                                Boolean(checked),
                                            )
                                        }
                                    />
                                    Has specialization tracks
                                </label>
                                <label className="flex items-center gap-2 text-sm">
                                    <Checkbox
                                        checked={form.data.is_active}
                                        onCheckedChange={(checked) =>
                                            form.setData(
                                                'is_active',
                                                Boolean(checked),
                                            )
                                        }
                                    />
                                    Active
                                </label>
                            </div>
                            <DialogFooter>
                                <Button
                                    type="submit"
                                    disabled={form.processing}
                                >
                                    Save course
                                </Button>
                            </DialogFooter>
                        </form>
                    </DialogContent>
                </Dialog>

                <Dialog
                    open={trackDialogProgram !== null}
                    onOpenChange={(open) =>
                        !open && setTrackDialogProgram(null)
                    }
                >
                    <DialogContent>
                        <DialogHeader>
                            <DialogTitle>
                                Add Track — {trackDialogProgram?.code}
                            </DialogTitle>
                            <DialogDescription>
                                Add a specialization track for{' '}
                                {trackDialogProgram?.name}.
                            </DialogDescription>
                        </DialogHeader>
                        <form onSubmit={submitTrack} className="space-y-4">
                            <div className="space-y-1">
                                <Label htmlFor="track-code">Track Code</Label>
                                <Input
                                    id="track-code"
                                    value={trackForm.data.code}
                                    onChange={(e) =>
                                        trackForm.setData(
                                            'code',
                                            e.target.value,
                                        )
                                    }
                                    required
                                />
                            </div>
                            <div className="space-y-1">
                                <Label htmlFor="track-name">Track Name</Label>
                                <Input
                                    id="track-name"
                                    value={trackForm.data.name}
                                    onChange={(e) =>
                                        trackForm.setData(
                                            'name',
                                            e.target.value,
                                        )
                                    }
                                    required
                                />
                            </div>
                            <DialogFooter>
                                <Button
                                    type="submit"
                                    disabled={trackForm.processing}
                                >
                                    Create Track
                                </Button>
                            </DialogFooter>
                        </form>
                    </DialogContent>
                </Dialog>
            </div>
        </>
    );
}

ProgramsIndex.layout = {
    breadcrumbs: [{ title: 'Courses', href: programsIndex() }],
};
