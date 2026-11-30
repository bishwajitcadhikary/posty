import { Form, Head } from '@inertiajs/react';
import { Rss, Sparkles, Trash2 } from 'lucide-react';
import {
    destroy as destroySource,
    draftTopic,
    store as storeSource,
} from '@/actions/App/Http/Controllers/ContentSourceController';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { index as sourcesIndex } from '@/routes/sources';

type SourceItem = {
    id: number;
    account_handle: string;
    platform: string;
    type: string;
    name: string;
    url_or_query: string;
    is_active: boolean;
    last_fetched_at: string | null;
};

type TopicItem = {
    id: number;
    social_account_id: number;
    account_handle: string;
    title: string;
    url: string;
    relevance_score: number | null;
    proposed_angle: string | null;
    status: string;
};

type AccountOption = {
    id: number;
    handle: string;
    platform: string;
};

type Props = {
    sources: SourceItem[];
    topics: TopicItem[];
    accounts: AccountOption[];
};

export default function SourcesIndex({ sources, topics, accounts }: Props) {
    return (
        <>
            <Head title="Content Sources" />
            <div className="flex flex-col gap-6 p-4 md:p-6">
                <Heading
                    title="Content Sources & Topic Discovery"
                    description="Configure RSS feeds, newsletters, subreddits, news APIs, or topic prompts with URL + semantic deduplication."
                />

                <Card>
                    <CardHeader>
                        <CardTitle>Add Discovery Source</CardTitle>
                        <CardDescription>
                            Topics are fetched periodically and deduplicated
                            before AI scoring.
                        </CardDescription>
                    </CardHeader>
                    <CardContent>
                        <Form
                            {...storeSource.form()}
                            resetOnSuccess
                            className="grid gap-4 md:grid-cols-2"
                        >
                            {({ errors, processing }) => (
                                <>
                                    <div className="space-y-1">
                                        <Label htmlFor="social_account_id">
                                            Account
                                        </Label>
                                        <select
                                            id="social_account_id"
                                            name="social_account_id"
                                            className="h-9 w-full rounded-md border bg-background px-3 text-sm"
                                        >
                                            {accounts.map((acc) => (
                                                <option
                                                    key={acc.id}
                                                    value={acc.id}
                                                >
                                                    @{acc.handle} (
                                                    {acc.platform})
                                                </option>
                                            ))}
                                        </select>
                                        <InputError
                                            message={errors.social_account_id}
                                        />
                                    </div>

                                    <div className="space-y-1">
                                        <Label htmlFor="type">
                                            Source Type
                                        </Label>
                                        <select
                                            id="type"
                                            name="type"
                                            className="h-9 w-full rounded-md border bg-background px-3 text-sm"
                                        >
                                            <option value="rss">
                                                RSS Feed
                                            </option>
                                            <option value="newsletter">
                                                Newsletter RSS
                                            </option>
                                            <option value="subreddit">
                                                Subreddit
                                            </option>
                                            <option value="news_api">
                                                News API
                                            </option>
                                            <option value="topic_keyword">
                                                Topic Keyword
                                            </option>
                                        </select>
                                        <InputError message={errors.type} />
                                    </div>

                                    <div className="space-y-1">
                                        <Label htmlFor="name">Name</Label>
                                        <Input
                                            id="name"
                                            name="name"
                                            placeholder="Laravel News"
                                        />
                                        <InputError message={errors.name} />
                                    </div>

                                    <div className="space-y-1">
                                        <Label htmlFor="url_or_query">
                                            URL or Query
                                        </Label>
                                        <Input
                                            id="url_or_query"
                                            name="url_or_query"
                                            placeholder="https://feed.laravel-news.com"
                                        />
                                        <InputError
                                            message={errors.url_or_query}
                                        />
                                    </div>

                                    <div className="md:col-span-2">
                                        <Button
                                            type="submit"
                                            disabled={
                                                processing ||
                                                accounts.length === 0
                                            }
                                        >
                                            <Rss className="mr-2 h-4 w-4" />
                                            Add Source
                                        </Button>
                                    </div>
                                </>
                            )}
                        </Form>
                    </CardContent>
                </Card>

                <div className="grid gap-6 lg:grid-cols-2">
                    <Card>
                        <CardHeader>
                            <CardTitle>Active Sources</CardTitle>
                        </CardHeader>
                        <CardContent className="space-y-3">
                            {sources.length === 0 ? (
                                <p className="text-sm text-muted-foreground">
                                    No sources configured.
                                </p>
                            ) : (
                                sources.map((source) => (
                                    <div
                                        key={source.id}
                                        className="flex items-center justify-between rounded-md border p-3 text-sm"
                                    >
                                        <div>
                                            <div className="font-medium">
                                                {source.name}{' '}
                                                <Badge variant="outline">
                                                    {source.type}
                                                </Badge>
                                            </div>
                                            <div className="text-xs text-muted-foreground">
                                                @{source.account_handle} ·{' '}
                                                {source.url_or_query}
                                            </div>
                                        </div>
                                        <Form
                                            {...destroySource.form(source.id)}
                                        >
                                            <Button
                                                type="submit"
                                                variant="ghost"
                                                size="sm"
                                            >
                                                <Trash2 className="h-4 w-4" />
                                            </Button>
                                        </Form>
                                    </div>
                                ))
                            )}
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader>
                            <CardTitle>Discovered Topics Queue</CardTitle>
                        </CardHeader>
                        <CardContent className="space-y-3">
                            {topics.length === 0 ? (
                                <p className="text-sm text-muted-foreground">
                                    No topics discovered yet.
                                </p>
                            ) : (
                                topics.map((topic) => (
                                    <div
                                        key={topic.id}
                                        className="space-y-2 rounded-md border p-3 text-sm"
                                    >
                                        <div className="flex items-start justify-between gap-2">
                                            <div className="font-medium">
                                                {topic.title}
                                            </div>
                                            <Badge
                                                variant={
                                                    topic.status === 'duplicate'
                                                        ? 'secondary'
                                                        : 'outline'
                                                }
                                            >
                                                {topic.status}
                                            </Badge>
                                        </div>
                                        {topic.proposed_angle && (
                                            <p className="text-xs text-muted-foreground">
                                                {topic.proposed_angle}
                                            </p>
                                        )}
                                        <div className="flex items-center justify-between text-xs text-muted-foreground">
                                            <span>
                                                @{topic.account_handle}
                                                {topic.relevance_score !== null
                                                    ? ` · Score: ${topic.relevance_score.toFixed(2)}`
                                                    : ''}
                                            </span>
                                            {topic.status === 'queued' && (
                                                <Form
                                                    {...draftTopic.form(
                                                        topic.id,
                                                    )}
                                                >
                                                    <Button
                                                        type="submit"
                                                        size="sm"
                                                        variant="outline"
                                                    >
                                                        <Sparkles className="mr-1 h-3 w-3" />
                                                        Draft Now
                                                    </Button>
                                                </Form>
                                            )}
                                        </div>
                                    </div>
                                ))
                            )}
                        </CardContent>
                    </Card>
                </div>
            </div>
        </>
    );
}

SourcesIndex.layout = {
    breadcrumbs: [
        {
            title: 'Content Sources',
            href: sourcesIndex(),
        },
    ],
};
