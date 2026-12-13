import { Link } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { DataTable, Td, Th } from '@/components/data-table';
import { SheetStatus } from '@/components/sheet-status';
import { Button } from '@/components/ui/button';
import { show as attendanceShow } from '@/routes/attendance';
import { edit as marksEdit } from '@/routes/marks';
import { mid as midSheet, show as classShow } from '@/routes/offerings';
import type { ClassListItem } from '@/types/classes';

/**
 * One row per class with a direct link to each of its three jobs.
 */
export function ClassTable({
    classes,
    renderActions,
}: {
    classes: ClassListItem[];
    renderActions?: (item: ClassListItem) => ReactNode;
}) {
    return (
        <DataTable
            head={
                <>
                    <Th>Class</Th>
                    <Th>Teacher</Th>
                    <Th>Attendance</Th>
                    <Th>Mid marks</Th>
                    <Th>Final marks</Th>
                    {renderActions && (
                        <Th>
                            <span className="sr-only">Actions</span>
                        </Th>
                    )}
                </>
            }
        >
            {classes.map((item) => (
                <tr key={item.id} className="hover:bg-muted/40">
                    <Td>
                        <Link
                            href={classShow(item.id)}
                            className="font-medium underline-offset-4 hover:underline"
                        >
                            {item.title}
                        </Link>
                        <p className="text-xs whitespace-nowrap text-muted-foreground">
                            {item.batch_label} · {item.semester_name}
                        </p>
                    </Td>
                    <Td className="whitespace-nowrap">{item.teacher_name}</Td>
                    <Td>
                        <Button
                            asChild
                            size="sm"
                            variant={
                                item.attendance_taken_today
                                    ? 'ghost'
                                    : 'outline'
                            }
                        >
                            <Link href={attendanceShow(item.id)}>
                                {item.attendance_taken_today
                                    ? 'Taken today'
                                    : 'Take attendance'}
                            </Link>
                        </Button>
                        <span className="ml-2 text-xs whitespace-nowrap text-muted-foreground">
                            {item.days_held}{' '}
                            {item.days_held === 1 ? 'day' : 'days'}
                        </span>
                    </Td>
                    <Td>
                        {item.mid ? (
                            <SheetLink
                                href={midSheet.url(item.id)}
                                label={item.mid.label}
                                name={`${item.title} Mid marks`}
                            />
                        ) : (
                            <span className="px-3 text-xs text-muted-foreground">
                                No Mid
                            </span>
                        )}
                    </Td>
                    <Td>
                        <SheetLink
                            href={marksEdit.url(item.final.id)}
                            label={item.final.label}
                            name={`${item.title} Final marks`}
                        />
                    </Td>
                    {renderActions && (
                        <Td className="text-right whitespace-nowrap">
                            {renderActions(item)}
                        </Td>
                    )}
                </tr>
            ))}
        </DataTable>
    );
}

function SheetLink({
    href,
    label,
    name,
}: {
    href: string;
    label: string;
    name: string;
}) {
    return (
        <Button asChild size="sm" variant="ghost">
            <Link href={href} aria-label={`${name}: ${label}`}>
                <SheetStatus label={label} />
            </Link>
        </Button>
    );
}
