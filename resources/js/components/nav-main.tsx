import { Link, usePage } from '@inertiajs/react';
import { ChevronDown } from 'lucide-react';
import { useState } from 'react';
import {
    Collapsible,
    CollapsibleContent,
    CollapsibleTrigger,
} from '@/components/ui/collapsible';
import {
    SidebarGroup,
    SidebarGroupLabel,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
    useSidebar,
} from '@/components/ui/sidebar';
import { useCurrentUrl } from '@/hooks/use-current-url';
import type { useWorkspaceNavigation } from '@/hooks/use-workspace-navigation';
import type { NavItem } from '@/types';

type WorkspaceNavigation = ReturnType<typeof useWorkspaceNavigation>;
type NavigationGroup = WorkspaceNavigation['groups'][number];

function NavigationLink({ item }: { item: NavItem }) {
    const { isCurrentOrParentUrl } = useCurrentUrl();
    const { setOpenMobile } = useSidebar();
    const active = isCurrentOrParentUrl(item.href);

    return (
        <SidebarMenuItem>
            <SidebarMenuButton
                asChild
                className="min-h-12 rounded-xl group-data-[collapsible=icon]:min-h-0 data-[active=true]:font-semibold"
                isActive={active}
                tooltip={{ children: item.title }}
            >
                <Link
                    href={item.href}
                    onClick={() => setOpenMobile(false)}
                    aria-current={active ? 'page' : undefined}
                >
                    {item.icon && <item.icon />}
                    <span>{item.title}</span>
                </Link>
            </SidebarMenuButton>
        </SidebarMenuItem>
    );
}

function NavigationSection({
    group,
    active,
}: {
    group: NavigationGroup;
    active: boolean;
}) {
    const [expanded, setExpanded] = useState(active);
    const { setOpen, state, isMobile } = useSidebar();
    const iconOnly = state === 'collapsed' && !isMobile;

    return (
        <Collapsible
            asChild
            open={!iconOnly && expanded}
            onOpenChange={(next) => {
                setExpanded(next);
                if (iconOnly) {
                    setOpen(true);
                }
            }}
        >
            <SidebarMenuItem>
                <CollapsibleTrigger asChild>
                    <SidebarMenuButton
                        className="group/section min-h-12 rounded-xl font-medium group-data-[collapsible=icon]:min-h-0"
                        isActive={active}
                        tooltip={{ children: group.title }}
                    >
                        <group.icon />
                        <span>{group.title}</span>
                        <ChevronDown className="ms-auto transition-transform group-data-[state=open]/section:rotate-180 motion-reduce:transition-none" />
                    </SidebarMenuButton>
                </CollapsibleTrigger>
                <CollapsibleContent>
                    <SidebarMenu className="my-1 ms-4 w-auto border-s ps-2">
                        {group.items.map((item) => (
                            <NavigationLink key={item.href.url} item={item} />
                        ))}
                    </SidebarMenu>
                </CollapsibleContent>
            </SidebarMenuItem>
        </Collapsible>
    );
}

export function NavMain({
    groups,
    overview,
    setup,
}: Pick<WorkspaceNavigation, 'groups' | 'overview' | 'setup'>) {
    const { ui } = usePage().props;
    const { isCurrentOrParentUrl } = useCurrentUrl();

    return (
        <SidebarGroup className="px-2 py-0">
            <SidebarGroupLabel>{ui.workspace}</SidebarGroupLabel>
            <SidebarMenu>
                <NavigationLink item={overview} />
                {groups.map((group) => {
                    const active = group.items.some((item) =>
                        isCurrentOrParentUrl(item.href),
                    );

                    return (
                        <NavigationSection
                            key={`${group.id}-${active}`}
                            group={group}
                            active={active}
                        />
                    );
                })}
                <NavigationLink item={setup} />
            </SidebarMenu>
        </SidebarGroup>
    );
}
