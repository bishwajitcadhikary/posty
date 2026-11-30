<?php

namespace App\Http\Controllers;

use App\Models\CommentDraft;
use App\Models\PostMetricSnapshot;
use App\Models\SocialAccount;
use App\Models\SocialPost;
use App\Services\Ai\AiBudgetGuard;
use App\States\CommentDraft\PendingApproval as DraftPendingApproval;
use App\States\CommentDraft\Published as DraftPublished;
use App\States\SocialPost\PendingApproval as PostPendingApproval;
use App\States\SocialPost\Published as PostPublished;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\Activitylog\Models\Activity;

class DashboardController extends Controller
{
    public function index(Request $request, AiBudgetGuard $budgetGuard): Response
    {
        $user = $request->user();
        $now = CarbonImmutable::now();
        $todayStart = $now->startOfDay();
        $weekStart = $now->subDays(7);

        $accounts = SocialAccount::query()
            ->orderBy('handle')
            ->get()
            ->map(fn (SocialAccount $account): array => [
                'id' => $account->id,
                'handle' => $account->handle,
                'display_name' => $account->display_name,
                'platform' => $account->platform->value,
                'platform_label' => $account->platform->label(),
                'is_paused' => $account->is_paused,
                'needs_reauth' => $account->needs_reauth,
                'trusted_mode_enabled' => $account->settings->trusted_mode_enabled,
                'monthly_spend_usd' => round($budgetGuard->monthlySpend($account), 4),
                'monthly_cap_usd' => $account->settings->ai_monthly_spend_cap_usd,
            ])
            ->values();

        $pendingDrafts = CommentDraft::query()
            ->where('state', DraftPendingApproval::$name)
            ->count();

        $pendingPosts = SocialPost::query()
            ->where('state', PostPendingApproval::$name)
            ->count();

        $publishedPostsToday = SocialPost::query()
            ->where('state', PostPublished::$name)
            ->where('published_at', '>=', $todayStart)
            ->count();

        $publishedRepliesToday = CommentDraft::query()
            ->where('state', DraftPublished::$name)
            ->where('decided_at', '>=', $todayStart)
            ->count();

        $recentPostIds = SocialPost::query()
            ->where('state', PostPublished::$name)
            ->where('published_at', '>=', $weekStart)
            ->pluck('id');

        $impressions7d = 0;
        $engagements7d = 0;
        $linkClicks7d = 0;

        foreach ($recentPostIds as $postId) {
            $latest = PostMetricSnapshot::query()
                ->where('social_post_id', $postId)
                ->latest('captured_at')
                ->first();

            if ($latest !== null) {
                $impressions7d += $latest->impressions;
                $engagements7d += $latest->likes + $latest->replies + $latest->reposts;
                $linkClicks7d += $latest->link_clicks;
            }
        }

        $recentActivity = Activity::query()
            ->where(function ($query) use ($user): void {
                $query->where('causer_id', $user?->id)
                    ->orWhereIn('subject_id', SocialAccount::query()->pluck('id'));
            })
            ->latest('id')
            ->limit(8)
            ->get(['id', 'log_name', 'description', 'created_at'])
            ->map(fn (Activity $item): array => [
                'id' => $item->id,
                'log_name' => $item->log_name,
                'description' => $item->description,
                'created_at' => $item->created_at?->toIso8601String(),
            ]);

        return Inertia::render('dashboard', [
            'accounts' => $accounts,
            'kpis' => [
                'pending_approvals' => $pendingDrafts + $pendingPosts,
                'pending_drafts' => $pendingDrafts,
                'pending_posts' => $pendingPosts,
                'published_today' => $publishedPostsToday + $publishedRepliesToday,
                'impressions_7d' => $impressions7d,
                'engagements_7d' => $engagements7d,
                'link_clicks_7d' => $linkClicks7d,
            ],
            'recentActivity' => $recentActivity,
        ]);
    }
}
