<?php

namespace App\Services\Telegram;

use App\Models\CommentDraft;
use App\Models\TelegramConnection;
use DefStudio\Telegraph\Facades\Telegraph;
use DefStudio\Telegraph\Keyboard\Button;
use DefStudio\Telegraph\Keyboard\Keyboard;
use Illuminate\Support\Facades\Log;

class ApprovalCardSender
{
    public function sendReplyCard(CommentDraft $draft): ?int
    {
        $draft->loadMissing(['socialAccount', 'socialComment.commenter', 'socialComment.socialPost']);

        $account = $draft->socialAccount;
        $comment = $draft->socialComment;
        $commenter = $comment->commenter;
        $post = $comment->socialPost;

        $connection = $this->resolveConnection($account->user_id, $account->id);

        if ($connection === null || $connection->chat === null || $connection->bot === null) {
            Log::info('No paired Telegram chat for reply approval card.', [
                'comment_draft_id' => $draft->id,
                'social_account_id' => $account->id,
            ]);

            return null;
        }

        $intentLabel = $comment->intent !== null ? $comment->intent->value : 'unknown';
        $postLink = $post->permalink ? "<a href=\"{$post->permalink}\">View Post</a>" : 'Post #'.$post->id;
        $versionSuffix = $draft->version > 1 ? " (v{$draft->version} · {$draft->tone_modifier})" : '';

        $html = implode("\n", [
            "💬 <b>Reply Approval Needed{$versionSuffix}</b>",
            "<b>Account:</b> @{$account->handle} ({$account->platform->label()}) | {$postLink}",
            "<b>From:</b> @{$commenter->handle} (prior interactions: {$commenter->interaction_count})",
            "<b>Intent:</b> <code>{$intentLabel}</code>",
            '',
            '<b>Comment:</b>',
            '<blockquote>'.e($comment->body).'</blockquote>',
            '',
            '<b>Proposed Reply:</b>',
            '<blockquote>'.e($draft->draft_text).'</blockquote>',
        ]);

        $keyboard = Keyboard::make()
            ->row([
                Button::make('✅ Approve')->action('approve_reply')->param('id', (string) $draft->id),
                Button::make('✏️ Edit')->action('edit_reply')->param('id', (string) $draft->id),
                Button::make('❌ Reject')->action('reject_reply')->param('id', (string) $draft->id),
            ])
            ->row([
                Button::make('🔄 Shorter')->action('regen_reply')->param('id', (string) $draft->id)->param('tone', 'shorter'),
                Button::make('🔄 Warmer')->action('regen_reply')->param('id', (string) $draft->id)->param('tone', 'warmer'),
                Button::make('🔄 Direct')->action('regen_reply')->param('id', (string) $draft->id)->param('tone', 'more_direct'),
            ]);

        $response = Telegraph::chat($connection->chat)
            ->bot($connection->bot)
            ->html($html)
            ->keyboard($keyboard)
            ->send();

        $messageId = $response->telegraphMessageId();

        if ($messageId !== null) {
            $draft->update(['telegram_message_id' => $messageId]);
        }

        return $messageId;
    }

    public function removeKeyboard(CommentDraft $draft): void
    {
        if ($draft->telegram_message_id === null) {
            return;
        }

        $connection = $this->resolveConnection($draft->user_id, $draft->social_account_id);

        if ($connection === null || $connection->chat === null || $connection->bot === null) {
            return;
        }

        Telegraph::chat($connection->chat)
            ->bot($connection->bot)
            ->replaceKeyboard($draft->telegram_message_id, Keyboard::make())
            ->send();
    }

    private function resolveConnection(int $userId, int $socialAccountId): ?TelegramConnection
    {
        return TelegramConnection::withoutTenantScope()
            ->with(['bot', 'chat'])
            ->where('user_id', $userId)
            ->where('is_active', true)
            ->whereNotNull('telegraph_chat_id')
            ->orderByRaw('CASE WHEN social_account_id = ? THEN 0 ELSE 1 END', [$socialAccountId])
            ->first();
    }
}
