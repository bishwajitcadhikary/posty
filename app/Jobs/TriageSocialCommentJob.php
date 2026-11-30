<?php

namespace App\Jobs;

use App\Ai\Agents\CommentTriageAgent;
use App\Ai\Agents\ConversationStopAgent;
use App\Enums\CommentFilterMode;
use App\Enums\CommentIntent;
use App\Jobs\Middleware\HydrateTenantContext;
use App\Models\SocialComment;
use App\Services\Ai\AiProviderResolver;
use App\Services\Context\ThreadPolicyEvaluator;
use App\Services\Telegram\TelegramAlertService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class TriageSocialCommentJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(
        public readonly int $socialCommentId,
        public readonly int $userId,
    ) {
        $this->onQueue('ai-drafting');
    }

    /**
     * @return array<int, object>
     */
    public function middleware(): array
    {
        return [new HydrateTenantContext];
    }

    public function handle(
        AiProviderResolver $resolver,
        TelegramAlertService $alerts,
        ThreadPolicyEvaluator $threadPolicy,
    ): void {
        $comment = SocialComment::query()
            ->with(['socialAccount', 'commenter', 'socialPost'])
            ->find($this->socialCommentId);

        if ($comment === null) {
            return;
        }

        $account = $comment->socialAccount;

        if (! $account->is_active || $account->is_paused) {
            return;
        }

        if (! $threadPolicy->isEligibleForReply($comment)) {
            return;
        }

        $prompt = sprintf(
            "Platform: %s\nOriginal Post: %s\nCommenter: @%s\nComment: %s",
            $account->platform->value,
            $comment->socialPost->body !== '' ? $comment->socialPost->body : '(no text)',
            $comment->commenter->handle,
            $comment->body,
        );

        $response = $resolver->withAccountProvider(
            $account,
            fn (?string $provider) => (new CommentTriageAgent($account))->prompt($prompt, provider: $provider),
        );

        $intent = CommentIntent::tryFrom((string) ($response['intent'] ?? '')) ?? CommentIntent::ProductQuestion;
        $isSpam = (bool) ($response['is_spam'] ?? false) || $intent === CommentIntent::SpamAbuse;
        $needsAlert = (bool) ($response['needs_priority_alert'] ?? false);

        $comment->update([
            'intent' => $intent,
            'triage_confidence' => (float) ($response['confidence'] ?? 0.8),
            'detected_language' => (string) ($response['language'] ?? $account->settings->default_language),
            'is_spam' => $isSpam,
            'needs_priority_alert' => $needsAlert,
        ]);

        if ($isSpam) {
            activity('comments')
                ->performedOn($comment)
                ->withProperties(['intent' => $intent->value])
                ->log('Filtered spam/abusive comment silently');

            return;
        }

        if ($needsAlert) {
            $alerts->sendAccountAlert(
                $account,
                sprintf(
                    "🚨 <b>Priority Comment Alert</b>\nAccount: <b>@%s</b> (%s)\nIntent: <code>%s</code>\nFrom: @%s\n\n%s",
                    $account->handle,
                    $account->platform->label(),
                    $intent->value,
                    $comment->commenter->handle,
                    e($comment->body),
                ),
            );
        }

        $filter = $account->settings->comment_approval_filter;

        if (
            $filter === CommentFilterMode::HighValueAndQuestions
            && ! in_array($intent, [CommentIntent::HighValueLead, CommentIntent::ProductQuestion, CommentIntent::CriticismSupport], true)
        ) {
            return;
        }

        if ($comment->depth >= 1) {
            $stopResponse = $resolver->withAccountProvider(
                $account,
                fn (?string $provider) => (new ConversationStopAgent($account))->prompt(
                    "Nested reply depth {$comment->depth} from @{$comment->commenter->handle}: {$comment->body}",
                    provider: $provider,
                ),
            );

            if ((bool) ($stopResponse['should_stop'] ?? false)) {
                activity('comments')
                    ->performedOn($comment)
                    ->withProperties(['reason' => (string) ($stopResponse['reason'] ?? 'Conversation concluded')])
                    ->log('Stopped nested thread reply via ConversationStopAgent');

                return;
            }
        }

        DraftCommentReplyJob::dispatch($comment->id, $account->user_id);
    }
}
