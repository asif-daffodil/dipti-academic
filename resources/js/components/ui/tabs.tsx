import * as React from 'react';

import { cn } from '@/lib/utils';

type TabsContextValue = {
    value: string;
    onValueChange: (next: string) => void;
};

const TabsContext = React.createContext<TabsContextValue | null>(null);

function useTabsContext() {
    const ctx = React.useContext(TabsContext);
    if (!ctx) {
        throw new Error('Tabs components must be used within <Tabs>.');
    }

    return ctx;
}

type TabsProps = React.ComponentProps<'div'> & {
    defaultValue?: string;
    value?: string;
    onValueChange?: (value: string) => void;
};

function Tabs({
    className,
    defaultValue = '',
    value: controlledValue,
    onValueChange,
    children,
    ...props
}: TabsProps) {
    const [uncontrolledValue, setUncontrolledValue] =
        React.useState(defaultValue);
    const currentValue = controlledValue ?? uncontrolledValue;

    const handleChange = React.useCallback(
        (next: string) => {
            if (controlledValue === undefined) {
                setUncontrolledValue(next);
            }
            onValueChange?.(next);
        },
        [controlledValue, onValueChange],
    );

    return (
        <TabsContext.Provider
            value={{ value: currentValue, onValueChange: handleChange }}
        >
            <div
                data-slot="tabs"
                className={cn('flex flex-col gap-2', className)}
                {...props}
            >
                {children}
            </div>
        </TabsContext.Provider>
    );
}

function TabsList({ className, ...props }: React.ComponentProps<'div'>) {
    return (
        <div
            role="tablist"
            data-slot="tabs-list"
            className={cn(
                'inline-flex h-9 w-fit items-center justify-center rounded-lg bg-muted p-[3px] text-muted-foreground',
                className,
            )}
            {...props}
        />
    );
}

type TabsTriggerProps = React.ComponentProps<'button'> & {
    value: string;
};

function TabsTrigger({
    className,
    value,
    onClick,
    ...props
}: TabsTriggerProps) {
    const ctx = useTabsContext();
    const isActive = ctx.value === value;

    return (
        <button
            type="button"
            role="tab"
            aria-selected={isActive}
            data-state={isActive ? 'active' : 'inactive'}
            data-slot="tabs-trigger"
            onClick={(e) => {
                ctx.onValueChange(value);
                onClick?.(e);
            }}
            className={cn(
                "inline-flex h-[calc(100%-1px)] flex-1 items-center justify-center gap-1.5 rounded-md border border-transparent px-2.5 py-1 text-sm font-medium whitespace-nowrap transition-[color,box-shadow] focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 disabled:pointer-events-none disabled:opacity-50 data-[state=active]:bg-background data-[state=active]:text-foreground data-[state=active]:shadow-sm [&_svg]:pointer-events-none [&_svg]:shrink-0 [&_svg:not([class*='size-'])]:size-4",
                className,
            )}
            {...props}
        />
    );
}

type TabsContentProps = React.ComponentProps<'div'> & {
    value: string;
};

function TabsContent({ className, value, ...props }: TabsContentProps) {
    const ctx = useTabsContext();
    if (ctx.value !== value) {
        return null;
    }

    return (
        <div
            role="tabpanel"
            data-slot="tabs-content"
            className={cn('flex-1 outline-none', className)}
            {...props}
        />
    );
}

export { Tabs, TabsContent, TabsList, TabsTrigger };

