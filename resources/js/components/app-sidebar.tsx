import { Link } from '@inertiajs/react';
import {
    BarChart3,
    BookOpen,
    CalendarClock,
    FolderGit2,
    History,
    LayoutGrid,
    MessageSquare,
    Rocket,
    Rss,
    Share2,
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
import { index as accountsIndex } from '@/routes/accounts';
import { index as analyticsIndex } from '@/routes/analytics';
import { index as auditLogsIndex } from '@/routes/audit-logs';
import { create as campaignsCreate } from '@/routes/campaigns';
import { index as commentsIndex } from '@/routes/comments';
import { index as postsIndex } from '@/routes/posts';
import { index as sourcesIndex } from '@/routes/sources';
import type { NavItem } from '@/types';

const mainNavItems: NavItem[] = [
    {
        title: 'Dashboard',
        href: dashboard(),
        icon: LayoutGrid,
    },
    {
        title: 'Analytics',
        href: analyticsIndex(),
        icon: BarChart3,
    },
    {
        title: 'Social Accounts',
        href: accountsIndex(),
        icon: Share2,
    },
    {
        title: 'Content Sources',
        href: sourcesIndex(),
        icon: Rss,
    },
    {
        title: 'Posts & Schedule',
        href: postsIndex(),
        icon: CalendarClock,
    },
    {
        title: 'Campaigns',
        href: campaignsCreate(),
        icon: Rocket,
    },
    {
        title: 'Comments',
        href: commentsIndex(),
        icon: MessageSquare,
    },
    {
        title: 'Audit Log',
        href: auditLogsIndex(),
        icon: History,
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
                <NavMain items={mainNavItems} />
            </SidebarContent>

            <SidebarFooter>
                <NavFooter items={footerNavItems} className="mt-auto" />
                <NavUser />
            </SidebarFooter>
        </Sidebar>
    );
}
