import { Link, usePage } from '@inertiajs/react';
import {
    Banknote,
    ClipboardCheck,
    ContactRound,
    Ellipsis,
    Home,
} from 'lucide-react';
import { useSidebar } from '@/components/ui/sidebar';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { cn } from '@/lib/utils';
import { collectPayment, dashboard } from '@/routes';
import { index as memberRegister } from '@/routes/member-register';

const itemClass =
    'flex min-h-12 min-w-0 flex-1 flex-col items-center justify-center gap-1 rounded-xl px-1 py-1.5 text-center text-xs font-semibold leading-snug focus-visible:outline-2 focus-visible:outline-ring';

export default function MobileWorkspaceNav() {
    const { ui, membershipApplicationsLabel, taskAccess, pendingApprovals } =
        usePage<{ pendingApprovals?: { count: number }[] | null }>().props;
    const { isCurrentOrParentUrl } = useCurrentUrl();
    const { openMobile, setOpenMobile } = useSidebar();
    const items = [
        { href: dashboard().url, title: ui.home, Icon: Home },
        ...(taskAccess.collect
            ? [
                  {
                      href: collectPayment().url,
                      title: ui.collect_payment,
                      Icon: Banknote,
                  },
              ]
            : []),
        ...(membershipApplicationsLabel
            ? [
                  {
                      href: memberRegister().url,
                      title: ui.members,
                      Icon: ContactRound,
                  },
              ]
            : []),
        ...(taskAccess.review
            ? [
                  {
                      href: `${dashboard().url}#pending-approvals`,
                      title: ui.approvals,
                      Icon: ClipboardCheck,
                      count: pendingApprovals?.reduce(
                          (sum, item) => sum + item.count,
                          0,
                      ),
                  },
              ]
            : []),
    ];

    return (
        <nav
            aria-label={ui.workspace}
            className="fixed inset-x-0 bottom-0 z-30 flex gap-1 border-t bg-card px-2 pt-1 pb-[max(0.25rem,env(safe-area-inset-bottom))] shadow-sm md:hidden"
        >
            {items.map(({ href, title, Icon, count }) => {
                const active = isCurrentOrParentUrl(href);

                return (
                    <Link
                        key={href}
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
                        {count ? (
                            <span className="rounded-full bg-status-warning-bg px-1.5 text-status-warning">
                                {count}
                            </span>
                        ) : null}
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
