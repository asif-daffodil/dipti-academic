import { Link, router, usePage } from '@inertiajs/react';
import { Bell, CheckCheck } from 'lucide-react';
import { useEffect } from 'react';
import { toast } from 'sonner';
import { AppContent } from '@/components/app-content';
import { AppShell } from '@/components/app-shell';
import { AppSidebar } from '@/components/app-sidebar';
import { AppSidebarHeader } from '@/components/app-sidebar-header';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import {
    read as markNotificationRead,
    readAll as markAllNotificationsRead,
} from '@/routes/notifications';
import type { AppLayoutProps } from '@/types';

export default function AppSidebarLayout({
    children,
    breadcrumbs = [],
}: AppLayoutProps) {
    const { auth, flash } = usePage().props;
    const notifications = auth.notifications ?? [];
    const unreadCount = auth.unreadNotificationsCount ?? 0;

    useEffect(() => {
        if (flash?.success) {
            toast.success(flash.success);
        }
        if (flash?.error) {
            toast.error(flash.error);
        }
    }, [flash?.success, flash?.error]);

    return (
        <AppShell variant="sidebar">
            <AppSidebar />
            <AppContent variant="sidebar" className="min-w-0 overflow-x-clip">
                <AppSidebarHeader breadcrumbs={breadcrumbs} />
                <div className="flex items-center justify-between border-b bg-muted/20 px-4 py-1.5 text-xs text-muted-foreground">
                    <span>
                        Signed in as <strong>{auth.user?.name}</strong>
                    </span>
                    <div className="flex items-center gap-2">
                        <DropdownMenu>
                            <DropdownMenuTrigger asChild>
                                <Button
                                    variant="ghost"
                                    size="sm"
                                    className="relative h-7 px-2 text-xs"
                                >
                                    <Bell className="mr-1 h-3.5 w-3.5" />
                                    Alerts
                                    {unreadCount > 0 && (
                                        <Badge
                                            variant="destructive"
                                            className="ml-1 h-4 px-1 text-[10px]"
                                        >
                                            {unreadCount}
                                        </Badge>
                                    )}
                                </Button>
                            </DropdownMenuTrigger>
                            <DropdownMenuContent align="end" className="w-80">
                                <DropdownMenuLabel className="flex items-center justify-between">
                                    <span>In-App Notifications</span>
                                    {unreadCount > 0 && (
                                        <button
                                            type="button"
                                            onClick={() =>
                                                router.post(
                                                    markAllNotificationsRead.url(),
                                                )
                                            }
                                            className="inline-flex items-center gap-1 text-[11px] font-normal text-primary hover:underline"
                                        >
                                            <CheckCheck className="h-3 w-3" />
                                            Mark all read
                                        </button>
                                    )}
                                </DropdownMenuLabel>
                                <DropdownMenuSeparator />
                                {notifications.length === 0 ? (
                                    <div className="px-2 py-3 text-center text-xs text-muted-foreground">
                                        No unread alerts.
                                    </div>
                                ) : (
                                    notifications.map((n) => (
                                        <DropdownMenuItem
                                            key={n.id}
                                            asChild
                                            className="flex flex-col items-start gap-1 py-2"
                                        >
                                            <Link
                                                href={
                                                    n.data.url ?? '/follow-ups'
                                                }
                                                onClick={() =>
                                                    router.post(
                                                        markNotificationRead.url(
                                                            n.id,
                                                        ),
                                                    )
                                                }
                                            >
                                                <span className="text-xs font-medium">
                                                    {n.data.message}
                                                </span>
                                                <span className="text-[10px] text-muted-foreground">
                                                    {n.created_at}
                                                </span>
                                            </Link>
                                        </DropdownMenuItem>
                                    ))
                                )}
                            </DropdownMenuContent>
                        </DropdownMenu>

                        {auth.user?.role_label && (
                            <Badge variant="outline">
                                {auth.user.role_label}
                            </Badge>
                        )}
                        {auth.can?.isReadOnly && (
                            <Badge variant="secondary">Read-only</Badge>
                        )}
                    </div>
                </div>
                {children}
            </AppContent>
        </AppShell>
    );
}
