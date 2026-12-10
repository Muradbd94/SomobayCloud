import { Link, usePage } from '@inertiajs/react';
import { Search } from 'lucide-react';
import LanguageSwitcher from '@/components/language-switcher';
import { locale as setLocale } from '@/routes/account-preferences';
import { index as memberRegister } from '@/routes/member-register';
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
    const { appLocale, localeCsrfToken, membershipApplicationsLabel, ui } =
        usePage().props;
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
            <div className="flex shrink-0 items-center gap-2">
                {membershipApplicationsLabel && (
                    <Link
                        href={memberRegister()}
                        className="hidden min-h-12 items-center gap-2 rounded-xl border bg-card px-3 text-sm font-semibold hover:bg-accent focus-visible:outline-2 focus-visible:outline-ring lg:inline-flex"
                    >
                        <Search className="size-4" aria-hidden />
                        {ui.member_register}
                    </Link>
                )}
                <LanguageSwitcher
                    action={setLocale(appLocale === 'bn' ? 'en' : 'bn').url}
                    csrfToken={localeCsrfToken}
                    locale={appLocale}
                    stayOnPage
                    compact
                />
                <AppearanceToggleTab compact />
            </div>
        </header>
    );
}
