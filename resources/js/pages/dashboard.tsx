import { Head, Link, usePoll } from '@inertiajs/react';
import {
    Activity,
    AlertTriangle,
    BarChart3,
    CheckCircle2,
    Clock,
    PauseCircle,
    Rocket,
    Share2,
    ShieldCheck,
} from 'lucide-react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { dashboard } from '@/routes';
import {
    index as accountsIndex,
    show as accountsShow,
} from '@/routes/accounts';
import { index as analyticsIndex } from '@/routes/analytics';
import { create as campaignsCreate } from '@/routes/campaigns';
import { index as commentsIndex } from '@/routes/comments';
import { index as postsIndex } from '@/routes/posts';
import type { BreadcrumbItem } from '@/types';

interface AccountSummary {
    id: number;
    handle: string;
    display_name: string;
    platform: string;
    platform_label: string;
    is_paused: boolean;
    needs_reauth: boolean;
    trusted_mode_enabled: boolean;
    monthly_spend_usd: number;
    monthly_cap_usd: number;
}

interface DashboardKpis {
    pending_approvals: number;
    pending_drafts: number;
    pending_posts: number;
    published_today: number;
    impressions_7d: number;
    engagements_7d: number;
    link_clicks_7d: number;
}

interface ActivityItem {
    id: number;
    log_name: string | null;
    description: string;
    created_at: string | null;
}

interface DashboardProps {
    accounts: AccountSummary[];
    kpis: DashboardKpis;
    recentActivity: ActivityItem[];
}

const breadcrumbs: BreadcrumbItem[] = [
    {
        title: 'Dashboard',
        href: dashboard(),
    },
];

export default function Dashboard({
    accounts,
    kpis,
    recentActivity,
}: DashboardProps) {
    usePoll(30000);

    return (
        <>
            <Head title="Dashboard" />
            <div className="flex h-full flex-1 flex-col gap-6 p-6">
                <div className="flex flex-wrap items-center justify-between gap-4">
                    <div>
                        <h1 className="text-2xl font-semibold tracking-tight">
                            Command Center
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            Live overview across your autonomous social accounts
                            and Telegram approval gates.
                        </p>
                    </div>
                    <div className="flex items-center gap-2">
                        <Button variant="outline" asChild>
                            <Link href={analyticsIndex()}>
                                <BarChart3 className="mr-2 h-4 w-4" />
                                Analytics
                            </Link>
                        </Button>
                        <Button asChild>
                            <Link href={campaignsCreate()}>
                                <Rocket className="mr-2 h-4 w-4" />
                                New Campaign
                            </Link>
                        </Button>
                    </div>
                </div>

                <div className="grid gap-4 md:grid-cols-2 lg:grid-cols-4">
                    <Card>
                        <CardHeader className="flex flex-row items-center justify-between pb-2">
                            <CardTitle className="text-sm font-medium">
                                Pending Approvals
                            </CardTitle>
                            <Clock className="h-4 w-4 text-muted-foreground" />
                        </CardHeader>
                        <CardContent>
                            <div className="text-2xl font-bold">
                                {kpis.pending_approvals}
                            </div>
                            <p className="text-xs text-muted-foreground">
                                {kpis.pending_posts} posts,{' '}
                                {kpis.pending_drafts} replies awaiting Telegram
                            </p>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader className="flex flex-row items-center justify-between pb-2">
                            <CardTitle className="text-sm font-medium">
                                Published Today
                            </CardTitle>
                            <CheckCircle2 className="h-4 w-4 text-muted-foreground" />
                        </CardHeader>
                        <CardContent>
                            <div className="text-2xl font-bold">
                                {kpis.published_today}
                            </div>
                            <p className="text-xs text-muted-foreground">
                                Approved posts & replies live today
                            </p>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader className="flex flex-row items-center justify-between pb-2">
                            <CardTitle className="text-sm font-medium">
                                7-Day Impressions
                            </CardTitle>
                            <BarChart3 className="h-4 w-4 text-muted-foreground" />
                        </CardHeader>
                        <CardContent>
                            <div className="text-2xl font-bold">
                                {kpis.impressions_7d.toLocaleString()}
                            </div>
                            <p className="text-xs text-muted-foreground">
                                {kpis.engagements_7d.toLocaleString()}{' '}
                                engagements
                            </p>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader className="flex flex-row items-center justify-between pb-2">
                            <CardTitle className="text-sm font-medium">
                                7-Day Link Clicks
                            </CardTitle>
                            <Share2 className="h-4 w-4 text-muted-foreground" />
                        </CardHeader>
                        <CardContent>
                            <div className="text-2xl font-bold">
                                {kpis.link_clicks_7d.toLocaleString()}
                            </div>
                            <p className="text-xs text-muted-foreground">
                                Across first-comment & tracked links
                            </p>
                        </CardContent>
                    </Card>
                </div>

                <div className="grid gap-6 lg:grid-cols-3">
                    <Card className="lg:col-span-2">
                        <CardHeader className="flex flex-row items-center justify-between">
                            <div>
                                <CardTitle>Connected Accounts</CardTitle>
                                <CardDescription>
                                    Status, Trusted Mode, and monthly AI budget
                                    utilization.
                                </CardDescription>
                            </div>
                            <Button variant="ghost" size="sm" asChild>
                                <Link href={accountsIndex()}>Manage</Link>
                            </Button>
                        </CardHeader>
                        <CardContent>
                            {accounts.length === 0 ? (
                                <div className="rounded-lg border border-dashed p-6 text-center text-sm text-muted-foreground">
                                    No social accounts connected yet. Connect
                                    your first account to start autonomous
                                    workflows.
                                </div>
                            ) : (
                                <div className="space-y-3">
                                    {accounts.map((account) => {
                                        const spendPct =
                                            account.monthly_cap_usd > 0
                                                ? Math.min(
                                                      100,
                                                      Math.round(
                                                          (account.monthly_spend_usd /
                                                              account.monthly_cap_usd) *
                                                              100,
                                                      ),
                                                  )
                                                : 0;

                                        return (
                                            <Link
                                                key={account.id}
                                                href={accountsShow(account.id)}
                                                className="flex flex-wrap items-center justify-between gap-3 rounded-lg border p-3 transition-colors hover:bg-muted/50"
                                            >
                                                <div className="space-y-1">
                                                    <div className="flex items-center gap-2">
                                                        <span className="font-medium">
                                                            @{account.handle}
                                                        </span>
                                                        <Badge variant="secondary">
                                                            {
                                                                account.platform_label
                                                            }
                                                        </Badge>
                                                        {account.trusted_mode_enabled && (
                                                            <Badge
                                                                variant="outline"
                                                                className="gap-1"
                                                            >
                                                                <ShieldCheck className="h-3 w-3" />
                                                                Trusted Mode
                                                            </Badge>
                                                        )}
                                                    </div>
                                                    <p className="text-xs text-muted-foreground">
                                                        AI Spend: $
                                                        {account.monthly_spend_usd.toFixed(
                                                            4,
                                                        )}{' '}
                                                        / $
                                                        {account.monthly_cap_usd.toFixed(
                                                            2,
                                                        )}{' '}
                                                        ({spendPct}%)
                                                    </p>
                                                </div>
                                                <div className="flex items-center gap-2">
                                                    {account.needs_reauth ? (
                                                        <Badge variant="destructive">
                                                            <AlertTriangle className="mr-1 h-3 w-3" />
                                                            Needs Reauth
                                                        </Badge>
                                                    ) : account.is_paused ? (
                                                        <Badge variant="outline">
                                                            <PauseCircle className="mr-1 h-3 w-3" />
                                                            Paused
                                                        </Badge>
                                                    ) : (
                                                        <Badge>Active</Badge>
                                                    )}
                                                </div>
                                            </Link>
                                        );
                                    })}
                                </div>
                            )}
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader className="flex flex-row items-center justify-between">
                            <div>
                                <CardTitle>Recent Activity</CardTitle>
                                <CardDescription>
                                    Latest autonomous & approval events
                                </CardDescription>
                            </div>
                            <Activity className="h-4 w-4 text-muted-foreground" />
                        </CardHeader>
                        <CardContent>
                            {recentActivity.length === 0 ? (
                                <p className="text-sm text-muted-foreground">
                                    No activity recorded yet.
                                </p>
                            ) : (
                                <div className="space-y-3">
                                    {recentActivity.map((item) => (
                                        <div
                                            key={item.id}
                                            className="border-b pb-2 last:border-b-0 last:pb-0"
                                        >
                                            <p className="text-sm font-medium">
                                                {item.description}
                                            </p>
                                            <div className="mt-1 flex items-center gap-2 text-xs text-muted-foreground">
                                                {item.log_name && (
                                                    <Badge
                                                        variant="outline"
                                                        className="text-[10px]"
                                                    >
                                                        {item.log_name}
                                                    </Badge>
                                                )}
                                                {item.created_at && (
                                                    <span>
                                                        {new Date(
                                                            item.created_at,
                                                        ).toLocaleString()}
                                                    </span>
                                                )}
                                            </div>
                                        </div>
                                    ))}
                                </div>
                            )}
                            <div className="mt-4 flex gap-2">
                                <Button
                                    variant="outline"
                                    size="sm"
                                    className="flex-1"
                                    asChild
                                >
                                    <Link href={postsIndex()}>Posts</Link>
                                </Button>
                                <Button
                                    variant="outline"
                                    size="sm"
                                    className="flex-1"
                                    asChild
                                >
                                    <Link href={commentsIndex()}>Comments</Link>
                                </Button>
                            </div>
                        </CardContent>
                    </Card>
                </div>
            </div>
        </>
    );
}

Dashboard.layout = {
    breadcrumbs,
};
