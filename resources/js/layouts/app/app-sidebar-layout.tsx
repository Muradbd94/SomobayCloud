import ViewAsBanner from '@/components/view-as-banner';
import { AppContent } from '@/components/app-content';
import { AppShell } from '@/components/app-shell';
import { AppSidebar } from '@/components/app-sidebar';
import { AppSidebarHeader } from '@/components/app-sidebar-header';
import MobileWorkspaceNav from '@/components/mobile-workspace-nav';
import type { AppLayoutProps } from '@/types';

export default function AppSidebarLayout({
    children,
    breadcrumbs = [],
}: AppLayoutProps) {
    return (
        <AppShell variant="sidebar">
            <AppSidebar />
            <AppContent
                variant="sidebar"
                className="min-w-0 overflow-x-clip pb-[calc(3.5rem+env(safe-area-inset-bottom))] md:pb-0"
            >
                <ViewAsBanner />
                <AppSidebarHeader breadcrumbs={breadcrumbs} />
                {children}
                <MobileWorkspaceNav />
            </AppContent>
        </AppShell>
    );
}
