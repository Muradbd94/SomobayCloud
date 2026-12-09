import { Link, usePage } from '@inertiajs/react';
import type { PropsWithChildren } from 'react';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { cn, toUrl } from '@/lib/utils';
import { edit as editAccountPreferences } from '@/routes/account-preferences';
import { edit as editAppearance } from '@/routes/appearance';
import { index as contributionPolicy } from '@/routes/contribution-policy';
import { edit } from '@/routes/profile';
import { index as registrationReview } from '@/routes/registration-review';
import { edit as editSecurity } from '@/routes/security';
import { index as societyProfile } from '@/routes/society-profile';

export default function SettingsLayout({ children }: PropsWithChildren) {
    const { isCurrentOrParentUrl } = useCurrentUrl();
    const {
        ui,
        accountPreferencesLabel,
        contributionPolicyLabel,
        registrationReviewLabel,
        societyProfileLabel,
    } = usePage().props;
    const items = [
        { title: ui.profile, href: edit() },
        { title: ui.security, href: editSecurity() },
        { title: ui.appearance, href: editAppearance() },
        {
            title: accountPreferencesLabel,
            href: editAccountPreferences(),
        },
    ];
    if (societyProfileLabel) {
        items.push({
            title: societyProfileLabel,
            href: societyProfile(),
        });
    }
    if (contributionPolicyLabel) {
        items.push({
            title: contributionPolicyLabel,
            href: contributionPolicy(),
        });
    }
    if (registrationReviewLabel) {
        items.push({
            title: registrationReviewLabel,
            href: registrationReview(),
        });
    }

    return (
        <div className="mx-auto w-full max-w-7xl px-4 py-6 sm:px-7 lg:px-10">
            <Heading
                title={ui.settings}
                description={ui.settings_description}
            />

            <div className="grid items-start gap-5 lg:grid-cols-[15rem_minmax(0,1fr)]">
                <aside className="min-w-0">
                    <nav
                        className="flex flex-wrap gap-1 rounded-2xl border bg-card p-2 lg:flex-col"
                        aria-label={ui.settings}
                    >
                        {items.map((item, index) => (
                            <Button
                                key={`${toUrl(item.href)}-${index}`}
                                size="sm"
                                variant="ghost"
                                asChild
                                className={cn(
                                    'min-h-12 max-w-full justify-start rounded-xl whitespace-normal lg:w-full',
                                    {
                                        'bg-accent font-semibold text-primary':
                                            isCurrentOrParentUrl(item.href),
                                    },
                                )}
                            >
                                <Link
                                    href={item.href}
                                    aria-current={
                                        isCurrentOrParentUrl(item.href)
                                            ? 'page'
                                            : undefined
                                    }
                                >
                                    {item.title}
                                </Link>
                            </Button>
                        ))}
                    </nav>
                </aside>

                <div className="min-w-0 rounded-2xl border bg-card p-4 shadow-xs sm:p-7">
                    <section className="max-w-xl space-y-12">
                        {children}
                    </section>
                </div>
            </div>
        </div>
    );
}
