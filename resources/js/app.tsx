import { createInertiaApp, router } from '@inertiajs/react';
import { Toaster } from '@/components/ui/sonner';
import { TooltipProvider } from '@/components/ui/tooltip';
import { initializeTheme } from '@/hooks/use-appearance';
import AppLayout from '@/layouts/app-layout';
import AuthLayout from '@/layouts/auth-layout';
import SettingsLayout from '@/layouts/settings/layout';
import PortalLayout from '@/layouts/portal-layout';
import { startPageLoader } from '@/lib/page-loader';

const appName = import.meta.env.VITE_APP_NAME || 'Laravel';

if (typeof document !== 'undefined') {
    router.on('navigate', ({ detail: { page } }) => {
        const locale = page.props.appLocale;
        if (locale === 'bn' || locale === 'en') {
            document.documentElement.lang = locale;
        }
    });
}

const finishInitialLoad = startPageLoader();

void createInertiaApp({
    title: (title) => (title ? `${title} - ${appName}` : appName),
    layout: (name) => {
        switch (true) {
            case name === 'welcome':
                return null;
            case name.startsWith('auth/'):
                return AuthLayout;
            case name.startsWith('settings/'):
                return [AppLayout, SettingsLayout];
            case name.startsWith('portal/'):
                return PortalLayout;
            default:
                return AppLayout;
        }
    },
    strictMode: true,
    withApp(app) {
        return (
            <TooltipProvider delayDuration={0}>
                {app}
                <Toaster />
            </TooltipProvider>
        );
    },
    progress: false,
}).finally(finishInitialLoad);

// This will set light / dark mode on load...
initializeTheme();
