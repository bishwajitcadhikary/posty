<?php

namespace App\Jobs;

use App\Jobs\Middleware\HydrateTenantContext;
use App\Models\BrandVoiceExample;
use App\Models\CommentDraft;
use App\Services\Social\PlatformDriverManager;
use App\Services\Telegram\TelegramAlertService;
use App\States\CommentDraft\Approved;
use App\States\CommentDraft\Failed;
use App\States\CommentDraft\Published;
use App\States\CommentDraft\Publishing;
use DefStudio\Telegraph\Facades\Telegraph;
use DefStudio\Telegraph\Keyboard\Button;
use DefStudio\Telegraph\Keyboard\Keyboard;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Throwable;

class PublishCommentReplyJob implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 4;

    /** @var array<int, int> */
    public array $backoff = [10, 30, 120, 300];

    public int $uniqueFor = 300;

    public function __construct(
        public readonly int $commentDraftId,
        public readonly int $userId,
    ) {
        $this->onQueue('publishing');
    }

    public function uniqueId(): string
    {
        return 'publish-reply:'.$this->commentDraftId;
    }

    /**
     * @return array<int, object>
     */
    public function middleware(): array
    {
        return [new HydrateTenantContext];
    }

    public function handle(PlatformDriverManager $drivers, TelegramAlertService $alerts): void
    {
        $draft = DB::transaction(function (): ?CommentDraft {
            $record = CommentDraft::query()
                ->with(['socialAccount', 'socialComment.commenter'])
                ->lockForUpdate()
                ->find($this->commentDraftId);

            if ($record === null) {
                return null;
            }

            if ($record->state->equals(Published::class) || $record->published_platform_reply_id !== null) {
                return null;
            }

            if ($record->state->equals(Approved::class) || $record->state->equals(Failed::class)) {
                $record->state->transitionTo(Publishing::class);
            } elseif (! $record->state->equals(Publishing::class)) {
                return null;
            }

            return $record;
        });

        if ($draft === null) {
            return;
        }

        $account = $draft->socialAccount;
        $comment = $draft->socialComment;
        $replyText = $draft->final_text ?? $draft->draft_text;

        $published = $drivers->driver($account->platform)->publishReply(
            $account,
            $comment->platform_comment_id,
            $replyText,
        );

        DB::transaction(function () use ($draft, $published, $comment, $replyText): void {
            $draft->published_platform_reply_id = $published->platformId;
            $draft->state->transitionTo(Published::class);
            $draft->save();

            $exampleType = $draft->decision === 'edited' ? 'reply_edited' : 'reply_approved';

            BrandVoiceExample::create([
                'user_id' => $draft->user_id,
                'social_account_id' => $draft->social_account_id,
                'example_type' => $exampleType,
                'context_snippet' => $comment->body,
                'original_draft' => $draft->draft_text,
                'final_text' => $replyText,
            ]);

            activity('publishing')
                ->performedOn($draft)
                ->withProperties([
                    'platform_reply_id' => $published->platformId,
                    'decision' => $draft->decision,
                ])
                ->log('Published comment reply');
        });

        $permalinkLine = $published->permalink ? "\nLink: {$published->permalink}" : '';
        $alerts->sendAccountAlert(
            $account,
            "✅ <b>Reply Published</b>\nAccount: <b>@{$account->handle}</b>\nTo: @{$comment->commenter->handle}\n<blockquote>"
            .e($replyText)
            ."</blockquote>{$permalinkLine}",
        );
    }

    public function failed(?Throwable $exception): void
    {
        $draft = CommentDraft::withoutTenantScope()
            ->with(['socialAccount', 'socialComment.commenter'])
            ->find($this->commentDraftId);

        if ($draft === null) {
            return;
        }

        if ($draft->state->equals(Publishing::class)) {
            $draft->state->transitionTo(Failed::class);
        }

        activity('publishing')
            ->performedOn($draft)
            ->withProperties(['error' => $exception?->getMessage()])
            ->log('Failed to publish comment reply');

        $connection = $draft->socialAccount->telegramConnections()
            ->withoutTenantScope()
            ->with(['bot', 'chat'])
            ->where('is_active', true)
            ->whereNotNull('telegraph_chat_id')
            ->first();

        if ($connection !== null && $connection->chat !== null && $connection->bot !== null) {
            Telegraph::chat($connection->chat)
                ->bot($connection->bot)
                ->html(
                    "❌ <b>Reply Publish Failed</b>\nAccount: <b>@{$draft->socialAccount->handle}</b>\nError: "
                    .e($exception?->getMessage() ?? 'Unknown error'),
                )
                ->keyboard(
                    Keyboard::make()->buttons([
                        Button::make('🔁 Retry')->action('retry_reply')->param('id', (string) $draft->id),
                    ]),
                )
                ->send();
        }
    }
}
