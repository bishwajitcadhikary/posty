<?php

namespace App\Services\Comments;

use App\Data\InboundCommentEventData;
use App\Jobs\TriageSocialCommentJob;
use App\Models\Commenter;
use App\Models\SocialAccount;
use App\Models\SocialComment;
use App\Models\SocialPost;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

class CommentIngestionService
{
    public function ingest(SocialAccount $account, InboundCommentEventData $event, string $ingestedVia = 'webhook'): ?SocialComment
    {
        if ($event->commenterPlatformUserId === $account->platform_account_id) {
            return null;
        }

        $post = SocialPost::withoutTenantScope()->firstOrCreate(
            [
                'social_account_id' => $account->id,
                'platform_post_id' => $event->platformPostId,
            ],
            [
                'user_id' => $account->user_id,
                'origin' => 'ingested',
                'state' => 'published',
                'language' => $account->settings->default_language,
                'body' => '',
                'idempotency_key' => Str::uuid()->toString(),
                'published_at' => $event->commentedAt,
            ],
        );

        $commenter = Commenter::withoutTenantScope()->firstOrCreate(
            [
                'social_account_id' => $account->id,
                'platform_user_id' => $event->commenterPlatformUserId,
            ],
            [
                'user_id' => $account->user_id,
                'handle' => $event->commenterHandle,
                'display_name' => $event->commenterDisplayName,
                'profile_url' => $event->commenterProfileUrl,
                'interaction_count' => 0,
                'last_interacted_at' => $event->commentedAt,
            ],
        );

        $parent = $event->parentPlatformCommentId !== null
            ? SocialComment::withoutTenantScope()
                ->where('social_account_id', $account->id)
                ->where('platform_comment_id', $event->parentPlatformCommentId)
                ->first()
            : null;

        $depth = $parent !== null ? $parent->depth + 1 : 0;
        $rootId = $parent !== null ? ($parent->root_comment_id ?? $parent->id) : null;

        $comment = SocialComment::withoutTenantScope()->firstOrCreate(
            [
                'social_account_id' => $account->id,
                'platform_comment_id' => $event->platformCommentId,
            ],
            [
                'user_id' => $account->user_id,
                'social_post_id' => $post->id,
                'commenter_id' => $commenter->id,
                'parent_comment_id' => $parent?->id,
                'root_comment_id' => $rootId,
                'depth' => $depth,
                'body' => $event->body,
                'ingested_via' => $ingestedVia,
                'raw_payload' => $event->rawPayload,
                'commented_at' => $event->commentedAt,
            ],
        );

        if ($comment->wasRecentlyCreated) {
            if ($comment->root_comment_id === null) {
                $comment->update(['root_comment_id' => $comment->id]);
            }

            $commenter->increment('interaction_count');
            $commenter->update([
                'handle' => $event->commenterHandle,
                'display_name' => $event->commenterDisplayName,
                'last_interacted_at' => CarbonImmutable::now(),
            ]);

            TriageSocialCommentJob::dispatch($comment->id, $account->user_id);
        }

        return $comment;
    }
}
