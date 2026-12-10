import { Link, usePage } from '@inertiajs/react';
import {
    Building2,
    CalendarClock,
    ChevronRight,
    FileCheck2,
    Languages,
    ShieldCheck,
    SunMoon,
    UserRound,
} from 'lucide-react';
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
        { title: ui.profile, href: edit(), Icon: UserRound },
        { title: ui.security, href: editSecurity(), Icon: ShieldCheck },
        { title: ui.appearance, href: editAppearance(), Icon: SunMoon },
        {
            title: accountPreferencesLabel,
            href: editAccountPreferences(),
            Icon: Languages,
        },
    ];
    if (societyProfileLabel) {
        items.push({
            title: societyProfileLabel,
            href: societyProfile(),
            Icon: Building2,
        });
    }
    if (contributionPolicyLabel) {
        items.push({
            title: contributionPolicyLabel,
            href: contributionPolicy(),
            Icon: CalendarClock,
        });
    }
    if (registrationReviewLabel) {
        items.push({
            title: registrationReviewLabel,
            href: registrationReview(),
            Icon: FileCheck2,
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
                        className="grid gap-1 rounded-2xl border bg-card p-2 min-[390px]:grid-cols-2 lg:grid-cols-1"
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
                                    <item.Icon
                                        className="size-4 shrink-0"
                                        aria-hidden
                                    />
                                    <span className="min-w-0 flex-1 break-words">
                                        {item.title}
                                    </span>
                                    <ChevronRight
                                        className="hidden size-4 shrink-0 lg:block"
                                        aria-hidden
                                    />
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
