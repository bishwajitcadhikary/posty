import { Form, Head } from '@inertiajs/react';
import { Rocket } from 'lucide-react';
import { store as storeCampaign } from '@/actions/App/Http/Controllers/CampaignController';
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
import { create as campaignsCreate } from '@/routes/campaigns';

type AccountOption = {
    id: number;
    handle: string;
    platform: string;
    platform_label: string;
    max_characters: number;
};

type CampaignItem = {
    id: number;
    title: string;
    status: string;
    posts_count: number;
    created_at: string | null;
};

type Props = {
    accounts: AccountOption[];
    campaigns: CampaignItem[];
};

export default function CampaignsCreate({ accounts, campaigns }: Props) {
    return (
        <>
            <Head title="Cross-Platform Campaigns" />
            <div className="flex flex-col gap-6 p-4 md:p-6">
                <Heading
                    title="Cross-Platform Campaigns"
                    description="Turn one core brief into platform-native drafts across Threads, X, LinkedIn, Instagram, and Facebook in a unified Telegram bundle."
                />

                <Card>
                    <CardHeader>
                        <CardTitle>Create Campaign Bundle</CardTitle>
                        <CardDescription>
                            Select target accounts; Posty adapts tone, format,
                            and character limits automatically.
                        </CardDescription>
                    </CardHeader>
                    <CardContent>
                        <Form
                            {...storeCampaign.form()}
                            resetOnSuccess
                            className="space-y-4"
                        >
                            {({ errors, processing }) => (
                                <>
                                    <div className="space-y-1">
                                        <Label htmlFor="title">
                                            Campaign Title
                                        </Label>
                                        <Input
                                            id="title"
                                            name="title"
                                            placeholder="Product Launch Announcement"
                                        />
                                        <InputError message={errors.title} />
                                    </div>

                                    <div className="space-y-1">
                                        <Label htmlFor="core_brief">
                                            Core Brief
                                        </Label>
                                        <textarea
                                            id="core_brief"
                                            name="core_brief"
                                            rows={4}
                                            className="w-full rounded-md border bg-background px-3 py-2 text-sm"
                                            placeholder="Share the core idea, stats, or announcement..."
                                        />
                                        <InputError
                                            message={errors.core_brief}
                                        />
                                    </div>

                                    <div className="space-y-1">
                                        <Label htmlFor="source_url">
                                            Source URL (Optional, placed in
                                            first reply)
                                        </Label>
                                        <Input
                                            id="source_url"
                                            name="source_url"
                                            placeholder="https://example.com/blog/launch"
                                        />
                                        <InputError
                                            message={errors.source_url}
                                        />
                                    </div>

                                    <div className="space-y-2">
                                        <Label>Target Accounts</Label>
                                        <div className="grid gap-2 md:grid-cols-2">
                                            {accounts.map((acc) => (
                                                <label
                                                    key={acc.id}
                                                    className="flex items-center justify-between rounded-md border p-3 text-sm"
                                                >
                                                    <span className="flex items-center gap-2">
                                                        <input
                                                            type="checkbox"
                                                            name="social_account_ids[]"
                                                            value={acc.id}
                                                        />
                                                        <span>
                                                            @{acc.handle} (
                                                            {acc.platform_label}
                                                            )
                                                        </span>
                                                    </span>
                                                    <Badge variant="outline">
                                                        max {acc.max_characters}{' '}
                                                        chars
                                                    </Badge>
                                                </label>
                                            ))}
                                        </div>
                                        <InputError
                                            message={errors.social_account_ids}
                                        />
                                    </div>

                                    <Button
                                        type="submit"
                                        disabled={
                                            processing || accounts.length === 0
                                        }
                                    >
                                        <Rocket className="mr-2 h-4 w-4" />
                                        Generate & Send Bundle
                                    </Button>
                                </>
                            )}
                        </Form>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle>Recent Campaigns</CardTitle>
                    </CardHeader>
                    <CardContent className="space-y-3">
                        {campaigns.length === 0 ? (
                            <p className="text-sm text-muted-foreground">
                                No campaigns created yet.
                            </p>
                        ) : (
                            campaigns.map((campaign) => (
                                <div
                                    key={campaign.id}
                                    className="flex items-center justify-between rounded-md border p-3 text-sm"
                                >
                                    <div>
                                        <div className="font-medium">
                                            {campaign.title}
                                        </div>
                                        <div className="text-xs text-muted-foreground">
                                            {campaign.posts_count} platform
                                            draft(s)
                                        </div>
                                    </div>
                                    <Badge variant="outline">
                                        {campaign.status}
                                    </Badge>
                                </div>
                            ))
                        )}
                    </CardContent>
                </Card>
            </div>
        </>
    );
}

CampaignsCreate.layout = {
    breadcrumbs: [
        {
            title: 'Campaigns',
            href: campaignsCreate(),
        },
    ],
};
