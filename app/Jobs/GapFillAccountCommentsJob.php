<?php

namespace App\Jobs;

use App\Data\InboundCommentEventData;
use App\Jobs\Middleware\HydrateTenantContext;
use App\Models\SocialAccount;
use App\Models\SocialPost;
use App\Services\Comments\CommentIngestionService;
use App\Services\Social\PlatformDriverManager;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Str;

class GapFillAccountCommentsJob implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly int $socialAccountId,
        public readonly int $userId,
    ) {
        $this->onQueue('gap-fill');
    }

    /**
     * @return array<int, object>
     */
    public function middleware(): array
    {
        return [new HydrateTenantContext];
    }

    public function handle(
        PlatformDriverManager $drivers,
        CommentIngestionService $ingestion,
    ): void {
        $account = SocialAccount::query()->find($this->socialAccountId);

        if ($account === null || ! $account->is_active || $account->is_paused || $account->needs_reauth) {
            return;
        }

        $driver = $drivers->driver($account->platform);
        $since = $account->last_gap_fill_at ?? CarbonImmutable::now()->subHours(24);

        $recentPosts = $driver->fetchRecentPosts($account, $since);

        foreach ($recentPosts as $rawPost) {
            $platformPostId = (string) ($rawPost['id'] ?? '');
            if ($platformPostId === '') {
                continue;
            }

            SocialPost::query()->firstOrCreate(
                [
                    'social_account_id' => $account->id,
                    'platform_post_id' => $platformPostId,
                ],
                [
                    'user_id' => $account->user_id,
                    'origin' => 'ingested',
                    'state' => 'published',
                    'permalink' => isset($rawPost['permalink']) ? (string) $rawPost['permalink'] : null,
                    'language' => $account->settings->default_language,
                    'body' => (string) ($rawPost['text'] ?? $rawPost['caption'] ?? $rawPost['message'] ?? ''),
                    'idempotency_key' => Str::uuid()->toString(),
                    'published_at' => isset($rawPost['timestamp'])
                        ? CarbonImmutable::parse((string) $rawPost['timestamp'])
                        : CarbonImmutable::now(),
                ],
            );
        }

        $posts = SocialPost::query()
            ->where('social_account_id', $account->id)
            ->whereNotNull('platform_post_id')
            ->orderByDesc('published_at')
            ->limit(25)
            ->get();

        foreach ($posts as $post) {
            if ($post->platform_post_id === null) {
                continue;
            }

            $comments = $driver->fetchPostComments($account, $post->platform_post_id, $since);

            foreach ($comments as $rawComment) {
                $commentId = (string) ($rawComment['id'] ?? '');
                if ($commentId === '') {
                    continue;
                }

                $event = new InboundCommentEventData(
                    platform: $account->platform,
                    platformAccountId: $account->platform_account_id,
                    platformPostId: $post->platform_post_id,
                    platformCommentId: $commentId,
                    commenterPlatformUserId: (string) ($rawComment['author_id'] ?? $rawComment['from']['id'] ?? $rawComment['username'] ?? 'unknown'),
                    commenterHandle: (string) ($rawComment['username'] ?? $rawComment['from']['name'] ?? 'unknown'),
                    commenterDisplayName: (string) ($rawComment['from']['name'] ?? $rawComment['username'] ?? 'Unknown'),
                    body: (string) ($rawComment['text'] ?? $rawComment['message'] ?? ''),
                    commentedAt: isset($rawComment['timestamp'])
                        ? CarbonImmutable::parse((string) $rawComment['timestamp'])
                        : CarbonImmutable::now(),
                    parentPlatformCommentId: isset($rawComment['parent_id'])
                        ? (string) $rawComment['parent_id']
                        : (isset($rawComment['replied_to']['id']) && $rawComment['replied_to']['id'] !== $post->platform_post_id
                            ? (string) $rawComment['replied_to']['id']
                            : null),
                    rawPayload: $rawComment,
                );

                $ingestion->ingest($account, $event, 'gap_fill');
            }
        }

        $account->update(['last_gap_fill_at' => CarbonImmutable::now()]);
    }
}
