<?php

namespace App\Jobs;

use App\Ai\Agents\ReplyDraftAgent;
use App\Jobs\Middleware\HydrateTenantContext;
use App\Models\CommentDraft;
use App\Models\SocialAccount;
use App\Models\SocialComment;
use App\Services\Ai\AiProviderResolver;
use App\Services\Autonomy\TrustedModeEvaluator;
use App\Services\Content\ReplyConstraintEnforcer;
use App\Services\Context\CommentContextAssembler;
use App\Services\Social\PlatformDriverManager;
use App\States\CommentDraft\Approved;
use App\States\CommentDraft\PendingApproval;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Str;

class DraftCommentReplyJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(
        public readonly int $socialCommentId,
        public readonly int $userId,
        public readonly string $toneModifier = 'default',
        public readonly int $version = 1,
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
        CommentContextAssembler $assembler,
        AiProviderResolver $resolver,
        ReplyConstraintEnforcer $enforcer,
        PlatformDriverManager $drivers,
        ?TrustedModeEvaluator $trustedMode = null,
    ): void {
        $comment = SocialComment::query()
            ->with(['socialAccount', 'commenter', 'socialPost'])
            ->find($this->socialCommentId);

        if ($comment === null || $comment->is_spam) {
            return;
        }

        $account = $comment->socialAccount;

        if (! $account->is_active || $account->is_paused) {
            return;
        }

        $context = $assembler->assemble($comment);

        $prompt = json_encode([
            'original_post' => $context['post_body'],
            'thread_history' => $context['thread_history'],
            'commenter_history' => $context['commenter_history'],
            'voice_examples' => $context['voice_examples'],
            'comment_to_reply_to' => [
                'handle' => $comment->commenter->handle,
                'intent' => $comment->intent?->value,
                'language' => $comment->detected_language,
                'body' => $comment->body,
            ],
        ], JSON_UNESCAPED_UNICODE) ?: $comment->body;

        $response = $resolver->withAccountProvider(
            $account,
            fn (?string $provider) => (new ReplyDraftAgent($account, $this->toneModifier))
                ->prompt($prompt, provider: $provider),
        );

        $capabilities = $drivers->driver($account->platform)->capabilities();
        $cleanDraft = $enforcer->enforce(
            (string) ($response['reply_text'] ?? ''),
            $comment->body,
            $account->settings,
            $capabilities,
        );

        $draft = CommentDraft::create([
            'user_id' => $account->user_id,
            'social_account_id' => $account->id,
            'social_comment_id' => $comment->id,
            'version' => $this->version,
            'state' => PendingApproval::class,
            'draft_text' => $cleanDraft,
            'tone_modifier' => $this->toneModifier,
            'expires_at' => CarbonImmutable::now()->addHours($account->settings->approval_timeout_hours),
            'idempotency_key' => Str::uuid()->toString(),
        ]);

        if (
            $this->version === 1
            && $this->toneModifier === 'default'
            && ($trustedMode ?? app(TrustedModeEvaluator::class))->canAutoPublish($account, $comment)
        ) {
            $draft->update([
                'decision' => 'trusted_auto',
                'decided_at' => CarbonImmutable::now(),
            ]);
            $draft->state->transitionTo(Approved::class);

            PublishCommentReplyJob::dispatch($draft->id, $account->user_id);
            $this->sendTrustedAutoAuditNote($account, $comment, $cleanDraft);

            activity('autonomy')
                ->performedOn($draft)
                ->withProperties(['intent' => $comment->intent?->value, 'confidence' => $comment->triage_confidence])
                ->log('Trusted Mode auto-approved comment reply');

            return;
        }

        SendReplyApprovalCardJob::dispatch($draft->id, $account->user_id);
    }

    private function sendTrustedAutoAuditNote(
        SocialAccount $account,
        SocialComment $comment,
        string $replyText,
    ): void {
        $connections = $account->telegramConnections()
            ->where('is_active', true)
            ->with('chat')
            ->get();

        $text = implode("\n", [
            sprintf('🤖 <b>Trusted Auto-Reply</b> — @%s', e($account->handle)),
            sprintf('Replying to @%s (%s):', e($comment->commenter->handle), e($comment->intent !== null ? $comment->intent->value : 'unknown')),
            sprintf('<i>"%s"</i>', e(Str::limit($replyText, 240))),
        ]);

        foreach ($connections as $connection) {
            $connection->chat?->html($text)->send();
        }
    }
}
