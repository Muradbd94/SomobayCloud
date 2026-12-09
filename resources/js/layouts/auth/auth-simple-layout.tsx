import { usePage } from '@inertiajs/react';
import { Sprout } from 'lucide-react';
import AppearanceToggleTab from '@/components/appearance-tabs';
import PortalBrand from '@/components/portal-brand';
import type { AuthLayoutProps } from '@/types';

export default function AuthSimpleLayout({
    children,
    title,
    description,
}: AuthLayoutProps) {
    const { name, ui } = usePage().props;

    return (
        <div className="mx-auto flex min-h-svh max-w-7xl flex-col px-5 sm:px-10">
            <header className="flex flex-wrap items-center justify-between gap-3 border-b py-4">
                <PortalBrand name={name} />
                <AppearanceToggleTab compact />
            </header>
            <main className="grid flex-1 items-stretch gap-8 py-6 sm:py-10 lg:grid-cols-2">
                <div className="brand-panel hidden flex-col justify-between gap-10 rounded-3xl p-10 lg:flex">
                    <Sprout
                        className="size-12 stroke-[1.4] text-emerald-200"
                        aria-hidden
                    />
                    <p className="max-w-sm text-4xl leading-snug font-semibold">
                        {ui.tagline}
                    </p>
                </div>
                <div className="flex items-center justify-center">
                    <section className="w-full max-w-lg space-y-7 rounded-3xl border bg-card p-5 shadow-sm sm:p-9">
                        <div className="space-y-2">
                            <h1 className="text-3xl leading-tight font-semibold tracking-tight">
                                {title}
                            </h1>
                            {description && (
                                <p className="text-sm leading-relaxed text-muted-foreground">
                                    {description}
                                </p>
                            )}
                        </div>
                        {children}
                    </section>
                </div>
            </main>
        </div>
    );
}
