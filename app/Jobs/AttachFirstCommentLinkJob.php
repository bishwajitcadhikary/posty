<?php

namespace App\Jobs;

use App\Jobs\Middleware\HydrateTenantContext;
use App\Models\SocialPost;
use App\Models\TrackedLink;
use App\Services\Social\PlatformDriverManager;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Str;

class AttachFirstCommentLinkJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(
        public readonly int $socialPostId,
        public readonly int $userId,
    ) {
        $this->onQueue('publishing');
    }

    /**
     * @return array<int, object>
     */
    public function middleware(): array
    {
        return [new HydrateTenantContext];
    }

    public function handle(PlatformDriverManager $drivers): void
    {
        $post = SocialPost::query()->with('socialAccount')->find($this->socialPostId);

        if (
            $post === null
            || $post->platform_post_id === null
            || $post->first_comment_url === null
            || $post->first_comment_url === ''
            || $post->first_comment_platform_id !== null
        ) {
            return;
        }

        $commentUrl = $post->first_comment_url;

        if ($post->socialAccount->settings->use_tracked_short_links) {
            $trackedLink = TrackedLink::query()->firstOrCreate(
                [
                    'user_id' => $post->user_id,
                    'social_post_id' => $post->id,
                    'target_url' => $post->first_comment_url,
                ],
                [
                    'code' => Str::random(10),
                ],
            );

            $commentUrl = route('tracked-links.redirect', ['code' => $trackedLink->code]);
        }

        $published = $drivers->driver($post->socialAccount->platform)->publishReply(
            $post->socialAccount,
            $post->platform_post_id,
            $commentUrl,
        );

        $post->update([
            'first_comment_platform_id' => $published->platformId,
        ]);

        activity('publishing')
            ->performedOn($post)
            ->withProperties(['first_comment_platform_id' => $published->platformId])
            ->log('Attached source link as first reply');
    }
}
