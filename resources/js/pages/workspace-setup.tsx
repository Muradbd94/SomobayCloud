import { Head, Link, usePage } from '@inertiajs/react';
import { ChevronRight } from 'lucide-react';
import WorkspacePage from '@/components/workspace-page';
import WorkspacePageHeader from '@/components/workspace-page-header';
import { useWorkspaceNavigation } from '@/hooks/use-workspace-navigation';

export default function WorkspaceSetup() {
    const { ui } = usePage().props;
    const { setupGroups } = useWorkspaceNavigation();

    return (
        <WorkspacePage>
            <Head title={ui.setup} />
            <WorkspacePageHeader
                title={ui.setup}
                description={ui.setup_description}
            />
            <div className="grid items-start gap-4 @2xl:grid-cols-2">
                {setupGroups.map((group) => (
                    <section
                        key={group.id}
                        className="rounded-2xl border bg-card p-4"
                    >
                        <h2 className="mb-2 flex items-center gap-2 font-semibold">
                            <group.icon
                                className="size-5 text-primary"
                                aria-hidden
                            />
                            {group.title}
                        </h2>
                        <ul className="divide-y">
                            {group.items.map((item) => (
                                <li key={item.href.url}>
                                    <Link
                                        href={item.href}
                                        className="flex min-h-12 items-center gap-3 rounded-lg px-2 text-sm hover:bg-accent"
                                    >
                                        <item.icon
                                            className="size-4 shrink-0 text-muted-foreground"
                                            aria-hidden
                                        />
                                        <span className="flex-1">
                                            {item.title}
                                        </span>
                                        <ChevronRight
                                            className="size-4 text-muted-foreground"
                                            aria-hidden
                                        />
                                    </Link>
                                </li>
                            ))}
                        </ul>
                    </section>
                ))}
            </div>
        </WorkspacePage>
    );
}
