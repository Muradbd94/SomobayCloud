import { Link, usePage } from '@inertiajs/react';
import {
    BookOpen,
    FolderGit2,
    LayoutGrid,
    Shield,
    UserPlus,
    Users,
} from 'lucide-react';
import AppLogo from '@/components/app-logo';
import { NavFooter } from '@/components/nav-footer';
import { NavMain } from '@/components/nav-main';
import { NavUser } from '@/components/nav-user';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { dashboard } from '@/routes';
import { create as provisionAccount } from '@/routes/account-provision';
import { index as memberAccountAccess } from '@/routes/member-account-access';
import { index as membershipApplications } from '@/routes/membership-applications';
import { index as roleAccess } from '@/routes/role-access';
import type { NavItem } from '@/types';

const mainNavItems: NavItem[] = [
    {
        title: 'Dashboard',
        href: dashboard(),
        icon: LayoutGrid,
    },
];

const footerNavItems: NavItem[] = [
    {
        title: 'Repository',
        href: 'https://github.com/laravel/react-starter-kit',
        icon: FolderGit2,
    },
    {
        title: 'Documentation',
        href: 'https://laravel.com/docs/starter-kits#react',
        icon: BookOpen,
    },
];

export function AppSidebar() {
    const { auth, membershipApplicationsLabel } = usePage().props;
    const items = [...mainNavItems];
    if (membershipApplicationsLabel) {
        items.push({
            title: membershipApplicationsLabel,
            href: membershipApplications(),
            icon: Users,
        });
    }
    if (auth.manageMemberAccessLabel) {
        items.push({
            title: auth.manageMemberAccessLabel,
            href: memberAccountAccess(),
            icon: Shield,
        });
    }
    if (auth.manageRoleAccessLabel) {
        items.push({
            title: auth.manageRoleAccessLabel,
            href: roleAccess(),
            icon: Users,
        });
    }
    if (auth.provisionAccountLabel) {
        items.push({
            title: auth.provisionAccountLabel,
            href: provisionAccount(),
            icon: UserPlus,
        });
    }

    return (
        <Sidebar collapsible="icon" variant="inset">
            <SidebarHeader>
                <SidebarMenu>
                    <SidebarMenuItem>
                        <SidebarMenuButton size="lg" asChild>
                            <Link href={dashboard()} prefetch>
                                <AppLogo />
                            </Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                </SidebarMenu>
            </SidebarHeader>

            <SidebarContent>
                <NavMain items={items} />
            </SidebarContent>

            <SidebarFooter>
                <NavFooter items={footerNavItems} className="mt-auto" />
                <NavUser />
            </SidebarFooter>
        </Sidebar>
    );
}
