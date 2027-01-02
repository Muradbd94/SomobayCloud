import { Link, usePage } from '@inertiajs/react';
import { Bell, CircleHelp, Clock, Home, Receipt, Wallet } from 'lucide-react';
import type { ReactNode } from 'react';
import AppearanceToggleTab from '@/components/appearance-tabs';
import LanguageSwitcher from '@/components/language-switcher';
import ViewAsBanner from '@/components/view-as-banner';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { cn } from '@/lib/utils';
import { help, logout } from '@/routes';
import { locale } from '@/routes/account-preferences';
import { home, section } from '@/routes/portal';

export default function PortalLayout({ children }: { children: ReactNode }) {
    const { appLocale, localeCsrfToken, ui, societyBrand } = usePage().props;
    const { isCurrentUrl } = useCurrentUrl();
    const items = [
        { href: home(), label: ui.home, Icon: Home },
        { href: section('deposits'), label: ui.portal_deposits, Icon: Wallet },
        { href: section('dues'), label: ui.portal_dues, Icon: Clock },
        { href: section('receipts'), label: ui.portal_receipts, Icon: Receipt },
        { href: section('notices'), label: ui.portal_notices, Icon: Bell },
    ];

    return (
        <div className="min-h-svh pb-[calc(4rem+env(safe-area-inset-bottom))] md:pb-0">
            <ViewAsBanner />
            <header className="border-b bg-card">
                <div className="mx-auto flex max-w-5xl flex-wrap items-center justify-between gap-2 px-4 py-2">
                    <Link
                        href={home()}
                        className="flex min-h-12 min-w-0 items-center gap-2 font-semibold text-primary"
                    >
                        {societyBrand.logoUrl && (
                            <img
                                src={societyBrand.logoUrl}
                                alt=""
                                className="size-10 shrink-0 rounded-lg bg-white object-contain"
                            />
                        )}
                        <span>{societyBrand.name}</span>
                    </Link>
                    <div className="flex flex-wrap items-center gap-2">
                        <LanguageSwitcher
                            action={
                                locale(appLocale === 'bn' ? 'en' : 'bn').url
                            }
                            csrfToken={localeCsrfToken}
                            locale={appLocale}
                            stayOnPage
                            compact
                        />
                        <AppearanceToggleTab compact />
                        <a
                            href={help().url}
                            className="grid size-12 place-items-center rounded-xl border"
                            aria-label={ui.help}
                        >
                            <CircleHelp className="size-5" aria-hidden />
                        </a>
                        <Link
                            href={logout()}
                            as="button"
                            className="min-h-12 rounded-xl border px-3 text-sm font-medium"
                        >
                            {ui.logout}
                        </Link>
                    </div>
                </div>
            </header>
            <nav
                aria-label={ui.workspace}
                className="fixed inset-x-0 bottom-0 z-30 grid grid-cols-5 gap-1 border-t bg-card px-2 pt-1 pb-[max(.25rem,env(safe-area-inset-bottom))] md:static md:mx-auto md:max-w-5xl md:border-t-0 md:px-4"
            >
                {items.map(({ href, label, Icon }) => {
                    const active = isCurrentUrl(href);
                    return (
                        <Link
                            key={href.url}
                            href={href}
                            aria-current={active ? 'page' : undefined}
                            className={cn(
                                'flex min-h-12 min-w-0 flex-col items-center justify-center gap-1 rounded-xl px-1 text-center text-xs font-semibold md:flex-row md:gap-2 md:text-sm',
                                active
                                    ? 'bg-accent text-primary'
                                    : 'text-muted-foreground hover:bg-muted',
                            )}
                        >
                            <Icon className="size-5 shrink-0" aria-hidden />
                            <span>{label}</span>
                        </Link>
                    );
                })}
            </nav>
            <main className="mx-auto max-w-5xl">{children}</main>
        </div>
    );
}
