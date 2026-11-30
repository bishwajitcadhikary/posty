<?php

namespace App\Http\Telegram;

use App\Jobs\DraftCommentReplyJob;
use App\Jobs\GenerateAutonomousPostJob;
use App\Jobs\PublishCommentReplyJob;
use App\Jobs\PublishSocialPostJob;
use App\Jobs\SendPostApprovalCardJob;
use App\Models\BrandVoiceExample;
use App\Models\Campaign;
use App\Models\CommentDraft;
use App\Models\PostMetricSnapshot;
use App\Models\SocialAccount;
use App\Models\SocialPost;
use App\Models\TelegramConnection;
use App\Services\Ai\AiBudgetGuard;
use App\Services\Scheduling\SmartScheduleCalculator;
use App\States\CommentDraft\Approved;
use App\States\CommentDraft\Failed;
use App\States\CommentDraft\PendingApproval;
use App\States\CommentDraft\Published;
use App\States\CommentDraft\Publishing;
use App\States\CommentDraft\Rejected;
use App\States\CommentDraft\Superseded;
use App\States\SocialPost\Approved as PostApproved;
use App\States\SocialPost\PendingApproval as PostPendingApproval;
use App\States\SocialPost\Rejected as PostRejected;
use App\States\SocialPost\Scheduled as PostScheduled;
use Carbon\CarbonImmutable;
use DefStudio\Telegraph\Handlers\WebhookHandler;
use DefStudio\Telegraph\Keyboard\Keyboard;
use DefStudio\Telegraph\Models\TelegraphChat;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Stringable;

class PostyWebhookHandler extends WebhookHandler
{
    protected function setupChat(): void
    {
        $text = $this->message?->text() ?? '';

        if ($this->message?->chat() !== null && str_starts_with(trim($text), '/pair ')) {
            $telegramChat = $this->message->chat();
            $this->bot->chats()->firstOrCreate(
                ['chat_id' => $telegramChat->id()],
                ['name' => $telegramChat->title() ?: "Chat #{$telegramChat->id()}"],
            );
        }

        parent::setupChat();
    }

    public function pair(string $code = ''): void
    {
        $trimmedCode = strtoupper(trim($code));

        if ($trimmedCode === '') {
            $this->reply('Usage: /pair <pairing_code>');

            return;
        }

        $connection = TelegramConnection::withoutTenantScope()
            ->where('pairing_code', $trimmedCode)
            ->where('telegraph_bot_id', $this->bot->id)
            ->where('is_active', true)
            ->where('pairing_expires_at', '>', CarbonImmutable::now())
            ->first();

        if ($connection === null) {
            $this->reply('❌ Invalid or expired pairing code.');

            return;
        }

        $senderId = $this->senderTelegramId();

        if ($senderId === null) {
            $this->reply('❌ Unable to identify sender.');

            return;
        }

        /** @var TelegraphChat $chat */
        $chat = $this->chat;

        $allowed = array_values(array_unique(array_merge(
            array_map('intval', $connection->authorized_telegram_user_ids ?? []),
            [$senderId],
        )));

        $connection->update([
            'telegraph_chat_id' => $chat->id,
            'authorized_telegram_user_ids' => $allowed,
            'pairing_code' => null,
            'pairing_expires_at' => null,
        ]);

        activity('telegram')
            ->performedOn($connection)
            ->withProperties(['telegram_user_id' => $senderId, 'telegraph_chat_id' => $chat->id])
            ->log('Paired Telegram chat with Posty connection');

        $targetLabel = $connection->socialAccount !== null
            ? "@{$connection->socialAccount->handle} ({$connection->socialAccount->platform->label()})"
            : 'your workspace';

        $this->chat->html("✅ Paired this chat with <b>{$targetLabel}</b>. Authorized user ID: <code>{$senderId}</code>.")->send();
    }

    public function pause(string $target = 'all'): void
    {
        $connections = $this->authorizedConnections();
        if ($connections === null) {
            return;
        }

        $accounts = $this->resolveTargetAccounts($connections, $target);
        $now = CarbonImmutable::now();

        foreach ($accounts as $account) {
            $account->update(['is_paused' => true, 'paused_at' => $now]);

            activity('telegram')
                ->performedOn($account)
                ->withProperties(['telegram_user_id' => $this->senderTelegramId()])
                ->log('Paused social account via Telegram command');
        }

        $this->chat->html('⏸️ Paused <b>'.$accounts->count().'</b> account(s).')->send();
    }

    public function resume(string $target = 'all'): void
    {
        $connections = $this->authorizedConnections();
        if ($connections === null) {
            return;
        }

        $accounts = $this->resolveTargetAccounts($connections, $target);

        foreach ($accounts as $account) {
            $account->update(['is_paused' => false, 'paused_at' => null]);

            activity('telegram')
                ->performedOn($account)
                ->withProperties(['telegram_user_id' => $this->senderTelegramId()])
                ->log('Resumed social account via Telegram command');
        }

        $this->chat->html('▶️ Resumed <b>'.$accounts->count().'</b> account(s).')->send();
    }

    public function status(): void
    {
        $connections = $this->authorizedConnections();
        if ($connections === null) {
            return;
        }

        $accounts = $this->resolveTargetAccounts($connections, 'all');
        $budgetGuard = app(AiBudgetGuard::class);

        if ($accounts->isEmpty()) {
            $this->chat->html('No social accounts connected yet.')->send();

            return;
        }

        $lines = $accounts->map(function (SocialAccount $account) use ($budgetGuard): string {
            $state = $account->is_paused ? '⏸️ Paused' : ($account->needs_reauth ? '⚠️ Needs Reauth' : '🟢 Active');
            $spent = $budgetGuard->monthlySpend($account);
            $cap = $account->settings->ai_monthly_spend_cap_usd;

            return sprintf(
                '• <b>@%s</b> (%s): %s | AI: $%.4f/$%.2f',
                $account->handle,
                $account->platform->label(),
                $state,
                $spent,
                $cap,
            );
        })->implode("\n");

        $this->chat->html("<b>Posty Account Status</b>\n\n{$lines}")->send();
    }

    public function stats(string $target = 'all'): void
    {
        $connections = $this->authorizedConnections();
        if ($connections === null) {
            return;
        }

        $accounts = $this->resolveTargetAccounts($connections, $target);
        if ($accounts->isEmpty()) {
            $this->chat->html('No matching social accounts found.')->send();

            return;
        }

        $budgetGuard = app(AiBudgetGuard::class);
        $since = CarbonImmutable::now()->subDays(7);

        $blocks = $accounts->map(function (SocialAccount $account) use ($budgetGuard, $since): string {
            $postIds = SocialPost::query()
                ->where('social_account_id', $account->id)
                ->whereNotNull('published_at')
                ->where('published_at', '>=', $since)
                ->pluck('id');

            $impressions = 0;
            $engagements = 0;
            $linkClicks = 0;

            foreach ($postIds as $postId) {
                $latest = PostMetricSnapshot::query()
                    ->where('social_post_id', $postId)
                    ->latest('captured_at')
                    ->first();

                if ($latest !== null) {
                    $impressions += $latest->impressions;
                    $engagements += $latest->likes + $latest->replies + $latest->reposts;
                    $linkClicks += $latest->link_clicks;
                }
            }

            $approvedCount = CommentDraft::query()
                ->whereHas('socialComment', fn ($q) => $q->where('social_account_id', $account->id))
                ->where('created_at', '>=', $since)
                ->whereIn('state', [Approved::$name, Published::$name])
                ->count();

            $rejectedCount = CommentDraft::query()
                ->whereHas('socialComment', fn ($q) => $q->where('social_account_id', $account->id))
                ->where('created_at', '>=', $since)
                ->where('state', Rejected::$name)
                ->count();

            $totalDecided = $approvedCount + $rejectedCount;
            $approvalRate = $totalDecided > 0 ? round(($approvedCount / $totalDecided) * 100, 1) : 100.0;

            $spent = $budgetGuard->monthlySpend($account);
            $cap = $account->settings->ai_monthly_spend_cap_usd;

            return sprintf(
                "<b>@%s</b> (%s)\n• 7d Posts: %d | Impressions: %s | Engagements: %s | Clicks: %s\n• Reply Approval Rate: %.1f%% | AI Spend: \$%.4f/\$%.2f",
                e($account->handle),
                e($account->platform->label()),
                $postIds->count(),
                number_format($impressions),
                number_format($engagements),
                number_format($linkClicks),
                $approvalRate,
                $spent,
                $cap,
            );
        })->implode("\n\n");

        $this->chat->html("📈 <b>Posty 7-Day Stats</b>\n\n{$blocks}")->send();
    }

    public function cancel(): void
    {
        $connections = $this->authorizedConnections();
        if ($connections === null) {
            return;
        }

        $accountIds = $this->resolveTargetAccounts($connections, 'all')->pluck('id')->all();

        if ($accountIds !== []) {
            CommentDraft::withoutTenantScope()
                ->whereIn('social_account_id', $accountIds)
                ->where('awaiting_edit_reply', true)
                ->update(['awaiting_edit_reply' => false]);

            SocialPost::withoutTenantScope()
                ->whereIn('social_account_id', $accountIds)
                ->where('awaiting_edit_reply', true)
                ->update(['awaiting_edit_reply' => false]);
        }

        $this->chat->html('Cancelled.')->send();
    }

    public function approve_reply(): void
    {
        $draft = $this->authorizedDraft($this->callbackParamInt('id'));
        if ($draft === null) {
            return;
        }

        $senderId = $this->senderTelegramId();

        Cache::lock("tg:action:reply:{$draft->id}", 15)->block(5, function () use ($draft, $senderId): void {
            $approved = DB::transaction(function () use ($draft, $senderId): bool {
                $locked = CommentDraft::withoutTenantScope()->lockForUpdate()->find($draft->id);

                if ($locked === null || ! $locked->state->equals(PendingApproval::class)) {
                    return false;
                }

                $locked->final_text = $locked->draft_text;
                $locked->decision = 'approved';
                $locked->decided_by_telegram_user_id = $senderId;
                $locked->decided_at = CarbonImmutable::now();
                $locked->awaiting_edit_reply = false;
                $locked->state->transitionTo(Approved::class);
                $locked->save();

                return true;
            });

            if (! $approved) {
                $this->reply('Already processed.');

                return;
            }

            $this->replaceKeyboard(Keyboard::make());
            $this->reply('Approved! Publishing reply...');

            PublishCommentReplyJob::dispatch($draft->id, $draft->user_id);
        });
    }

    public function edit_reply(): void
    {
        $draft = $this->authorizedDraft($this->callbackParamInt('id'));
        if ($draft === null) {
            return;
        }

        if (! $draft->state->equals(PendingApproval::class)) {
            $this->reply('This draft is no longer pending.');

            return;
        }

        $response = $this->chat
            ->html("✏️ Reply to this message with your exact reply text for <b>@{$draft->socialComment->commenter->handle}</b> (or send /cancel):")
            ->forceReply('Type your exact reply...', selective: true)
            ->send();

        $draft->update([
            'awaiting_edit_reply' => true,
            'edit_prompt_message_id' => $response->telegraphMessageId(),
        ]);

        $this->reply('Send your reply text now.');
    }

    public function reject_reply(): void
    {
        $draft = $this->authorizedDraft($this->callbackParamInt('id'));
        if ($draft === null) {
            return;
        }

        $senderId = $this->senderTelegramId();

        Cache::lock("tg:action:reply:{$draft->id}", 15)->block(5, function () use ($draft, $senderId): void {
            $rejected = DB::transaction(function () use ($draft, $senderId): bool {
                $locked = CommentDraft::withoutTenantScope()
                    ->with('socialComment')
                    ->lockForUpdate()
                    ->find($draft->id);

                if ($locked === null || ! $locked->state->equals(PendingApproval::class)) {
                    return false;
                }

                $locked->decision = 'rejected';
                $locked->decided_by_telegram_user_id = $senderId;
                $locked->decided_at = CarbonImmutable::now();
                $locked->awaiting_edit_reply = false;
                $locked->state->transitionTo(Rejected::class);
                $locked->save();

                BrandVoiceExample::withoutTenantScope()->create([
                    'user_id' => $locked->user_id,
                    'social_account_id' => $locked->social_account_id,
                    'example_type' => 'reply_rejected',
                    'context_snippet' => $locked->socialComment->body,
                    'original_draft' => $locked->draft_text,
                    'final_text' => null,
                ]);

                return true;
            });

            if (! $rejected) {
                $this->reply('Already processed.');

                return;
            }

            $this->replaceKeyboard(Keyboard::make());
            $this->reply('Draft rejected. Nothing published.');
        });
    }

    public function regen_reply(): void
    {
        $draft = $this->authorizedDraft($this->callbackParamInt('id'));
        if ($draft === null) {
            return;
        }

        $tone = $this->callbackParamString('tone', 'default');

        Cache::lock("tg:action:reply:{$draft->id}", 15)->block(5, function () use ($draft, $tone): void {
            $superseded = DB::transaction(function () use ($draft): bool {
                $locked = CommentDraft::withoutTenantScope()->lockForUpdate()->find($draft->id);

                if ($locked === null || ! $locked->state->equals(PendingApproval::class)) {
                    return false;
                }

                $locked->awaiting_edit_reply = false;
                $locked->state->transitionTo(Superseded::class);
                $locked->save();

                return true;
            });

            if (! $superseded) {
                $this->reply('Already processed.');

                return;
            }

            $this->replaceKeyboard(Keyboard::make());
            $this->reply("Regenerating ({$tone})...");

            DraftCommentReplyJob::dispatch(
                $draft->social_comment_id,
                $draft->user_id,
                $tone,
                $draft->version + 1,
            );
        });
    }

    public function retry_reply(): void
    {
        $draft = $this->authorizedDraft($this->callbackParamInt('id'));
        if ($draft === null) {
            return;
        }

        Cache::lock("tg:action:reply:{$draft->id}", 15)->block(5, function () use ($draft): void {
            $retried = DB::transaction(function () use ($draft): bool {
                $locked = CommentDraft::withoutTenantScope()->lockForUpdate()->find($draft->id);

                if ($locked === null || ! $locked->state->equals(Failed::class)) {
                    return false;
                }

                $locked->state->transitionTo(Publishing::class);
                $locked->save();

                return true;
            });

            if (! $retried) {
                $this->reply('Cannot retry.');

                return;
            }

            $this->replaceKeyboard(Keyboard::make());
            $this->reply('Retrying publish...');

            PublishCommentReplyJob::dispatch($draft->id, $draft->user_id);
        });
    }

    public function publish_post(): void
    {
        $post = $this->authorizedPost($this->callbackParamInt('id'));
        if ($post === null) {
            return;
        }

        Cache::lock("tg:action:post:{$post->id}", 15)->block(5, function () use ($post): void {
            $approved = DB::transaction(function () use ($post): bool {
                $locked = SocialPost::withoutTenantScope()->lockForUpdate()->find($post->id);

                if ($locked === null || ! $locked->state->equals(PostPendingApproval::class)) {
                    return false;
                }

                $locked->awaiting_edit_reply = false;
                $locked->state->transitionTo(PostApproved::class);
                $locked->save();

                return true;
            });

            if (! $approved) {
                $this->reply('Already processed.');

                return;
            }

            $this->replaceKeyboard(Keyboard::make());
            $this->reply('Publishing post now...');

            PublishSocialPostJob::dispatch($post->id, $post->user_id);
        });
    }

    public function schedule_post(): void
    {
        $post = $this->authorizedPost($this->callbackParamInt('id'));
        if ($post === null) {
            return;
        }

        Cache::lock("tg:action:post:{$post->id}", 15)->block(5, function () use ($post): void {
            $slot = app(SmartScheduleCalculator::class)->nextSlot($post->socialAccount);

            $scheduled = DB::transaction(function () use ($post, $slot): bool {
                $locked = SocialPost::withoutTenantScope()->lockForUpdate()->find($post->id);

                if ($locked === null || ! $locked->state->equals(PostPendingApproval::class)) {
                    return false;
                }

                $locked->scheduled_for = $slot;
                $locked->awaiting_edit_reply = false;
                $locked->state->transitionTo(PostScheduled::class);
                $locked->save();

                return true;
            });

            if (! $scheduled) {
                $this->reply('Already processed.');

                return;
            }

            $localTime = $slot->setTimezone($post->socialAccount->settings->timezone)->format('M j, g:i A T');
            $this->replaceKeyboard(Keyboard::make());
            $this->reply("Scheduled for {$localTime}.");
        });
    }

    public function edit_post(): void
    {
        $post = $this->authorizedPost($this->callbackParamInt('id'));
        if ($post === null) {
            return;
        }

        if (! $post->state->equals(PostPendingApproval::class)) {
            $this->reply('This post is no longer pending.');

            return;
        }

        $response = $this->chat
            ->html("✏️ Reply to this message with your updated post text for <b>@{$post->socialAccount->handle}</b> (or send /cancel):")
            ->forceReply('Type your edited post...', selective: true)
            ->send();

        $post->update([
            'awaiting_edit_reply' => true,
            'edit_prompt_message_id' => $response->telegraphMessageId(),
        ]);

        $this->reply('Send your edited post text now.');
    }

    public function reject_post(): void
    {
        $post = $this->authorizedPost($this->callbackParamInt('id'));
        if ($post === null) {
            return;
        }

        Cache::lock("tg:action:post:{$post->id}", 15)->block(5, function () use ($post): void {
            $rejected = DB::transaction(function () use ($post): bool {
                $locked = SocialPost::withoutTenantScope()->lockForUpdate()->find($post->id);

                if ($locked === null || ! $locked->state->equals(PostPendingApproval::class)) {
                    return false;
                }

                $locked->awaiting_edit_reply = false;
                $locked->state->transitionTo(PostRejected::class);
                $locked->save();

                BrandVoiceExample::withoutTenantScope()->create([
                    'user_id' => $locked->user_id,
                    'social_account_id' => $locked->social_account_id,
                    'example_type' => 'post_rejected',
                    'context_snippet' => $locked->pillar_format !== null ? $locked->pillar_format->value : 'autonomous',
                    'original_draft' => $locked->body,
                    'final_text' => null,
                ]);

                return true;
            });

            if (! $rejected) {
                $this->reply('Already processed.');

                return;
            }

            $this->replaceKeyboard(Keyboard::make());
            $this->reply('Post rejected. Nothing published.');
        });
    }

    public function regen_post(): void
    {
        $post = $this->authorizedPost($this->callbackParamInt('id'));
        if ($post === null) {
            return;
        }

        Cache::lock("tg:action:post:{$post->id}", 15)->block(5, function () use ($post): void {
            $rejected = DB::transaction(function () use ($post): bool {
                $locked = SocialPost::withoutTenantScope()->lockForUpdate()->find($post->id);

                if ($locked === null || ! $locked->state->equals(PostPendingApproval::class)) {
                    return false;
                }

                $locked->awaiting_edit_reply = false;
                $locked->state->transitionTo(PostRejected::class);
                $locked->save();

                return true;
            });

            if (! $rejected) {
                $this->reply('Already processed.');

                return;
            }

            $this->replaceKeyboard(Keyboard::make());
            $this->reply('Regenerating fresh post...');

            GenerateAutonomousPostJob::dispatch(
                $post->social_account_id,
                $post->user_id,
                $post->source_topic_id,
            );
        });
    }

    public function approve_bundle(): void
    {
        $campaign = $this->authorizedCampaign($this->callbackParamInt('id'));
        if ($campaign === null) {
            return;
        }

        Cache::lock("tg:action:campaign:{$campaign->id}", 15)->block(5, function () use ($campaign): void {
            $postsToPublish = DB::transaction(function () use ($campaign): array {
                $posts = SocialPost::withoutTenantScope()
                    ->where('campaign_id', $campaign->id)
                    ->whereState('state', PostPendingApproval::class)
                    ->lockForUpdate()
                    ->get();

                $ids = [];
                foreach ($posts as $post) {
                    $post->state->transitionTo(PostApproved::class);
                    $post->save();
                    $ids[] = [$post->id, $post->user_id];
                }

                $campaign->update(['status' => 'approved']);

                return $ids;
            });

            $this->replaceKeyboard(Keyboard::make());
            $this->reply('Approved all posts in campaign! Publishing...');

            foreach ($postsToPublish as [$postId, $userId]) {
                PublishSocialPostJob::dispatch($postId, $userId);
            }
        });
    }

    public function schedule_bundle(): void
    {
        $campaign = $this->authorizedCampaign($this->callbackParamInt('id'));
        if ($campaign === null) {
            return;
        }

        Cache::lock("tg:action:campaign:{$campaign->id}", 15)->block(5, function () use ($campaign): void {
            $scheduler = app(SmartScheduleCalculator::class);

            DB::transaction(function () use ($campaign, $scheduler): void {
                $posts = SocialPost::withoutTenantScope()
                    ->with('socialAccount')
                    ->where('campaign_id', $campaign->id)
                    ->whereState('state', PostPendingApproval::class)
                    ->lockForUpdate()
                    ->get();

                foreach ($posts as $post) {
                    $post->scheduled_for = $scheduler->nextSlot($post->socialAccount);
                    $post->state->transitionTo(PostScheduled::class);
                    $post->save();
                }

                $campaign->update(['status' => 'scheduled']);
            });

            $this->replaceKeyboard(Keyboard::make());
            $this->reply('Scheduled all campaign posts.');
        });
    }

    public function review_bundle(): void
    {
        $campaign = $this->authorizedCampaign($this->callbackParamInt('id'));
        if ($campaign === null) {
            return;
        }

        $posts = SocialPost::withoutTenantScope()
            ->where('campaign_id', $campaign->id)
            ->whereState('state', PostPendingApproval::class)
            ->get();

        $this->replaceKeyboard(Keyboard::make());
        $this->reply('Sending individual approval cards...');

        foreach ($posts as $post) {
            SendPostApprovalCardJob::dispatch($post->id, $post->user_id);
        }
    }

    public function reject_bundle(): void
    {
        $campaign = $this->authorizedCampaign($this->callbackParamInt('id'));
        if ($campaign === null) {
            return;
        }

        Cache::lock("tg:action:campaign:{$campaign->id}", 15)->block(5, function () use ($campaign): void {
            DB::transaction(function () use ($campaign): void {
                $posts = SocialPost::withoutTenantScope()
                    ->where('campaign_id', $campaign->id)
                    ->whereState('state', PostPendingApproval::class)
                    ->lockForUpdate()
                    ->get();

                foreach ($posts as $post) {
                    $post->state->transitionTo(PostRejected::class);
                    $post->save();
                }

                $campaign->update(['status' => 'rejected']);
            });

            $this->replaceKeyboard(Keyboard::make());
            $this->reply('Campaign rejected. Nothing published.');
        });
    }

    protected function handleChatMessage(Stringable $text): void
    {
        $connections = $this->authorizedConnections();
        if ($connections === null) {
            return;
        }

        $replyToId = $this->message?->replyToMessage()?->id();
        $accountIds = $this->resolveTargetAccounts($connections, 'all')->pluck('id')->all();

        if ($accountIds === []) {
            return;
        }

        $draft = null;

        if ($replyToId !== null) {
            $draft = CommentDraft::withoutTenantScope()
                ->whereIn('social_account_id', $accountIds)
                ->whereState('state', PendingApproval::class)
                ->where(function ($query) use ($replyToId): void {
                    $query->where('edit_prompt_message_id', $replyToId)
                        ->orWhere('telegram_message_id', $replyToId);
                })
                ->first();
        }

        if ($draft === null && $this->message?->chat()?->type() === 'private') {
            $candidates = CommentDraft::withoutTenantScope()
                ->whereIn('social_account_id', $accountIds)
                ->whereState('state', PendingApproval::class)
                ->where('awaiting_edit_reply', true)
                ->where('updated_at', '>=', CarbonImmutable::now()->subMinutes(15))
                ->get();

            if ($candidates->count() === 1) {
                $draft = $candidates->first();
            }
        }

        if ($draft === null) {
            $this->handlePendingPostEdit($accountIds, trim((string) $text), $replyToId);

            return;
        }

        $senderId = $this->senderTelegramId();
        $editedText = trim((string) $text);

        if ($editedText === '') {
            return;
        }

        Cache::lock("tg:action:reply:{$draft->id}", 15)->block(5, function () use ($draft, $editedText, $senderId): void {
            $updated = DB::transaction(function () use ($draft, $editedText, $senderId): bool {
                $locked = CommentDraft::withoutTenantScope()->lockForUpdate()->find($draft->id);

                if ($locked === null || ! $locked->state->equals(PendingApproval::class)) {
                    return false;
                }

                $locked->final_text = $editedText;
                $locked->decision = 'edited';
                $locked->decided_by_telegram_user_id = $senderId;
                $locked->decided_at = CarbonImmutable::now();
                $locked->awaiting_edit_reply = false;
                $locked->state->transitionTo(Approved::class);
                $locked->save();

                return true;
            });

            if ($updated) {
                $this->chat->html('✏️ Edit received. Publishing your exact reply...')->send();
                PublishCommentReplyJob::dispatch($draft->id, $draft->user_id);
            }
        });
    }

    private function authorizedCampaign(int $campaignId): ?Campaign
    {
        $connections = $this->authorizedConnections();
        if ($connections === null || $campaignId <= 0) {
            return null;
        }

        $campaign = Campaign::withoutTenantScope()->find($campaignId);

        if ($campaign === null) {
            $this->reply('Campaign not found.');

            return null;
        }

        $userIds = $connections->pluck('user_id')->unique()->all();

        if (! in_array($campaign->user_id, $userIds, true)) {
            $this->reply('Unauthorized for this campaign.');

            return null;
        }

        return $campaign;
    }

    private function authorizedPost(int $postId): ?SocialPost
    {
        $connections = $this->authorizedConnections();
        if ($connections === null || $postId <= 0) {
            return null;
        }

        $post = SocialPost::withoutTenantScope()
            ->with('socialAccount')
            ->find($postId);

        if ($post === null) {
            $this->reply('Post not found.');

            return null;
        }

        $accountIds = $this->resolveTargetAccounts($connections, 'all')->pluck('id')->all();

        if (! in_array($post->social_account_id, $accountIds, true)) {
            $this->reply('Unauthorized for this account.');

            return null;
        }

        return $post;
    }

    /**
     * @param  array<int, int>  $accountIds
     */
    private function handlePendingPostEdit(array $accountIds, string $editedText, ?int $replyToId): void
    {
        if ($editedText === '') {
            return;
        }

        $post = null;

        if ($replyToId !== null) {
            $post = SocialPost::withoutTenantScope()
                ->whereIn('social_account_id', $accountIds)
                ->whereState('state', PostPendingApproval::class)
                ->where(function ($query) use ($replyToId): void {
                    $query->where('edit_prompt_message_id', $replyToId)
                        ->orWhere('telegram_message_id', $replyToId);
                })
                ->first();
        }

        if ($post === null && $this->message?->chat()?->type() === 'private') {
            $candidates = SocialPost::withoutTenantScope()
                ->whereIn('social_account_id', $accountIds)
                ->whereState('state', PostPendingApproval::class)
                ->where('awaiting_edit_reply', true)
                ->where('updated_at', '>=', CarbonImmutable::now()->subMinutes(15))
                ->get();

            if ($candidates->count() === 1) {
                $post = $candidates->first();
            }
        }

        if ($post === null) {
            return;
        }

        $metadata = $post->metadata ?? [];
        $metadata['edited'] = true;

        $post->update([
            'body' => $editedText,
            'awaiting_edit_reply' => false,
            'metadata' => $metadata,
        ]);

        SendPostApprovalCardJob::dispatch($post->id, $post->user_id);
    }

    private function authorizedDraft(int $draftId): ?CommentDraft
    {
        $connections = $this->authorizedConnections();
        if ($connections === null || $draftId <= 0) {
            return null;
        }

        $draft = CommentDraft::withoutTenantScope()
            ->with(['socialAccount', 'socialComment.commenter'])
            ->find($draftId);

        if ($draft === null) {
            $this->reply('Draft not found.');

            return null;
        }

        $accountIds = $this->resolveTargetAccounts($connections, 'all')->pluck('id')->all();

        if (! in_array($draft->social_account_id, $accountIds, true)) {
            $this->reply('Unauthorized for this account.');

            return null;
        }

        return $draft;
    }

    /**
     * @return Collection<int, TelegramConnection>|null
     */
    protected function authorizedConnections(): ?Collection
    {
        $senderId = $this->senderTelegramId();

        if ($senderId === null) {
            return null;
        }

        $connections = TelegramConnection::withoutTenantScope()
            ->with('socialAccount')
            ->where('telegraph_chat_id', $this->chat->id)
            ->where('is_active', true)
            ->get();

        $authorized = $connections->filter(
            fn (TelegramConnection $connection): bool => $connection->isAuthorizedTelegramUser($senderId),
        );

        if ($authorized->isEmpty()) {
            activity('telegram')
                ->withProperties([
                    'telegram_user_id' => $senderId,
                    'telegraph_chat_id' => $this->chat->id,
                ])
                ->log('Rejected unauthorized Telegram sender');

            if ($this->callbackQuery !== null) {
                $this->reply('Unauthorized.');
            }

            return null;
        }

        return $authorized->values();
    }

    /**
     * @param  Collection<int, TelegramConnection>  $connections
     * @return Collection<int, SocialAccount>
     */
    private function resolveTargetAccounts(Collection $connections, string $target): Collection
    {
        $trimmed = ltrim(trim($target), '@');
        $userIds = $connections->pluck('user_id')->unique()->all();
        $scopedAccountIds = $connections->pluck('social_account_id')->filter()->unique()->all();

        $query = SocialAccount::withoutTenantScope()
            ->whereIn('user_id', $userIds)
            ->where('is_active', true);

        if ($scopedAccountIds !== [] && ! $connections->contains(fn (TelegramConnection $c): bool => $c->social_account_id === null)) {
            $query->whereIn('id', $scopedAccountIds);
        }

        if ($trimmed !== '' && strtolower($trimmed) !== 'all') {
            $query->where('handle', $trimmed);
        }

        return $query->get();
    }

    private function senderTelegramId(): ?int
    {
        $id = $this->callbackQuery?->from()->id() ?? $this->message?->from()?->id();

        return $id !== null ? (int) $id : null;
    }

    private function callbackParamInt(string $key): int
    {
        $value = $this->data->get($key);

        return is_scalar($value) ? (int) $value : 0;
    }

    private function callbackParamString(string $key, string $default = ''): string
    {
        $value = $this->data->get($key);

        return is_scalar($value) ? (string) $value : $default;
    }
}
