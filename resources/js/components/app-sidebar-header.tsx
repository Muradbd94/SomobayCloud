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
                <SidebarTrigger className="size-12 shrink-0" />
                <div className="min-w-0 overflow-hidden">
                    <Breadcrumbs breadcrumbs={breadcrumbs} />
                </div>
            </div>
            <AppearanceToggleTab compact />
        </header>
    );
}
