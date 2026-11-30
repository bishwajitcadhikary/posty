import { Head, router, usePoll } from '@inertiajs/react';
import { CalendarClock, Link2 } from 'lucide-react';
import Heading from '@/components/heading';
import { Badge } from '@/components/ui/badge';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { index as postsIndex } from '@/routes/posts';

type PostItem = {
    id: number;
    account_handle: string;
    platform_label: string;
    origin: string;
    state: string;
    state_label: string;
    pillar_format: string | null;
    body: string;
    first_comment_url: string | null;
    alt_text: string | null;
    media_url: string | null;
    permalink: string | null;
    scheduled_for: string | null;
    published_at: string | null;
};

type AccountOption = {
    id: number;
    handle: string;
    platform: string;
};

type Props = {
    posts: {
        data: PostItem[];
    };
    accounts: AccountOption[];
    filters: {
        account_id: number | null;
        state: string | null;
    };
};

export default function PostsIndex({ posts, accounts, filters }: Props) {
    usePoll(10000);

    function applyFilter(key: 'account_id' | 'state', value: string) {
        router.get(
            postsIndex.url(),
            {
                ...filters,
                [key]: value || undefined,
            },
            { preserveState: true, replace: true },
        );
    }

    return (
        <>
            <Head title="Posts & Schedule" />
            <div className="flex flex-col gap-6 p-4 md:p-6">
                <Heading
                    title="Posts & Schedule"
                    description="Autonomous, scheduled, and published posts with generated visual cards and first-comment link placement."
                />

                <div className="flex flex-wrap gap-3">
                    <select
                        className="h-9 rounded-md border bg-background px-3 text-sm"
                        value={filters.account_id ?? ''}
                        onChange={(e) =>
                            applyFilter('account_id', e.target.value)
                        }
                    >
                        <option value="">All Accounts</option>
                        {accounts.map((acc) => (
                            <option key={acc.id} value={acc.id}>
                                @{acc.handle} ({acc.platform})
                            </option>
                        ))}
                    </select>

                    <select
                        className="h-9 rounded-md border bg-background px-3 text-sm"
                        value={filters.state ?? ''}
                        onChange={(e) => applyFilter('state', e.target.value)}
                    >
                        <option value="">All States</option>
                        <option value="pending_approval">
                            Pending Approval
                        </option>
                        <option value="scheduled">Scheduled</option>
                        <option value="published">Published</option>
                        <option value="rejected">Rejected</option>
                        <option value="expired">Expired</option>
                        <option value="failed">Failed</option>
                    </select>
                </div>

                {posts.data.length === 0 ? (
                    <Card>
                        <CardContent className="py-10 text-center text-sm text-muted-foreground">
                            No posts yet. Add content sources or connect an
                            account to start autonomous drafting.
                        </CardContent>
                    </Card>
                ) : (
                    <div className="grid gap-4 md:grid-cols-2">
                        {posts.data.map((post) => (
                            <Card key={post.id}>
                                <CardHeader className="flex flex-row items-start justify-between gap-2">
                                    <div>
                                        <CardTitle className="text-base">
                                            @{post.account_handle} (
                                            {post.platform_label})
                                        </CardTitle>
                                        <CardDescription>
                                            {post.origin}{' '}
                                            {post.pillar_format
                                                ? `· ${post.pillar_format}`
                                                : ''}
                                        </CardDescription>
                                    </div>
                                    <Badge variant="outline">
                                        {post.state_label}
                                    </Badge>
                                </CardHeader>
                                <CardContent className="space-y-3 text-sm">
                                    <p className="whitespace-pre-wrap">
                                        {post.body}
                                    </p>
                                    {post.media_url && (
                                        <img
                                            src={post.media_url}
                                            alt={
                                                post.alt_text ??
                                                'Generated post visual'
                                            }
                                            className="rounded-md border object-cover"
                                        />
                                    )}
                                    {post.first_comment_url && (
                                        <div className="flex items-center gap-2 text-xs text-muted-foreground">
                                            <Link2 className="h-3 w-3" />
                                            <span>
                                                First reply link:{' '}
                                                {post.first_comment_url}
                                            </span>
                                        </div>
                                    )}
                                    {(post.scheduled_for ||
                                        post.published_at) && (
                                        <div className="flex items-center gap-2 text-xs text-muted-foreground">
                                            <CalendarClock className="h-3 w-3" />
                                            <span>
                                                {post.published_at
                                                    ? `Published: ${post.published_at}`
                                                    : `Scheduled: ${post.scheduled_for}`}
                                            </span>
                                        </div>
                                    )}
                                </CardContent>
                            </Card>
                        ))}
                    </div>
                )}
            </div>
        </>
    );
}

PostsIndex.layout = {
    breadcrumbs: [
        {
            title: 'Posts & Schedule',
            href: postsIndex(),
        },
    ],
};
