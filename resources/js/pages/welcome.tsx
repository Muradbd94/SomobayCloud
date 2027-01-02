import { Head, Link, usePage } from '@inertiajs/react';
import { ArrowUpRight, Sprout } from 'lucide-react';
import AppearanceToggleTab from '@/components/appearance-tabs';
import LanguageSwitcher from '@/components/language-switcher';
import PortalBrand from '@/components/portal-brand';
import { dashboard, help, login } from '@/routes';

type Props = {
    title: string;
    logoUrl: string | null;
    landingImageUrl: string | null;
    signIn: string;
    dashboardLabel: string;
    locale: string;
    localeAction: string;
    csrfToken: string;
};

export default function Welcome({
    title,
    logoUrl,
    landingImageUrl,
    signIn,
    dashboardLabel,
    locale,
    localeAction,
    csrfToken,
}: Props) {
    const { auth, ui } = usePage().props;

    return (
        <div className="mx-auto flex min-h-svh max-w-7xl flex-col px-5 sm:px-10">
            <Head title={title} />
            <header className="flex flex-wrap items-center justify-between gap-3 border-b py-4">
                <PortalBrand name={title} logoUrl={logoUrl} />
                <div className="flex items-center gap-2">
                    <a
                        href={help().url}
                        className="inline-flex min-h-12 items-center rounded-xl px-3 text-sm font-semibold text-primary hover:bg-accent"
                    >
                        {ui.help}
                    </a>
                    <LanguageSwitcher
                        action={localeAction}
                        csrfToken={csrfToken}
                        locale={locale}
                    />
                    <AppearanceToggleTab compact />
                </div>
            </header>
            <main className="grid flex-1 items-center gap-8 py-10 lg:grid-cols-2 lg:gap-16 lg:py-16">
                <div className="space-y-6">
                    <h1 className="max-w-xl text-4xl leading-tight font-semibold tracking-tight sm:text-6xl">
                        {title}
                    </h1>
                    <p className="max-w-md text-base leading-relaxed text-muted-foreground sm:text-lg">
                        {ui.portal_description}
                    </p>
                    <Link
                        className="inline-flex min-h-12 items-center gap-3 rounded-xl bg-primary px-5 font-semibold text-primary-foreground transition-colors hover:bg-primary/90 focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-ring"
                        href={auth.user ? dashboard() : login()}
                    >
                        {auth.user ? dashboardLabel : signIn}
                        <ArrowUpRight className="size-5" aria-hidden />
                    </Link>
                </div>
                {landingImageUrl ? (
                    <img
                        src={landingImageUrl}
                        alt=""
                        width={960}
                        height={640}
                        className="aspect-[3/2] w-full rounded-3xl bg-card object-cover"
                    />
                ) : (
                    <div className="brand-panel flex min-h-64 flex-col justify-between gap-10 rounded-3xl p-7 sm:min-h-96 sm:p-10">
                        <Sprout
                            className="size-12 stroke-[1.4] text-emerald-200"
                            aria-hidden
                        />
                        <p className="max-w-sm text-3xl leading-snug font-semibold sm:text-4xl">
                            {ui.tagline}
                        </p>
                    </div>
                )}
            </main>
        </div>
    );
}
