<?php

namespace App\Http\Controllers;

use App\Models\AiUsageLog;
use App\Models\PostMetricSnapshot;
use App\Models\SocialAccount;
use App\Models\SocialPost;
use App\States\SocialPost\Published;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class AnalyticsController extends Controller
{
    public function index(Request $request): Response
    {
        $selectedAccountId = $request->integer('account_id') ?: null;

        $accounts = SocialAccount::query()
            ->orderBy('handle')
            ->get(['id', 'handle', 'display_name', 'platform'])
            ->map(fn (SocialAccount $a): array => [
                'id' => $a->id,
                'handle' => $a->handle,
                'display_name' => $a->display_name,
                'platform' => $a->platform->value,
                'platform_label' => $a->platform->label(),
            ])
            ->values();

        return Inertia::render('analytics/index', [
            'accounts' => $accounts,
            'selectedAccountId' => $selectedAccountId,
            'analytics' => Inertia::defer(fn (): array => $this->buildAnalytics($selectedAccountId)),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function buildAnalytics(?int $selectedAccountId): array
    {
        $since = CarbonImmutable::now()->subDays(30);

        $posts = SocialPost::query()
            ->with('socialAccount')
            ->where('state', Published::$name)
            ->whereNotNull('published_at')
            ->where('published_at', '>=', $since)
            ->when($selectedAccountId !== null, fn ($q) => $q->where('social_account_id', $selectedAccountId))
            ->orderByDesc('published_at')
            ->get();

        $totalImpressions = 0;
        $totalEngagements = 0;
        $totalLinkClicks = 0;
        $engagementRates = [];
        $dailyBuckets = [];
        $pillarBuckets = [];
        $postRows = [];

        foreach ($posts as $post) {
            $snapshot = PostMetricSnapshot::query()
                ->where('social_post_id', $post->id)
                ->latest('captured_at')
                ->first();

            $impressions = $snapshot !== null ? $snapshot->impressions : 0;
            $likes = $snapshot !== null ? $snapshot->likes : 0;
            $replies = $snapshot !== null ? $snapshot->replies : 0;
            $reposts = $snapshot !== null ? $snapshot->reposts : 0;
            $clicks = $snapshot !== null ? $snapshot->link_clicks : 0;
            $rate = $snapshot !== null ? $snapshot->engagement_rate : 0.0;

            $totalImpressions += $impressions;
            $totalEngagements += ($likes + $replies + $reposts);
            $totalLinkClicks += $clicks;

            if ($snapshot !== null) {
                $engagementRates[] = $rate;
            }

            $dayKey = $post->published_at?->toDateString() ?? CarbonImmutable::now()->toDateString();
            if (! isset($dailyBuckets[$dayKey])) {
                $dailyBuckets[$dayKey] = [
                    'date' => $dayKey,
                    'impressions' => 0,
                    'engagements' => 0,
                    'clicks' => 0,
                ];
            }
            $dailyBuckets[$dayKey]['impressions'] += $impressions;
            $dailyBuckets[$dayKey]['engagements'] += ($likes + $replies + $reposts);
            $dailyBuckets[$dayKey]['clicks'] += $clicks;

            if ($post->pillar_format !== null) {
                $pillarKey = $post->pillar_format->value;
                $pillarBuckets[$pillarKey][] = $rate;
            }

            $postRows[] = [
                'id' => $post->id,
                'account_handle' => $post->socialAccount->handle,
                'platform_label' => $post->socialAccount->platform->label(),
                'pillar_label' => $post->pillar_format !== null ? Str::headline($post->pillar_format->value) : 'Manual',
                'body_preview' => Str::limit($post->body, 90),
                'published_at' => $post->published_at?->toIso8601String(),
                'impressions' => $impressions,
                'likes' => $likes,
                'replies' => $replies,
                'reposts' => $reposts,
                'link_clicks' => $clicks,
                'engagement_rate' => round($rate * 100, 2),
                'is_recycled' => $post->recycled_from_post_id !== null,
            ];
        }

        ksort($dailyBuckets);

        $pillarBreakdown = [];
        foreach ($pillarBuckets as $key => $rates) {
            $avg = array_sum($rates) / count($rates);
            $pillarBreakdown[] = [
                'pillar' => Str::headline((string) $key),
                'posts' => count($rates),
                'avg_engagement_pct' => round($avg * 100, 2),
            ];
        }

        $monthStart = CarbonImmutable::now()->startOfMonth();
        $aiSpend = (float) AiUsageLog::query()
            ->when($selectedAccountId !== null, fn ($q) => $q->where('social_account_id', $selectedAccountId))
            ->where('created_at', '>=', $monthStart)
            ->sum('cost_usd');

        $avgRate = count($engagementRates) > 0
            ? round((array_sum($engagementRates) / count($engagementRates)) * 100, 2)
            : 0.0;

        return [
            'summary' => [
                'total_posts' => $posts->count(),
                'total_impressions' => $totalImpressions,
                'total_engagements' => $totalEngagements,
                'total_link_clicks' => $totalLinkClicks,
                'avg_engagement_pct' => $avgRate,
                'monthly_ai_spend_usd' => round($aiSpend, 4),
            ],
            'engagement_trend' => array_values($dailyBuckets),
            'pillar_breakdown' => $pillarBreakdown,
            'post_rows' => $postRows,
        ];
    }
}
