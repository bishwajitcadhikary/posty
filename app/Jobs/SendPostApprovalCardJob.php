<?php

namespace App\Jobs;

use App\Jobs\Middleware\HydrateTenantContext;
use App\Models\SocialPost;
use App\Models\TelegramConnection;
use App\Services\Scheduling\SmartScheduleCalculator;
use App\States\SocialPost\PendingApproval;
use DefStudio\Telegraph\Facades\Telegraph;
use DefStudio\Telegraph\Keyboard\Button;
use DefStudio\Telegraph\Keyboard\Keyboard;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class SendPostApprovalCardJob implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly int $socialPostId,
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

    public function handle(SmartScheduleCalculator $scheduler): void
    {
        $post = SocialPost::query()->with('socialAccount')->find($this->socialPostId);

        if ($post === null || ! $post->state->equals(PendingApproval::class)) {
            return;
        }

        $account = $post->socialAccount;

        $connection = TelegramConnection::withoutTenantScope()
            ->with(['bot', 'chat'])
            ->where('user_id', $account->user_id)
            ->where('is_active', true)
            ->whereNotNull('telegraph_chat_id')
            ->orderByRaw('CASE WHEN social_account_id = ? THEN 0 ELSE 1 END', [$account->id])
            ->first();

        if ($connection === null || $connection->chat === null || $connection->bot === null) {
            return;
        }

        $suggestedLocal = $scheduler->nextSlot($account)->setTimezone($account->settings->timezone)->format('M j, g:i A T');
        $pillar = $post->pillar_format !== null ? $post->pillar_format->value : 'general';
        $linkNote = $post->first_comment_url ? "\n🔗 First reply link: {$post->first_comment_url}" : '';
        $altNote = $post->alt_text ? "\n🖼 Alt text: ".e($post->alt_text) : '';

        $html = implode("\n", [
            "📝 <b>Post Approval Needed</b> ({$pillar})",
            "<b>Account:</b> @{$account->handle} ({$account->platform->label()})",
            "<b>Next Smart Slot:</b> {$suggestedLocal}{$linkNote}{$altNote}",
            '',
            '<blockquote>'.e($post->body).'</blockquote>',
        ]);

        $keyboard = Keyboard::make()
            ->row([
                Button::make('✅ Publish Now')->action('publish_post')->param('id', (string) $post->id),
                Button::make('🕒 Schedule')->action('schedule_post')->param('id', (string) $post->id),
            ])
            ->row([
                Button::make('✏️ Edit')->action('edit_post')->param('id', (string) $post->id),
                Button::make('🔄 Regenerate')->action('regen_post')->param('id', (string) $post->id),
                Button::make('❌ Reject')->action('reject_post')->param('id', (string) $post->id),
            ]);

        $mediaUrl = $post->getFirstMediaUrl('media');

        if ($mediaUrl !== '' && mb_strlen(strip_tags($html)) <= 1000) {
            $response = Telegraph::chat($connection->chat)
                ->bot($connection->bot)
                ->photo($mediaUrl)
                ->html($html)
                ->keyboard($keyboard)
                ->send();
        } else {
            if ($mediaUrl !== '') {
                Telegraph::chat($connection->chat)
                    ->bot($connection->bot)
                    ->photo($mediaUrl)
                    ->send();
            }

            $response = Telegraph::chat($connection->chat)
                ->bot($connection->bot)
                ->html($html)
                ->keyboard($keyboard)
                ->send();
        }

        $messageId = $response->telegraphMessageId();
        if ($messageId !== null) {
            $post->update(['telegram_message_id' => $messageId]);
        }
    }
}
