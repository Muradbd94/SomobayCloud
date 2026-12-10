import { Link, usePage } from '@inertiajs/react';
import { ContactRound, Ellipsis, Home, UserRound } from 'lucide-react';
import { useSidebar } from '@/components/ui/sidebar';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { cn } from '@/lib/utils';
import { dashboard } from '@/routes';
import { index as memberRegister } from '@/routes/member-register';
import { edit as profile } from '@/routes/profile';

const itemClass =
    'flex min-h-12 min-w-0 flex-1 flex-col items-center justify-center gap-1 rounded-xl px-1 py-1.5 text-center text-xs font-semibold leading-snug focus-visible:outline-2 focus-visible:outline-ring';

export default function MobileWorkspaceNav() {
    const { ui, membershipApplicationsLabel } = usePage().props;
    const { isCurrentOrParentUrl } = useCurrentUrl();
    const { openMobile, setOpenMobile } = useSidebar();
    const secondary = membershipApplicationsLabel
        ? { href: memberRegister(), title: ui.members, Icon: ContactRound }
        : { href: profile(), title: ui.profile, Icon: UserRound };
    const items = [
        { href: dashboard(), title: ui.home, Icon: Home },
        secondary,
    ];

    return (
        <nav
            aria-label={ui.workspace}
            className="fixed inset-x-0 bottom-0 z-30 flex gap-1 border-t bg-card px-2 pt-1 pb-[max(0.25rem,env(safe-area-inset-bottom))] shadow-sm md:hidden"
        >
            {items.map(({ href, title, Icon }) => {
                const active = isCurrentOrParentUrl(href);

                return (
                    <Link
                        key={href.url}
                        href={href}
                        aria-current={active ? 'page' : undefined}
                        className={cn(
                            itemClass,
                            active
                                ? 'bg-accent text-primary'
                                : 'text-muted-foreground hover:bg-muted',
                        )}
                    >
                        <Icon className="size-5" aria-hidden />
                        <span className="break-words">{title}</span>
                    </Link>
                );
            })}
            <button
                type="button"
                aria-haspopup="dialog"
                aria-expanded={openMobile}
                onClick={() => setOpenMobile(true)}
                className={cn(
                    itemClass,
                    'cursor-pointer text-muted-foreground hover:bg-muted',
                )}
            >
                <Ellipsis className="size-5" aria-hidden />
                {ui.more}
            </button>
        </nav>
    );
}
