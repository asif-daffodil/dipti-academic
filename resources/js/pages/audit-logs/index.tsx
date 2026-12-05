import { Head, router } from '@inertiajs/react';
import { Search } from 'lucide-react';
import { useState } from 'react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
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
import { index as auditLogsIndex } from '@/routes/audit-logs';
import type { PaginatedData } from '@/types/academic';

type AuditLogRow = {
    id: number;
    event: string;
    auditable_type: string;
    auditable_id: number;
    reason: string | null;
    old_values: Record<string, unknown> | null;
    new_values: Record<string, unknown> | null;
    created_at: string;
    user?: { name: string; role: string } | null;
};

export default function AuditLogsIndex({
    logs,
    filters,
}: {
    logs: PaginatedData<AuditLogRow>;
    filters: { search: string; event: string };
}) {
    const [search, setSearch] = useState(filters.search);
    const [event, setEvent] = useState(filters.event || 'all');

    const applyFilter = () => {
        router.get(
            auditLogsIndex.url({
                query: {
                    search: search || undefined,
                    event: event !== 'all' ? event : undefined,
                },
            }),
            {},
            { preserveState: true, replace: true },
        );
    };

    return (
        <>
            <Head title="Audit Logs" />
            <div className="flex flex-1 flex-col gap-6 p-4 md:p-6">
                <div>
                    <h1 className="text-2xl font-semibold">Audit Trail</h1>
                    <p className="text-sm text-muted-foreground">
                        Immutable record of who modified academic entities,
                        marks, results, or transcripts, when, and why.
                    </p>
                </div>

                <div className="flex flex-wrap gap-3">
                    <Input
                        placeholder="Search model or reason..."
                        value={search}
                        onChange={(e) => setSearch(e.target.value)}
                        className="max-w-xs"
                    />
                    <Select value={event} onValueChange={setEvent}>
                        <SelectTrigger className="w-[180px]">
                            <SelectValue placeholder="Event" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="all">All events</SelectItem>
                            <SelectItem value="created">created</SelectItem>
                            <SelectItem value="updated">updated</SelectItem>
                            <SelectItem value="deleted">deleted</SelectItem>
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
                                    <TableHead>When</TableHead>
                                    <TableHead>Actor</TableHead>
                                    <TableHead>Event</TableHead>
                                    <TableHead>Entity</TableHead>
                                    <TableHead>Reason</TableHead>
                                    <TableHead>Diff</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {logs.data.map((log) => (
                                    <TableRow key={log.id}>
                                        <TableCell className="text-xs text-muted-foreground">
                                            {log.created_at}
                                        </TableCell>
                                        <TableCell>
                                            {log.user?.name ?? 'System'}
                                        </TableCell>
                                        <TableCell>
                                            <Badge variant="outline">
                                                {log.event}
                                            </Badge>
                                        </TableCell>
                                        <TableCell className="font-mono text-xs">
                                            {log.auditable_type
                                                .split('\\')
                                                .pop()}
                                            #{log.auditable_id}
                                        </TableCell>
                                        <TableCell>
                                            {log.reason ?? '-'}
                                        </TableCell>
                                        <TableCell className="max-w-sm truncate font-mono text-xs text-muted-foreground">
                                            {JSON.stringify(
                                                log.new_values ??
                                                    log.old_values ??
                                                    {},
                                            )}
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

AuditLogsIndex.layout = {
    breadcrumbs: [{ title: 'Audit Logs', href: auditLogsIndex() }],
};
