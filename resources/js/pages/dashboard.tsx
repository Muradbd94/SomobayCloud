import { Head, Link, usePage } from '@inertiajs/react';
import { ArrowUpRight, Sprout } from 'lucide-react';
import { useWorkspaceNavigation } from '@/hooks/use-workspace-navigation';

export default function Dashboard() {
    const { auth, ui } = usePage().props;
    const { actions } = useWorkspaceNavigation();

    return (
        <div className="mx-auto w-full max-w-7xl space-y-8 p-4 sm:p-7 lg:p-10">
            <Head title={ui.overview} />
            <section className="brand-panel flex items-start justify-between gap-4 rounded-3xl p-6 sm:p-9">
                <div className="min-w-0 space-y-2">
                    <p className="text-sm font-semibold text-emerald-100">
                        {ui.welcome}
                    </p>
                    <h1 className="text-3xl font-semibold break-words sm:text-5xl">
                        {auth.user.name}
                    </h1>
                </div>
                <Sprout
                    className="size-11 shrink-0 stroke-[1.4] text-emerald-200 sm:size-16"
                    aria-hidden
                />
            </section>
            <section className="space-y-4" aria-labelledby="dashboard-actions">
                <h2 id="dashboard-actions" className="text-xl font-semibold">
                    {ui.quick_actions}
                </h2>
                <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                    {actions.map(({ title, href, icon: Icon }) => (
                        <Link
                            key={href.url}
                            href={href}
                            className="group flex min-h-20 items-center gap-3 rounded-2xl border bg-card p-4 font-semibold shadow-xs transition-colors hover:border-primary hover:bg-accent focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                        >
                            <span className="grid size-11 shrink-0 place-items-center rounded-xl bg-accent text-primary">
                                <Icon className="size-5" aria-hidden />
                            </span>
                            <span className="min-w-0 flex-1 break-words">
                                {title}
                            </span>
                            <ArrowUpRight
                                className="size-4 shrink-0 text-muted-foreground group-hover:text-primary"
                                aria-hidden
                            />
                        </Link>
                    ))}
                </div>
            </section>
        </div>
    );
}
