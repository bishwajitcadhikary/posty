<?php

namespace App\Jobs;

use App\Jobs\Middleware\HydrateTenantContext;
use App\Models\Campaign;
use App\Models\SocialPost;
use App\Models\TelegramConnection;
use DefStudio\Telegraph\Facades\Telegraph;
use DefStudio\Telegraph\Keyboard\Button;
use DefStudio\Telegraph\Keyboard\Keyboard;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class SendCampaignApprovalBundleJob implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly int $campaignId,
        public readonly int $userId,
    ) {
        $this->onQueue('telegram');
    }

    /**
     * @return array<int, object>
     */
    public function middleware(): array
    {
        return [new HydrateTenantContext];
    }

    public function handle(): void
    {
        $campaign = Campaign::query()->with('posts.socialAccount')->find($this->campaignId);

        if ($campaign === null || $campaign->posts->isEmpty()) {
            return;
        }

        $connection = TelegramConnection::withoutTenantScope()
            ->with(['bot', 'chat'])
            ->where('user_id', $campaign->user_id)
            ->where('is_active', true)
            ->whereNotNull('telegraph_chat_id')
            ->orderByRaw('CASE WHEN social_account_id IS NULL THEN 0 ELSE 1 END')
            ->first();

        if ($connection === null || $connection->chat === null || $connection->bot === null) {
            return;
        }

        $summaries = $campaign->posts->map(fn (SocialPost $post): string => sprintf(
            "• <b>@%s (%s):</b>\n<blockquote>%s</blockquote>",
            $post->socialAccount->handle,
            $post->socialAccount->platform->label(),
            e(str($post->body)->limit(240)->toString()),
        ))->implode("\n\n");

        $html = "🚀 <b>Cross-Platform Campaign Bundle</b>\n<b>{$campaign->title}</b>\n\n{$summaries}";

        $keyboard = Keyboard::make()
            ->row([
                Button::make('✅ Approve All')->action('approve_bundle')->param('id', (string) $campaign->id),
                Button::make('🕒 Schedule All')->action('schedule_bundle')->param('id', (string) $campaign->id),
            ])
            ->row([
                Button::make('🔍 Review Individually')->action('review_bundle')->param('id', (string) $campaign->id),
                Button::make('❌ Reject All')->action('reject_bundle')->param('id', (string) $campaign->id),
            ]);

        $response = Telegraph::chat($connection->chat)
            ->bot($connection->bot)
            ->html($html)
            ->keyboard($keyboard)
            ->send();

        $messageId = $response->telegraphMessageId();
        if ($messageId !== null) {
            $campaign->update(['telegram_message_id' => $messageId]);
        }
    }
}
