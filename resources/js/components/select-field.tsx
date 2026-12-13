import { useId } from 'react';
import InputError from '@/components/input-error';
import { Label } from '@/components/ui/label';
import { cn } from '@/lib/utils';

export type SelectOption = { value: string | number; label: string };

/**
 * A labelled native select: familiar on a phone and reachable by keyboard.
 */
export function SelectField({
    label,
    value,
    options,
    onChange,
    placeholder,
    required = false,
    error,
    className,
    hideLabel = false,
}: {
    label: string;
    value: string | number | null | undefined;
    options: SelectOption[];
    onChange: (value: string) => void;
    placeholder?: string;
    required?: boolean;
    error?: string;
    className?: string;
    /** Keep the label for screen readers only, when the row already says what it is. */
    hideLabel?: boolean;
}) {
    const id = useId();

    return (
        <div className={cn('space-y-2', className)}>
            <Label htmlFor={id} className={cn(hideLabel && 'sr-only')}>
                {label}
            </Label>
            <select
                id={id}
                value={value ?? ''}
                required={required}
                onChange={(event) => onChange(event.target.value)}
                className="h-9 w-full rounded-md border border-input bg-background px-3 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50"
            >
                {placeholder !== undefined && (
                    <option value="">{placeholder}</option>
                )}
                {options.map((option) => (
                    <option key={option.value} value={option.value}>
                        {option.label}
                    </option>
                ))}
            </select>
            <InputError message={error} />
        </div>
    );
}
