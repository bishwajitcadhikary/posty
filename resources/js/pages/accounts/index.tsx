import { Head, Link } from '@inertiajs/react';
import {
    AlertTriangle,
    CheckCircle2,
    PauseCircle,
    Plus,
    Settings2,
} from 'lucide-react';
import Heading from '@/components/heading';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import {
    index as accountsIndex,
    show as accountsShow,
} from '@/routes/accounts';
import { redirect as oauthRedirect } from '@/routes/oauth';

type AccountSummary = {
    id: number;
    platform: string;
    platform_label: string;
    handle: string;
    display_name: string;
    avatar_url: string | null;
    account_type: string;
    is_active: boolean;
    is_paused: boolean;
    needs_reauth: boolean;
    token_expires_at: string | null;
    monthly_spend_usd: number;
    monthly_cap_usd: number;
    telegram_paired: boolean;
};

type PlatformOption = {
    value: string;
    label: string;
    capabilities: {
        maxPostCharacters: number;
        supportsRealTimeWebhooks: boolean;
    };
};

type Props = {
    accounts: AccountSummary[];
    platforms: PlatformOption[];
};

export default function AccountsIndex({ accounts, platforms }: Props) {
    return (
        <>
            <Head title="Social Accounts" />
            <div className="flex flex-col gap-6 p-4 md:p-6">
                <Heading
                    title="Social Accounts"
                    description="Connect social profiles via OAuth, manage Telegram approval routing, and tune autonomous runtime rules."
                />

                <Card>
                    <CardHeader>
                        <CardTitle>Connect a New Platform</CardTitle>
                        <CardDescription>
                            Adding an account requires zero code
                            changes—authorize via OAuth and pair a Telegram
                            chat.
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="flex flex-wrap gap-3">
                        {platforms.map((platform) => (
                            <Button
                                key={platform.value}
                                variant="outline"
                                asChild
                            >
                                <a href={oauthRedirect.url(platform.value)}>
                                    <Plus className="mr-2 h-4 w-4" />
                                    Connect {platform.label}
                                </a>
                            </Button>
                        ))}
                    </CardContent>
                </Card>

                {accounts.length === 0 ? (
                    <Card>
                        <CardContent className="py-10 text-center text-sm text-muted-foreground">
                            No social accounts connected yet. Choose a platform
                            above to begin.
                        </CardContent>
                    </Card>
                ) : (
                    <div className="grid gap-4 md:grid-cols-2 lg:grid-cols-3">
                        {accounts.map((account) => (
                            <Card key={account.id}>
                                <CardHeader className="flex flex-row items-start justify-between gap-2">
                                    <div>
                                        <CardTitle className="text-base">
                                            @{account.handle}
                                        </CardTitle>
                                        <CardDescription>
                                            {account.platform_label} ·{' '}
                                            {account.display_name}
                                        </CardDescription>
                                    </div>
                                    <div className="flex flex-wrap gap-1">
                                        {account.needs_reauth ? (
                                            <Badge variant="destructive">
                                                <AlertTriangle className="mr-1 h-3 w-3" />
                                                Reauth Needed
                                            </Badge>
                                        ) : account.is_paused ? (
                                            <Badge variant="secondary">
                                                <PauseCircle className="mr-1 h-3 w-3" />
                                                Paused
                                            </Badge>
                                        ) : (
                                            <Badge variant="default">
                                                <CheckCircle2 className="mr-1 h-3 w-3" />
                                                Active
                                            </Badge>
                                        )}
                                    </div>
                                </CardHeader>
                                <CardContent className="space-y-3 text-sm">
                                    <div className="flex items-center justify-between text-muted-foreground">
                                        <span>Telegram Gate</span>
                                        <span>
                                            {account.telegram_paired
                                                ? 'Paired'
                                                : 'Not paired'}
                                        </span>
                                    </div>
                                    <div className="flex items-center justify-between text-muted-foreground">
                                        <span>Monthly AI Spend</span>
                                        <span>
                                            $
                                            {account.monthly_spend_usd.toFixed(
                                                4,
                                            )}{' '}
                                            / $
                                            {account.monthly_cap_usd.toFixed(2)}
                                        </span>
                                    </div>
                                    <Button
                                        size="sm"
                                        className="w-full"
                                        asChild
                                    >
                                        <Link href={accountsShow(account.id)}>
                                            <Settings2 className="mr-2 h-4 w-4" />
                                            Configure Account
                                        </Link>
                                    </Button>
                                </CardContent>
                            </Card>
                        ))}
                    </div>
                )}
            </div>
        </>
    );
}

AccountsIndex.layout = {
    breadcrumbs: [
        {
            title: 'Social Accounts',
            href: accountsIndex(),
        },
    ],
};
