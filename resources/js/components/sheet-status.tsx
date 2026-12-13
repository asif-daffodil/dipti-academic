import { CheckCircle2, Circle, Clock } from 'lucide-react';
import { cn } from '@/lib/utils';

/**
 * Open, Submitted or Accepted: the only three states a mark sheet shows.
 */
export function SheetStatus({
    label,
    className,
}: {
    label: string;
    className?: string;
}) {
    const isAccepted = label === 'Accepted';
    const isSubmitted = label === 'Submitted';
    const Icon = isAccepted ? CheckCircle2 : isSubmitted ? Clock : Circle;

    return (
        <span
            className={cn(
                'inline-flex items-center gap-1 text-xs font-medium whitespace-nowrap',
                isAccepted && 'text-emerald-700 dark:text-emerald-400',
                isSubmitted && 'text-amber-700 dark:text-amber-400',
                !isAccepted && !isSubmitted && 'text-muted-foreground',
                className,
            )}
        >
            <Icon className="size-3.5" aria-hidden />
            {label}
        </span>
    );
}
