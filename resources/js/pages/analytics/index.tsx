import { Deferred, Head, router } from '@inertiajs/react';
import { flexRender, type SortingState } from '@tanstack/react-table';
import {
    getCoreRowModel,
    getSortedRowModel,
    legacyCreateColumnHelper as createColumnHelper,
    type LegacyColumnDef,
    useLegacyTable as useReactTable,
} from '@tanstack/react-table/legacy';
import {
    ArrowUpDown,
    BarChart3,
    DollarSign,
    Eye,
    MousePointerClick,
    Sparkles,
} from 'lucide-react';
import { useState } from 'react';
import {
    Area,
    AreaChart,
    Bar,
    BarChart,
    CartesianGrid,
    Tooltip,
    XAxis,
    YAxis,
} from 'recharts';
import { Badge } from '@/components/ui/badge';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { index as analyticsIndex } from '@/routes/analytics';
import type { BreadcrumbItem } from '@/types';

interface AccountOption {
    id: number;
    handle: string;
    display_name: string;
    platform: string;
    platform_label: string;
}

interface EngagementPoint {
    date: string;
    impressions: number;
    engagements: number;
    clicks: number;
}

interface PillarStat {
    pillar: string;
    posts: number;
    avg_engagement_pct: number;
}

interface PostMetricRow {
    id: number;
    account_handle: string;
    platform_label: string;
    pillar_label: string;
    body_preview: string;
    published_at: string | null;
    impressions: number;
    likes: number;
    replies: number;
    reposts: number;
    link_clicks: number;
    engagement_rate: number;
    is_recycled: boolean;
}

interface AnalyticsPayload {
    summary: {
        total_posts: number;
        total_impressions: number;
        total_engagements: number;
        total_link_clicks: number;
        avg_engagement_pct: number;
        monthly_ai_spend_usd: number;
    };
    engagement_trend: EngagementPoint[];
    pillar_breakdown: PillarStat[];
    post_rows: PostMetricRow[];
}

interface AnalyticsPageProps {
    accounts: AccountOption[];
    selectedAccountId: number | null;
    analytics?: AnalyticsPayload;
}

const breadcrumbs: BreadcrumbItem[] = [
    {
        title: 'Analytics',
        href: analyticsIndex(),
    },
];

const columnHelper = createColumnHelper<PostMetricRow>();

const columns = [
    columnHelper.accessor('account_handle', {
        header: 'Account',
        cell: (info) => (
            <div className="flex items-center gap-2">
                <span className="font-medium">@{info.getValue()}</span>
                <Badge variant="outline">
                    {info.row.original.platform_label}
                </Badge>
            </div>
        ),
    }),
    columnHelper.accessor('pillar_label', {
        header: 'Format',
        cell: (info) => (
            <div className="flex items-center gap-1.5">
                <Badge variant="secondary">{info.getValue()}</Badge>
                {info.row.original.is_recycled && (
                    <Badge variant="outline">Evergreen</Badge>
                )}
            </div>
        ),
    }),
    columnHelper.accessor('body_preview', {
        header: 'Post',
        cell: (info) => (
            <span className="line-clamp-1 max-w-xs text-sm text-muted-foreground">
                {info.getValue()}
            </span>
        ),
    }),
    columnHelper.accessor('impressions', {
        header: 'Impressions',
        cell: (info) => info.getValue().toLocaleString(),
    }),
    columnHelper.accessor('likes', {
        header: 'Likes',
        cell: (info) => info.getValue().toLocaleString(),
    }),
    columnHelper.accessor('replies', {
        header: 'Replies',
        cell: (info) => info.getValue().toLocaleString(),
    }),
    columnHelper.accessor('link_clicks', {
        header: 'Clicks',
        cell: (info) => info.getValue().toLocaleString(),
    }),
    columnHelper.accessor('engagement_rate', {
        header: 'Eng. Rate',
        cell: (info) => `${info.getValue().toFixed(2)}%`,
    }),
];

function AnalyticsSkeleton() {
    return (
        <div className="space-y-6">
            <div className="grid gap-4 md:grid-cols-4">
                {[1, 2, 3, 4].map((item) => (
                    <div
                        key={item}
                        className="h-28 animate-pulse rounded-xl border bg-muted/40"
                    />
                ))}
            </div>
            <div className="grid gap-6 lg:grid-cols-2">
                <div className="h-80 animate-pulse rounded-xl border bg-muted/40" />
                <div className="h-80 animate-pulse rounded-xl border bg-muted/40" />
            </div>
            <div className="h-64 animate-pulse rounded-xl border bg-muted/40" />
        </div>
    );
}

function PostMetricsTable({ rows }: { rows: PostMetricRow[] }) {
    const [sorting, setSorting] = useState<SortingState>([
        { id: 'engagement_rate', desc: true },
    ]);

    const table = useReactTable({
        data: rows,
        columns: columns as unknown as LegacyColumnDef<
            PostMetricRow,
            unknown
        >[],
        state: { sorting },
        onSortingChange: setSorting,
        getCoreRowModel: getCoreRowModel(),
        getSortedRowModel: getSortedRowModel(),
    });

    if (rows.length === 0) {
        return (
            <p className="py-8 text-center text-sm text-muted-foreground">
                No published posts with metrics in the last 30 days.
            </p>
        );
    }

    return (
        <div className="overflow-x-auto">
            <table className="w-full text-left text-sm">
                <thead className="border-b text-xs text-muted-foreground uppercase">
                    {table.getHeaderGroups().map((headerGroup) => (
                        <tr key={headerGroup.id}>
                            {headerGroup.headers.map((header) => (
                                <th key={header.id} className="px-3 py-2.5">
                                    <button
                                        type="button"
                                        className="inline-flex items-center gap-1 font-medium hover:text-foreground"
                                        onClick={header.column.getToggleSortingHandler()}
                                    >
                                        {flexRender(
                                            header.column.columnDef.header,
                                            header.getContext(),
                                        )}
                                        <ArrowUpDown className="h-3 w-3" />
                                    </button>
                                </th>
                            ))}
                        </tr>
                    ))}
                </thead>
                <tbody className="divide-y">
                    {table.getRowModel().rows.map((row) => (
                        <tr key={row.id} className="hover:bg-muted/30">
                            {row.getVisibleCells().map((cell) => (
                                <td key={cell.id} className="px-3 py-2.5">
                                    {flexRender(
                                        cell.column.columnDef.cell,
                                        cell.getContext(),
                                    )}
                                </td>
                            ))}
                        </tr>
                    ))}
                </tbody>
            </table>
        </div>
    );
}

export default function AnalyticsIndex({
    accounts,
    selectedAccountId,
    analytics,
}: AnalyticsPageProps) {
    const handleAccountFilter = (value: string) => {
        const accountId = value === '' ? undefined : Number(value);
        router.get(
            analyticsIndex.url({
                query: accountId ? { account_id: accountId } : undefined,
            }),
            {},
            { preserveState: true, replace: true },
        );
    };

    return (
        <>
            <Head title="Analytics" />
            <div className="flex h-full flex-1 flex-col gap-6 p-6">
                <div className="flex flex-wrap items-center justify-between gap-4">
                    <div>
                        <h1 className="text-2xl font-semibold tracking-tight">
                            Performance Analytics
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            30-day engagement trends, format performance, link
                            clicks, and monthly AI spend.
                        </p>
                    </div>
                    <div>
                        <select
                            aria-label="Filter by account"
                            value={selectedAccountId ?? ''}
                            onChange={(e) =>
                                handleAccountFilter(e.target.value)
                            }
                            className="h-9 rounded-md border border-input bg-background px-3 text-sm"
                        >
                            <option value="">All Connected Accounts</option>
                            {accounts.map((account) => (
                                <option key={account.id} value={account.id}>
                                    @{account.handle} ({account.platform_label})
                                </option>
                            ))}
                        </select>
                    </div>
                </div>

                <Deferred data="analytics" fallback={<AnalyticsSkeleton />}>
                    {analytics && (
                        <div className="space-y-6">
                            <div className="grid gap-4 md:grid-cols-2 lg:grid-cols-4">
                                <Card>
                                    <CardHeader className="flex flex-row items-center justify-between pb-2">
                                        <CardTitle className="text-sm font-medium">
                                            Total Impressions (30d)
                                        </CardTitle>
                                        <Eye className="h-4 w-4 text-muted-foreground" />
                                    </CardHeader>
                                    <CardContent>
                                        <div className="text-2xl font-bold">
                                            {analytics.summary.total_impressions.toLocaleString()}
                                        </div>
                                        <p className="text-xs text-muted-foreground">
                                            Across{' '}
                                            {analytics.summary.total_posts}{' '}
                                            published posts
                                        </p>
                                    </CardContent>
                                </Card>

                                <Card>
                                    <CardHeader className="flex flex-row items-center justify-between pb-2">
                                        <CardTitle className="text-sm font-medium">
                                            Avg Engagement Rate
                                        </CardTitle>
                                        <Sparkles className="h-4 w-4 text-muted-foreground" />
                                    </CardHeader>
                                    <CardContent>
                                        <div className="text-2xl font-bold">
                                            {analytics.summary.avg_engagement_pct.toFixed(
                                                2,
                                            )}
                                            %
                                        </div>
                                        <p className="text-xs text-muted-foreground">
                                            {analytics.summary.total_engagements.toLocaleString()}{' '}
                                            total interactions
                                        </p>
                                    </CardContent>
                                </Card>

                                <Card>
                                    <CardHeader className="flex flex-row items-center justify-between pb-2">
                                        <CardTitle className="text-sm font-medium">
                                            Tracked Link Clicks
                                        </CardTitle>
                                        <MousePointerClick className="h-4 w-4 text-muted-foreground" />
                                    </CardHeader>
                                    <CardContent>
                                        <div className="text-2xl font-bold">
                                            {analytics.summary.total_link_clicks.toLocaleString()}
                                        </div>
                                        <p className="text-xs text-muted-foreground">
                                            First-comment & short-link redirects
                                        </p>
                                    </CardContent>
                                </Card>

                                <Card>
                                    <CardHeader className="flex flex-row items-center justify-between pb-2">
                                        <CardTitle className="text-sm font-medium">
                                            Monthly AI Spend
                                        </CardTitle>
                                        <DollarSign className="h-4 w-4 text-muted-foreground" />
                                    </CardHeader>
                                    <CardContent>
                                        <div className="text-2xl font-bold">
                                            $
                                            {analytics.summary.monthly_ai_spend_usd.toFixed(
                                                4,
                                            )}
                                        </div>
                                        <p className="text-xs text-muted-foreground">
                                            Current calendar month
                                        </p>
                                    </CardContent>
                                </Card>
                            </div>

                            <div className="grid gap-6 lg:grid-cols-2">
                                <Card>
                                    <CardHeader>
                                        <CardTitle>
                                            Engagement Over Time
                                        </CardTitle>
                                        <CardDescription>
                                            Daily impressions and engagements
                                        </CardDescription>
                                    </CardHeader>
                                    <CardContent>
                                        {analytics.engagement_trend.length ===
                                        0 ? (
                                            <p className="py-12 text-center text-sm text-muted-foreground">
                                                No time-series metrics yet.
                                            </p>
                                        ) : (
                                            <AreaChart
                                                responsive
                                                data={
                                                    analytics.engagement_trend
                                                }
                                                className="h-72 w-full"
                                            >
                                                <CartesianGrid strokeDasharray="3 3" />
                                                <XAxis dataKey="date" />
                                                <YAxis />
                                                <Tooltip />
                                                <Area
                                                    type="monotone"
                                                    dataKey="impressions"
                                                    stroke="#2563eb"
                                                    fill="#3b82f6"
                                                    fillOpacity={0.2}
                                                />
                                                <Area
                                                    type="monotone"
                                                    dataKey="engagements"
                                                    stroke="#16a34a"
                                                    fill="#22c55e"
                                                    fillOpacity={0.25}
                                                />
                                            </AreaChart>
                                        )}
                                    </CardContent>
                                </Card>

                                <Card>
                                    <CardHeader className="flex flex-row items-center justify-between">
                                        <div>
                                            <CardTitle>
                                                Pillar Format Breakdown
                                            </CardTitle>
                                            <CardDescription>
                                                Average engagement rate (%) by
                                                content format
                                            </CardDescription>
                                        </div>
                                        <BarChart3 className="h-4 w-4 text-muted-foreground" />
                                    </CardHeader>
                                    <CardContent>
                                        {analytics.pillar_breakdown.length ===
                                        0 ? (
                                            <p className="py-12 text-center text-sm text-muted-foreground">
                                                No pillar metrics yet.
                                            </p>
                                        ) : (
                                            <BarChart
                                                responsive
                                                data={
                                                    analytics.pillar_breakdown
                                                }
                                                className="h-72 w-full"
                                            >
                                                <CartesianGrid strokeDasharray="3 3" />
                                                <XAxis dataKey="pillar" />
                                                <YAxis />
                                                <Tooltip />
                                                <Bar
                                                    dataKey="avg_engagement_pct"
                                                    fill="#6366f1"
                                                    radius={[4, 4, 0, 0]}
                                                />
                                            </BarChart>
                                        )}
                                    </CardContent>
                                </Card>
                            </div>

                            <Card>
                                <CardHeader>
                                    <CardTitle>
                                        Published Posts Performance
                                    </CardTitle>
                                    <CardDescription>
                                        Sortable breakdown of recent posts and
                                        recycled evergreen winners.
                                    </CardDescription>
                                </CardHeader>
                                <CardContent>
                                    <PostMetricsTable
                                        rows={analytics.post_rows}
                                    />
                                </CardContent>
                            </Card>
                        </div>
                    )}
                </Deferred>
            </div>
        </>
    );
}

AnalyticsIndex.layout = {
    breadcrumbs,
};
