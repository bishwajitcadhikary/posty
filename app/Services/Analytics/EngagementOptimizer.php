<?php

namespace App\Services\Analytics;

use App\Enums\PillarFormat;
use App\Models\PostMetricSnapshot;
use App\Models\SocialAccount;
use App\Models\SocialPost;
use Carbon\CarbonImmutable;

class EngagementOptimizer
{
    public function recommendedPillarFormat(SocialAccount $account, ?PillarFormat $lastFormat = null): PillarFormat
    {
        $configured = $account->settings->content_pillars;
        $available = collect($configured)
            ->map(fn (string $v): ?PillarFormat => PillarFormat::tryFrom($v))
            ->filter()
            ->values();

        if ($available->isEmpty()) {
            $available = collect(PillarFormat::cases());
        }

        $lastValue = $lastFormat?->value;
        $candidates = $available->filter(fn (PillarFormat $p): bool => $p->value !== $lastValue)->values();

        if ($candidates->isEmpty()) {
            $candidates = $available;
        }

        if ($candidates->count() === 1) {
            return $candidates->first();
        }

        // 20% exploration rate to avoid local-maximum lock-in.
        if (random_int(1, 100) <= 20) {
            return $candidates->random();
        }

        $scores = $this->pillarEngagementAverages($account);

        if ($scores === []) {
            return $candidates->first();
        }

        $sorted = $candidates->sortByDesc(
            fn (PillarFormat $p): float => $scores[$p->value] ?? 0.0,
        )->values();

        return $sorted->first();
    }

    /**
     * @return array<int, int> Local hours (0-23) sorted by average engagement rate descending.
     */
    public function recommendedPostingHours(SocialAccount $account): array
    {
        $tz = $account->settings->timezone ?: 'UTC';
        $since = CarbonImmutable::now()->subDays(60);

        $posts = SocialPost::query()
            ->where('social_account_id', $account->id)
            ->whereNotNull('published_at')
            ->where('published_at', '>=', $since)
            ->get(['id', 'published_at']);

        $buckets = [];

        foreach ($posts as $post) {
            if ($post->published_at === null) {
                continue;
            }

            $snapshot = PostMetricSnapshot::query()
                ->where('social_post_id', $post->id)
                ->latest('captured_at')
                ->first();

            if ($snapshot === null) {
                continue;
            }

            $hour = $post->published_at->setTimezone($tz)->hour;
            $buckets[$hour][] = $snapshot->engagement_rate;
        }

        if ($buckets === []) {
            return [];
        }

        $averages = [];
        foreach ($buckets as $hour => $rates) {
            $averages[$hour] = array_sum($rates) / count($rates);
        }

        arsort($averages);

        return array_keys($averages);
    }

    /**
     * @return array<string, float>
     */
    private function pillarEngagementAverages(SocialAccount $account): array
    {
        $since = CarbonImmutable::now()->subDays(60);

        $posts = SocialPost::query()
            ->where('social_account_id', $account->id)
            ->whereNotNull('published_at')
            ->whereNotNull('pillar_format')
            ->where('published_at', '>=', $since)
            ->get(['id', 'pillar_format']);

        $buckets = [];

        foreach ($posts as $post) {
            if ($post->pillar_format === null) {
                continue;
            }

            $snapshot = PostMetricSnapshot::query()
                ->where('social_post_id', $post->id)
                ->latest('captured_at')
                ->first();

            if ($snapshot === null) {
                continue;
            }

            $buckets[$post->pillar_format->value][] = $snapshot->engagement_rate;
        }

        $averages = [];
        foreach ($buckets as $format => $rates) {
            $averages[$format] = array_sum($rates) / count($rates);
        }

        return $averages;
    }
}
