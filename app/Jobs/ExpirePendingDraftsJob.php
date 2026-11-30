<?php

namespace App\Jobs;

use App\Models\CommentDraft;
use App\Models\SocialPost;
use App\Services\Telegram\ApprovalCardSender;
use App\Services\Telegram\TelegramAlertService;
use App\States\CommentDraft\Expired;
use App\States\CommentDraft\PendingApproval;
use App\States\SocialPost\Expired as PostExpired;
use App\States\SocialPost\PendingApproval as PostPendingApproval;
use App\Support\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;

class ExpirePendingDraftsJob implements ShouldQueue
{
    use Queueable;

    public function __construct()
    {
        $this->onQueue('maintenance');
    }

    public function handle(ApprovalCardSender $cardSender, TelegramAlertService $alerts): void
    {
        $now = CarbonImmutable::now();

        CommentDraft::withoutTenantScope()
            ->with(['socialAccount', 'socialComment.commenter'])
            ->whereState('state', PendingApproval::class)
            ->where('expires_at', '<=', $now)
            ->chunkById(100, function ($drafts) use ($cardSender, $alerts): void {
                foreach ($drafts as $draft) {
                    TenantContext::runAs($draft->user_id, function () use ($draft, $cardSender, $alerts): void {
                        $expired = DB::transaction(function () use ($draft): ?CommentDraft {
                            $locked = CommentDraft::query()->lockForUpdate()->find($draft->id);

                            if ($locked === null || ! $locked->state->equals(PendingApproval::class)) {
                                return null;
                            }

                            $locked->decision = 'expired';
                            $locked->decided_at = CarbonImmutable::now();
                            $locked->awaiting_edit_reply = false;
                            $locked->state->transitionTo(Expired::class);
                            $locked->save();

                            return $locked;
                        });

                        if ($expired === null) {
                            return;
                        }

                        $cardSender->removeKeyboard($expired);

                        $alerts->sendAccountAlert(
                            $draft->socialAccount,
                            sprintf(
                                "⌛ <b>Reply Draft Expired</b>\nAccount: <b>@%s</b>\nComment from @%s went unanswered and was not published.",
                                $draft->socialAccount->handle,
                                $draft->socialComment->commenter->handle,
                            ),
                        );

                        activity('approvals')
                            ->performedOn($expired)
                            ->log('Expired unanswered comment reply draft');
                    });
                }
            });

        SocialPost::withoutTenantScope()
            ->with('socialAccount')
            ->whereState('state', PostPendingApproval::class)
            ->where('expires_at', '<=', $now)
            ->chunkById(100, function ($posts) use ($alerts): void {
                foreach ($posts as $post) {
                    TenantContext::runAs($post->user_id, function () use ($post, $alerts): void {
                        $expired = DB::transaction(function () use ($post): ?SocialPost {
                            $locked = SocialPost::query()->lockForUpdate()->find($post->id);

                            if ($locked === null || ! $locked->state->equals(PostPendingApproval::class)) {
                                return null;
                            }

                            $locked->awaiting_edit_reply = false;
                            $locked->state->transitionTo(PostExpired::class);
                            $locked->save();

                            return $locked;
                        });

                        if ($expired === null) {
                            return;
                        }

                        $alerts->sendAccountAlert(
                            $post->socialAccount,
                            "⌛ <b>Post Draft Expired</b>\nAccount: <b>@{$post->socialAccount->handle}</b>\nUnanswered post draft was not published.",
                        );

                        activity('approvals')
                            ->performedOn($expired)
                            ->log('Expired unanswered post draft');
                    });
                }
            });
    }
}
