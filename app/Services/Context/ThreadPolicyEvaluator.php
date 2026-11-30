<?php

namespace App\Services\Context;

use App\Models\CommentDraft;
use App\Models\SocialComment;
use App\States\CommentDraft\Published;

class ThreadPolicyEvaluator
{
    public function isEligibleForReply(SocialComment $comment): bool
    {
        $comment->loadMissing('socialAccount');
        $account = $comment->socialAccount;

        if ($comment->depth > $account->settings->max_nested_reply_depth) {
            return false;
        }

        if ($comment->depth === 0) {
            return true;
        }

        $rootId = $comment->root_comment_id ?? $comment->id;

        $branchStopped = CommentDraft::query()
            ->whereHas('socialComment', fn ($q) => $q->where('root_comment_id', $rootId))
            ->where('stop_conversation', true)
            ->exists();

        if ($branchStopped) {
            return false;
        }

        $repliesToCommenterOnPost = CommentDraft::query()
            ->whereHas('socialComment', fn ($q) => $q
                ->where('social_post_id', $comment->social_post_id)
                ->where('commenter_id', $comment->commenter_id))
            ->whereState('state', Published::class)
            ->count();

        return $repliesToCommenterOnPost <= $account->settings->max_nested_reply_depth;
    }
}
