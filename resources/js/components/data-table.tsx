import type { ComponentProps, ReactNode } from 'react';
import { cn } from '@/lib/utils';

/**
 * Bordered, horizontally scrolling table shell shared by the list pages.
 */
export function DataTable({
    head,
    children,
    className,
}: {
    head: ReactNode;
    children: ReactNode;
    className?: string;
}) {
    return (
        <div className="overflow-x-auto rounded-lg border">
            <table className={cn('w-full text-sm', className)}>
                <thead className="bg-muted/60 text-left text-xs text-muted-foreground">
                    <tr>{head}</tr>
                </thead>
                <tbody className="divide-y">{children}</tbody>
            </table>
        </div>
    );
}

export function Th({ className, ...props }: ComponentProps<'th'>) {
    return (
        <th
            scope="col"
            className={cn(
                'px-3 py-2.5 font-medium whitespace-nowrap',
                className,
            )}
            {...props}
        />
    );
}

export function Td({ className, ...props }: ComponentProps<'td'>) {
    return <td className={cn('px-3 py-2.5', className)} {...props} />;
}

export function EmptyState({
    title,
    children,
}: {
    title: string;
    children?: ReactNode;
}) {
    return (
        <div className="rounded-lg border border-dashed px-6 py-12 text-center">
            <p className="font-medium">{title}</p>
            {children && (
                <div className="mx-auto mt-1 max-w-md text-sm text-muted-foreground">
                    {children}
                </div>
            )}
        </div>
    );
}
