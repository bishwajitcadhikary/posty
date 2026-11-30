import { Head, router, usePoll } from '@inertiajs/react';
import { AlertTriangle, ShieldAlert } from 'lucide-react';
import Heading from '@/components/heading';
import { Badge } from '@/components/ui/badge';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { index as commentsIndex } from '@/routes/comments';

type DraftItem = {
    id: number;
    version: number;
    state: string;
    state_label: string;
    tone_modifier: string;
    draft_text: string;
    final_text: string | null;
    decision: string | null;
    expires_at: string;
};

type CommentItem = {
    id: number;
    account_handle: string;
    platform: string;
    platform_label: string;
    post_permalink: string | null;
    post_excerpt: string;
    commenter_handle: string;
    commenter_interactions: number;
    body: string;
    intent: string | null;
    is_spam: boolean;
    needs_priority_alert: boolean;
    ingested_via: string;
    commented_at: string;
    drafts: DraftItem[];
};

type AccountOption = {
    id: number;
    handle: string;
    platform: string;
};

type Props = {
    comments: {
        data: CommentItem[];
    };
    accounts: AccountOption[];
    intents: string[];
    filters: {
        account_id: number | null;
        intent: string | null;
        state: string | null;
    };
};

export default function CommentsIndex({
    comments,
    accounts,
    intents,
    filters,
}: Props) {
    usePoll(10000);

    function applyFilter(
        key: 'account_id' | 'intent' | 'state',
        value: string,
    ) {
        router.get(
            commentsIndex.url(),
            {
                ...filters,
                [key]: value || undefined,
            },
            { preserveState: true, replace: true },
        );
    }

    return (
        <>
            <Head title="Comments" />
            <div className="flex flex-col gap-6 p-4 md:p-6">
                <Heading
                    title="Comments & Reply Drafts"
                    description="Real-time comment triage, thread context, and Telegram approval states across your accounts."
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
                        value={filters.intent ?? ''}
                        onChange={(e) => applyFilter('intent', e.target.value)}
                    >
                        <option value="">All Intents</option>
                        {intents.map((intent) => (
                            <option key={intent} value={intent}>
                                {intent}
                            </option>
                        ))}
                    </select>

                    <select
                        className="h-9 rounded-md border bg-background px-3 text-sm"
                        value={filters.state ?? ''}
                        onChange={(e) => applyFilter('state', e.target.value)}
                    >
                        <option value="">All Draft States</option>
                        <option value="pending_approval">
                            Pending Approval
                        </option>
                        <option value="published">Published</option>
                        <option value="rejected">Rejected</option>
                        <option value="expired">Expired</option>
                        <option value="failed">Failed</option>
                    </select>
                </div>

                {comments.data.length === 0 ? (
                    <Card>
                        <CardContent className="py-10 text-center text-sm text-muted-foreground">
                            No comments captured yet. Inbound webhooks and
                            gap-fill runs will appear here automatically.
                        </CardContent>
                    </Card>
                ) : (
                    <div className="space-y-4">
                        {comments.data.map((comment) => (
                            <Card key={comment.id}>
                                <CardHeader className="flex flex-row items-start justify-between gap-4">
                                    <div>
                                        <CardTitle className="text-base">
                                            @{comment.commenter_handle} on @
                                            {comment.account_handle} (
                                            {comment.platform_label})
                                        </CardTitle>
                                        <CardDescription>
                                            Via {comment.ingested_via} · Prior
                                            interactions:{' '}
                                            {comment.commenter_interactions}
                                        </CardDescription>
                                    </div>
                                    <div className="flex flex-wrap gap-2">
                                        {comment.needs_priority_alert && (
                                            <Badge variant="destructive">
                                                <AlertTriangle className="mr-1 h-3 w-3" />
                                                Priority
                                            </Badge>
                                        )}
                                        {comment.is_spam && (
                                            <Badge variant="secondary">
                                                <ShieldAlert className="mr-1 h-3 w-3" />
                                                Spam
                                            </Badge>
                                        )}
                                        {comment.intent && (
                                            <Badge variant="outline">
                                                {comment.intent}
                                            </Badge>
                                        )}
                                    </div>
                                </CardHeader>
                                <CardContent className="space-y-3 text-sm">
                                    <div className="rounded-md bg-muted/50 p-3">
                                        {comment.body}
                                    </div>

                                    {comment.drafts.map((draft) => (
                                        <div
                                            key={draft.id}
                                            className="rounded-md border p-3"
                                        >
                                            <div className="mb-1 flex items-center justify-between text-xs text-muted-foreground">
                                                <span>
                                                    Draft v{draft.version} (
                                                    {draft.tone_modifier})
                                                </span>
                                                <Badge variant="outline">
                                                    {draft.state_label}
                                                </Badge>
                                            </div>
                                            <div>
                                                {draft.final_text ??
                                                    draft.draft_text}
                                            </div>
                                        </div>
                                    ))}
                                </CardContent>
                            </Card>
                        ))}
                    </div>
                )}
            </div>
        </>
    );
}

CommentsIndex.layout = {
    breadcrumbs: [
        {
            title: 'Comments',
            href: commentsIndex(),
        },
    ],
};
