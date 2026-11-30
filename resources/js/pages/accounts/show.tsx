import { Form, Head } from '@inertiajs/react';
import { Bot, Pause, Play, Send, Trash2 } from 'lucide-react';
import { disconnect as disconnectAccount } from '@/actions/App/Http/Controllers/OAuthConnectionController';
import {
    reanalyzeBrandVoice,
    togglePause,
    updateBrandVoice,
    updateSettings,
} from '@/actions/App/Http/Controllers/SocialAccountController';
import {
    destroy as destroyConnection,
    generatePairingCode,
    registerCustomBot,
} from '@/actions/App/Http/Controllers/TelegramConnectionController';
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
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    index as accountsIndex,
    show as accountsShow,
} from '@/routes/accounts';

type AccountDetail = {
    id: number;
    platform: string;
    platform_label: string;
    handle: string;
    display_name: string;
    is_paused: boolean;
    needs_reauth: boolean;
    monthly_spend_usd: number;
    capabilities: {
        maxPostCharacters: number;
        supportsRealTimeWebhooks: boolean;
    };
    settings: {
        approval_timeout_hours: number;
        ai_monthly_spend_cap_usd: number;
        ai_warning_threshold_percent: number;
        comment_approval_filter: string;
        max_nested_reply_depth: number;
        daily_new_post_limit: number;
        quiet_hours_start: string;
        quiet_hours_end: string;
        timezone: string;
        gap_fill_interval_minutes: number;
        reply_max_sentences: number;
        post_max_characters: number;
        default_language: string;
        match_commenter_language: boolean;
        allow_hashtags_if_unprompted: boolean;
        allow_links_if_unprompted: boolean;
        allow_emojis_if_unprompted: boolean;
        trusted_mode_enabled: boolean;
        trusted_mode_min_confidence: number;
        trusted_mode_daily_cap: number;
        evergreen_recycle_min_age_days: number;
        preferred_ai_provider: string | null;
    };
    brand_voice: {
        tone_summary: string | null;
        preferred_phrases: string[];
        sentence_rhythm: string | null;
        banned_cliches: string[];
        off_limit_topics: string[];
        manual_locked_rules: string[];
        last_analyzed_at: string | null;
    };
};

type TelegramConnectionItem = {
    id: number;
    bot_name: string;
    chat_title: string | null;
    is_paired: boolean;
    pairing_code: string | null;
    authorized_telegram_user_ids: number[];
};

type BotItem = {
    id: number;
    name: string;
    is_system_default: boolean;
};

type Props = {
    account: AccountDetail;
    telegramConnections: TelegramConnectionItem[];
    availableBots: BotItem[];
};

export default function AccountShow({
    account,
    telegramConnections,
    availableBots,
}: Props) {
    const { settings } = account;

    return (
        <>
            <Head title={`@${account.handle}`} />
            <div className="flex flex-col gap-6 p-4 md:p-6">
                <div className="flex flex-wrap items-center justify-between gap-4">
                    <Heading
                        title={`@${account.handle} (${account.platform_label})`}
                        description={`Monthly AI spend: $${account.monthly_spend_usd.toFixed(4)} / $${settings.ai_monthly_spend_cap_usd.toFixed(2)}`}
                    />
                    <div className="flex items-center gap-2">
                        <Badge
                            variant={
                                account.is_paused ? 'secondary' : 'default'
                            }
                        >
                            {account.is_paused ? 'Paused' : 'Active'}
                        </Badge>
                        <Form {...togglePause.form(account.id)}>
                            {({ processing }) => (
                                <Button
                                    type="submit"
                                    variant="outline"
                                    size="sm"
                                    disabled={processing}
                                >
                                    {account.is_paused ? (
                                        <>
                                            <Play className="mr-2 h-4 w-4" />
                                            Resume
                                        </>
                                    ) : (
                                        <>
                                            <Pause className="mr-2 h-4 w-4" />
                                            Pause
                                        </>
                                    )}
                                </Button>
                            )}
                        </Form>
                        <Form {...disconnectAccount.form(account.id)}>
                            {({ processing }) => (
                                <Button
                                    type="submit"
                                    variant="destructive"
                                    size="sm"
                                    disabled={processing}
                                >
                                    <Trash2 className="mr-2 h-4 w-4" />
                                    Disconnect
                                </Button>
                            )}
                        </Form>
                    </div>
                </div>

                <Card>
                    <CardHeader>
                        <CardTitle>
                            Runtime Settings (Zero Hard-Coding)
                        </CardTitle>
                        <CardDescription>
                            Changes apply immediately to subsequent drafting,
                            approval timeouts, and scheduling jobs.
                        </CardDescription>
                    </CardHeader>
                    <CardContent>
                        <Form
                            {...updateSettings.form(account.id)}
                            className="grid gap-4 md:grid-cols-2"
                        >
                            {({ errors, processing, wasSuccessful }) => (
                                <>
                                    <div className="space-y-2">
                                        <Label htmlFor="approval_timeout_hours">
                                            Approval Timeout (hours)
                                        </Label>
                                        <Input
                                            id="approval_timeout_hours"
                                            name="approval_timeout_hours"
                                            type="number"
                                            defaultValue={
                                                settings.approval_timeout_hours
                                            }
                                        />
                                        <InputError
                                            message={
                                                errors.approval_timeout_hours
                                            }
                                        />
                                    </div>

                                    <div className="space-y-2">
                                        <Label htmlFor="ai_monthly_spend_cap_usd">
                                            AI Monthly Cap (USD)
                                        </Label>
                                        <Input
                                            id="ai_monthly_spend_cap_usd"
                                            name="ai_monthly_spend_cap_usd"
                                            type="number"
                                            step="0.01"
                                            defaultValue={
                                                settings.ai_monthly_spend_cap_usd
                                            }
                                        />
                                        <InputError
                                            message={
                                                errors.ai_monthly_spend_cap_usd
                                            }
                                        />
                                    </div>

                                    <div className="space-y-2">
                                        <Label htmlFor="ai_warning_threshold_percent">
                                            AI Warning Threshold (%)
                                        </Label>
                                        <Input
                                            id="ai_warning_threshold_percent"
                                            name="ai_warning_threshold_percent"
                                            type="number"
                                            defaultValue={
                                                settings.ai_warning_threshold_percent
                                            }
                                        />
                                        <InputError
                                            message={
                                                errors.ai_warning_threshold_percent
                                            }
                                        />
                                    </div>

                                    <div className="space-y-2">
                                        <Label htmlFor="daily_new_post_limit">
                                            Daily New Post Limit
                                        </Label>
                                        <Input
                                            id="daily_new_post_limit"
                                            name="daily_new_post_limit"
                                            type="number"
                                            defaultValue={
                                                settings.daily_new_post_limit
                                            }
                                        />
                                        <InputError
                                            message={
                                                errors.daily_new_post_limit
                                            }
                                        />
                                    </div>

                                    <div className="space-y-2">
                                        <Label htmlFor="quiet_hours_start">
                                            Quiet Hours Start
                                        </Label>
                                        <Input
                                            id="quiet_hours_start"
                                            name="quiet_hours_start"
                                            type="time"
                                            defaultValue={
                                                settings.quiet_hours_start
                                            }
                                        />
                                    </div>

                                    <div className="space-y-2">
                                        <Label htmlFor="quiet_hours_end">
                                            Quiet Hours End
                                        </Label>
                                        <Input
                                            id="quiet_hours_end"
                                            name="quiet_hours_end"
                                            type="time"
                                            defaultValue={
                                                settings.quiet_hours_end
                                            }
                                        />
                                    </div>

                                    <div className="space-y-2">
                                        <Label htmlFor="timezone">
                                            Timezone (IANA)
                                        </Label>
                                        <Input
                                            id="timezone"
                                            name="timezone"
                                            defaultValue={settings.timezone}
                                        />
                                    </div>

                                    <div className="space-y-2">
                                        <Label htmlFor="gap_fill_interval_minutes">
                                            Gap-Fill Interval (minutes)
                                        </Label>
                                        <Input
                                            id="gap_fill_interval_minutes"
                                            name="gap_fill_interval_minutes"
                                            type="number"
                                            defaultValue={
                                                settings.gap_fill_interval_minutes
                                            }
                                        />
                                    </div>

                                    <div className="space-y-2">
                                        <Label htmlFor="reply_max_sentences">
                                            Reply Max Sentences
                                        </Label>
                                        <Input
                                            id="reply_max_sentences"
                                            name="reply_max_sentences"
                                            type="number"
                                            defaultValue={
                                                settings.reply_max_sentences
                                            }
                                        />
                                    </div>

                                    <div className="space-y-2">
                                        <Label htmlFor="post_max_characters">
                                            Post Max Characters (Platform max:{' '}
                                            {
                                                account.capabilities
                                                    .maxPostCharacters
                                            }
                                            )
                                        </Label>
                                        <Input
                                            id="post_max_characters"
                                            name="post_max_characters"
                                            type="number"
                                            defaultValue={
                                                settings.post_max_characters
                                            }
                                        />
                                    </div>

                                    <input
                                        type="hidden"
                                        name="comment_approval_filter"
                                        value={settings.comment_approval_filter}
                                    />
                                    <input
                                        type="hidden"
                                        name="max_nested_reply_depth"
                                        value={settings.max_nested_reply_depth}
                                    />
                                    <input
                                        type="hidden"
                                        name="default_language"
                                        value={settings.default_language}
                                    />
                                    <input
                                        type="hidden"
                                        name="trusted_mode_min_confidence"
                                        value={
                                            settings.trusted_mode_min_confidence
                                        }
                                    />
                                    <input
                                        type="hidden"
                                        name="trusted_mode_daily_cap"
                                        value={settings.trusted_mode_daily_cap}
                                    />
                                    <input
                                        type="hidden"
                                        name="evergreen_recycle_min_age_days"
                                        value={
                                            settings.evergreen_recycle_min_age_days
                                        }
                                    />

                                    <div className="flex items-center gap-2 md:col-span-2">
                                        <Checkbox
                                            id="match_commenter_language"
                                            name="match_commenter_language"
                                            value="1"
                                            defaultChecked={
                                                settings.match_commenter_language
                                            }
                                        />
                                        <Label htmlFor="match_commenter_language">
                                            Automatically match commenter
                                            language
                                        </Label>
                                    </div>

                                    <div className="flex items-center gap-3 md:col-span-2">
                                        <Button
                                            type="submit"
                                            disabled={processing}
                                        >
                                            {processing
                                                ? 'Saving...'
                                                : 'Save Settings'}
                                        </Button>
                                        {wasSuccessful && (
                                            <span className="text-sm text-green-600">
                                                Settings saved.
                                            </span>
                                        )}
                                    </div>
                                </>
                            )}
                        </Form>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader className="flex flex-row items-center justify-between">
                        <div>
                            <CardTitle>Living Brand Voice Profile</CardTitle>
                            <CardDescription>
                                Self-learned from your Edit and Reject patterns;
                                manual locked rules are never overwritten.
                            </CardDescription>
                        </div>
                        <Form {...reanalyzeBrandVoice.form(account.id)}>
                            {({ processing }) => (
                                <Button
                                    type="submit"
                                    variant="outline"
                                    size="sm"
                                    disabled={processing}
                                >
                                    Re-analyze Voice Now
                                </Button>
                            )}
                        </Form>
                    </CardHeader>
                    <CardContent>
                        <Form
                            {...updateBrandVoice.form(account.id)}
                            className="grid gap-4 md:grid-cols-2"
                        >
                            {({ processing, wasSuccessful }) => (
                                <>
                                    <div className="space-y-2 md:col-span-2">
                                        <Label htmlFor="tone_summary">
                                            Tone Summary
                                        </Label>
                                        <Input
                                            id="tone_summary"
                                            name="tone_summary"
                                            defaultValue={
                                                account.brand_voice
                                                    .tone_summary ?? ''
                                            }
                                        />
                                    </div>
                                    <div className="space-y-2">
                                        <Label htmlFor="preferred_phrases">
                                            Preferred Phrases (comma-separated)
                                        </Label>
                                        <Input
                                            id="preferred_phrases"
                                            name="preferred_phrases"
                                            defaultValue={account.brand_voice.preferred_phrases.join(
                                                ', ',
                                            )}
                                        />
                                    </div>
                                    <div className="space-y-2">
                                        <Label htmlFor="banned_cliches">
                                            Banned Cliches (comma-separated)
                                        </Label>
                                        <Input
                                            id="banned_cliches"
                                            name="banned_cliches"
                                            defaultValue={account.brand_voice.banned_cliches.join(
                                                ', ',
                                            )}
                                        />
                                    </div>
                                    <div className="space-y-2">
                                        <Label htmlFor="off_limit_topics">
                                            Off-Limit Topics (comma-separated)
                                        </Label>
                                        <Input
                                            id="off_limit_topics"
                                            name="off_limit_topics"
                                            defaultValue={account.brand_voice.off_limit_topics.join(
                                                ', ',
                                            )}
                                        />
                                    </div>
                                    <div className="space-y-2">
                                        <Label htmlFor="manual_locked_rules">
                                            Manual Locked Rules
                                            (comma-separated)
                                        </Label>
                                        <Input
                                            id="manual_locked_rules"
                                            name="manual_locked_rules"
                                            defaultValue={account.brand_voice.manual_locked_rules.join(
                                                ', ',
                                            )}
                                        />
                                    </div>
                                    <div className="flex items-center gap-3 md:col-span-2">
                                        <Button
                                            type="submit"
                                            size="sm"
                                            disabled={processing}
                                        >
                                            Save Brand Voice
                                        </Button>
                                        {wasSuccessful && (
                                            <span className="text-sm text-green-600">
                                                Brand voice saved.
                                            </span>
                                        )}
                                    </div>
                                </>
                            )}
                        </Form>
                    </CardContent>
                </Card>

                <div className="grid gap-6 md:grid-cols-2">
                    <Card>
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2">
                                <Send className="h-4 w-4" />
                                Telegram Approval Pairing
                            </CardTitle>
                            <CardDescription>
                                Generate a pairing code and send{' '}
                                <code>/pair CODE</code> in your target Telegram
                                chat or group.
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="space-y-4">
                            <Form
                                {...generatePairingCode.form(account.id)}
                                className="flex flex-wrap items-end gap-3"
                            >
                                {({ processing }) => (
                                    <>
                                        {availableBots.length > 0 && (
                                            <div className="space-y-1">
                                                <Label htmlFor="telegraph_bot_id">
                                                    Bot
                                                </Label>
                                                <select
                                                    id="telegraph_bot_id"
                                                    name="telegraph_bot_id"
                                                    className="h-9 rounded-md border bg-background px-3 text-sm"
                                                >
                                                    {availableBots.map(
                                                        (bot) => (
                                                            <option
                                                                key={bot.id}
                                                                value={bot.id}
                                                            >
                                                                {bot.name}{' '}
                                                                {bot.is_system_default
                                                                    ? '(Shared)'
                                                                    : '(Custom)'}
                                                            </option>
                                                        ),
                                                    )}
                                                </select>
                                            </div>
                                        )}
                                        <Button
                                            type="submit"
                                            size="sm"
                                            disabled={processing}
                                        >
                                            Generate Pairing Code
                                        </Button>
                                    </>
                                )}
                            </Form>

                            <div className="space-y-2">
                                {telegramConnections.map((conn) => (
                                    <div
                                        key={conn.id}
                                        className="flex items-center justify-between rounded-md border p-3 text-sm"
                                    >
                                        <div>
                                            <div className="font-medium">
                                                {conn.bot_name} ·{' '}
                                                {conn.is_paired
                                                    ? (conn.chat_title ??
                                                      'Paired Chat')
                                                    : 'Awaiting /pair'}
                                            </div>
                                            {conn.pairing_code && (
                                                <div className="text-xs text-muted-foreground">
                                                    Send{' '}
                                                    <code>
                                                        /pair{' '}
                                                        {conn.pairing_code}
                                                    </code>{' '}
                                                    in Telegram
                                                </div>
                                            )}
                                            {conn.authorized_telegram_user_ids
                                                .length > 0 && (
                                                <div className="text-xs text-muted-foreground">
                                                    Approvers:{' '}
                                                    {conn.authorized_telegram_user_ids.join(
                                                        ', ',
                                                    )}
                                                </div>
                                            )}
                                        </div>
                                        <Form
                                            {...destroyConnection.form(conn.id)}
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
                                ))}
                            </div>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2">
                                <Bot className="h-4 w-4" />
                                Optional BYO Telegram Bot
                            </CardTitle>
                            <CardDescription>
                                Register your own BotFather token; Posty
                                encrypts the token and binds a secret-verified
                                webhook.
                            </CardDescription>
                        </CardHeader>
                        <CardContent>
                            <Form
                                {...registerCustomBot.form()}
                                resetOnSuccess
                                className="space-y-3"
                            >
                                {({ errors, processing }) => (
                                    <>
                                        <div className="space-y-1">
                                            <Label htmlFor="bot_name">
                                                Bot Label
                                            </Label>
                                            <Input
                                                id="bot_name"
                                                name="name"
                                                placeholder="MyBrandBot"
                                            />
                                            <InputError message={errors.name} />
                                        </div>
                                        <div className="space-y-1">
                                            <Label htmlFor="bot_token">
                                                BotFather Token
                                            </Label>
                                            <Input
                                                id="bot_token"
                                                name="token"
                                                type="password"
                                                placeholder="123456:ABC..."
                                            />
                                            <InputError
                                                message={errors.token}
                                            />
                                        </div>
                                        <Button
                                            type="submit"
                                            size="sm"
                                            disabled={processing}
                                        >
                                            Register Bot
                                        </Button>
                                    </>
                                )}
                            </Form>
                        </CardContent>
                    </Card>
                </div>
            </div>
        </>
    );
}

AccountShow.layout = {
    breadcrumbs: [
        {
            title: 'Social Accounts',
            href: accountsIndex(),
        },
        {
            title: 'Account Details',
            href: accountsShow(1),
        },
    ],
};
