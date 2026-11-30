<?php

namespace App\Jobs;

use App\Jobs\Middleware\HydrateTenantContext;
use App\Models\PostMetricSnapshot;
use App\Models\SocialAccount;
use App\Models\SocialPost;
use App\Services\Social\PlatformDriverManager;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class SyncAccountMetricsJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(
        public readonly int $socialAccountId,
        public readonly int $userId,
    ) {
        $this->onQueue('analytics');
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
        $account = SocialAccount::query()->find($this->socialAccountId);

        if ($account === null || ! $account->is_active || $account->is_paused || $account->needs_reauth) {
            return;
        }

        $now = CarbonImmutable::now();
        $cutoff = $now->subDays(30);

        $posts = SocialPost::query()
            ->where('social_account_id', $account->id)
            ->whereNotNull('platform_post_id')
            ->whereNotNull('published_at')
            ->where('published_at', '>=', $cutoff)
            ->get();

        $driver = $drivers->driver($account->platform);

        foreach ($posts as $post) {
            if ($post->published_at === null || $post->platform_post_id === null) {
                continue;
            }

            if (! $this->shouldSyncPost($post, $now)) {
                continue;
            }

            $metrics = $driver->fetchPostMetrics($account, $post->platform_post_id);
            $trackedClicks = (int) $post->trackedLinks()->sum('clicks');
            $linkClicks = max($metrics->linkClicks, $trackedClicks);

            $engagementRate = $metrics->impressions > 0
                ? round(($metrics->likes + $metrics->replies + $metrics->reposts) / $metrics->impressions, 4)
                : 0.0;

            PostMetricSnapshot::query()->create([
                'user_id' => $account->user_id,
                'social_post_id' => $post->id,
                'impressions' => $metrics->impressions,
                'likes' => $metrics->likes,
                'replies' => $metrics->replies,
                'reposts' => $metrics->reposts,
                'link_clicks' => $linkClicks,
                'engagement_rate' => $engagementRate,
                'captured_at' => $metrics->capturedAt ?? $now,
            ]);
        }
    }

    protected function shouldSyncPost(SocialPost $post, CarbonImmutable $now): bool
    {
        if ($post->published_at === null) {
            return false;
        }

        $ageHours = $post->published_at->diffInHours($now);

        if ($ageHours > 24 * 30) {
            return false;
        }

        $latest = PostMetricSnapshot::query()
            ->where('social_post_id', $post->id)
            ->latest('captured_at')
            ->first();

        if ($latest === null) {
            return true;
        }

        if ($ageHours < 24) {
            return $latest->captured_at->lte($now->subHour());
        }

        if ($ageHours < 24 * 7) {
            return $latest->captured_at->lte($now->subHours(6));
        }

        return $latest->captured_at->lte($now->subHours(24));
    }
}
