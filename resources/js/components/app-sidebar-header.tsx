import { Link } from '@inertiajs/react';
import AppLogo from '@/components/app-logo';
import { dashboard } from '@/routes';
import AppearanceToggleTab from '@/components/appearance-tabs';
import { Breadcrumbs } from '@/components/breadcrumbs';
import { SidebarTrigger } from '@/components/ui/sidebar';
import type { BreadcrumbItem } from '@/types';

export function AppSidebarHeader({
    breadcrumbs = [],
}: {
    breadcrumbs?: BreadcrumbItem[];
}) {
    return (
        <header className="sticky top-0 z-20 flex min-h-17 shrink-0 items-center justify-between gap-2 border-b bg-card px-3 sm:px-5">
            <div className="flex min-w-0 items-center gap-2">
                <SidebarTrigger className="hidden size-12 shrink-0 md:inline-flex" />
                <Link
                    href={dashboard()}
                    className="flex min-h-12 min-w-0 items-center gap-2 rounded-lg focus-visible:outline-2 focus-visible:outline-ring md:hidden"
                >
                    <AppLogo />
                </Link>
                <div className="hidden min-w-0 overflow-hidden md:block">
                    <Breadcrumbs breadcrumbs={breadcrumbs} />
                </div>
            </div>
            <AppearanceToggleTab compact />
        </header>
    );
}
