<?php

namespace App\Jobs;

use App\Models\CommentDraft;
use App\Models\PostMetricSnapshot;
use App\Models\SocialAccount;
use App\Models\SocialPost;
use App\Services\Ai\AiBudgetGuard;
use App\States\CommentDraft\Approved;
use App\States\CommentDraft\Published;
use App\States\CommentDraft\Rejected;
use App\Support\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Str;

class SendWeeklyDigestJob implements ShouldQueue
{
    use Queueable;

    public function __construct()
    {
        $this->onQueue('analytics');
    }

    public function handle(AiBudgetGuard $budgetGuard, TenantContext $tenantContext): void
    {
        $now = CarbonImmutable::now();

        SocialAccount::withoutGlobalScopes()
            ->where('is_active', true)
            ->where('is_paused', false)
            ->with(['telegramConnections.chat'])
            ->chunkById(50, function ($accounts) use ($now, $budgetGuard, $tenantContext): void {
                foreach ($accounts as $account) {
                    if (! $this->shouldSendForAccount($account, $now)) {
                        continue;
                    }

                    $tenantContext->set($account->user_id);

                    try {
                        $this->sendDigestForAccount($account, $now, $budgetGuard);
                    } finally {
                        $tenantContext->clear();
                    }
                }
            });
    }

    protected function shouldSendForAccount(SocialAccount $account, CarbonImmutable $now): bool
    {
        $timezone = $account->settings->timezone ?: 'UTC';
        $localNow = $now->setTimezone($timezone);

        if (! $localNow->isMonday() || $localNow->hour < 9 || $localNow->hour >= 18) {
            return false;
        }

        if ($account->last_weekly_digest_at !== null) {
            $lastLocal = $account->last_weekly_digest_at->setTimezone($timezone);
            if ($lastLocal->isSameWeek($localNow)) {
                return false;
            }
        }

        return $account->telegramConnections
            ->where('is_active', true)
            ->filter(fn ($conn) => $conn->chat !== null)
            ->isNotEmpty();
    }

    protected function sendDigestForAccount(
        SocialAccount $account,
        CarbonImmutable $now,
        AiBudgetGuard $budgetGuard,
    ): void {
        $since = $now->subDays(7);

        $posts = SocialPost::query()
            ->where('social_account_id', $account->id)
            ->whereNotNull('published_at')
            ->where('published_at', '>=', $since)
            ->get();

        $impressions = 0;
        $likes = 0;
        $replies = 0;
        $reposts = 0;
        $linkClicks = 0;
        $topPost = null;
        $topEngagement = -1.0;
        $pillarScores = [];
        $hourScores = [];

        foreach ($posts as $post) {
            $snapshot = PostMetricSnapshot::query()
                ->where('social_post_id', $post->id)
                ->latest('captured_at')
                ->first();

            if ($snapshot === null) {
                continue;
            }

            $impressions += $snapshot->impressions;
            $likes += $snapshot->likes;
            $replies += $snapshot->replies;
            $reposts += $snapshot->reposts;
            $linkClicks += $snapshot->link_clicks;

            if ($snapshot->engagement_rate > $topEngagement) {
                $topEngagement = $snapshot->engagement_rate;
                $topPost = $post;
            }

            if ($post->pillar_format !== null) {
                $key = $post->pillar_format->value;
                $pillarScores[$key][] = $snapshot->engagement_rate;
            }

            if ($post->published_at !== null) {
                $hour = $post->published_at->setTimezone($account->settings->timezone ?: 'UTC')->hour;
                $hourScores[$hour][] = $snapshot->engagement_rate;
            }
        }

        $winningFormat = 'N/A';
        if ($pillarScores !== []) {
            $averages = array_map(fn (array $rates): float => array_sum($rates) / count($rates), $pillarScores);
            arsort($averages);
            $topKey = (string) array_key_first($averages);
            $winningFormat = Str::headline($topKey);
        }

        $bestHourLabel = 'N/A';
        if ($hourScores !== []) {
            $hourAverages = array_map(fn (array $rates): float => array_sum($rates) / count($rates), $hourScores);
            arsort($hourAverages);
            $bestHour = (int) array_key_first($hourAverages);
            $bestHourLabel = sprintf('%02d:00', $bestHour);
        }

        $approvedDrafts = CommentDraft::query()
            ->whereHas('socialComment', fn ($q) => $q->where('social_account_id', $account->id))
            ->where('created_at', '>=', $since)
            ->whereIn('state', [Approved::$name, Published::$name])
            ->count();

        $rejectedDrafts = CommentDraft::query()
            ->whereHas('socialComment', fn ($q) => $q->where('social_account_id', $account->id))
            ->where('created_at', '>=', $since)
            ->where('state', Rejected::$name)
            ->count();

        $totalDecided = $approvedDrafts + $rejectedDrafts;
        $approvalRate = $totalDecided > 0 ? round(($approvedDrafts / $totalDecided) * 100, 1) : 100.0;

        $spent = $budgetGuard->monthlySpend($account);
        $cap = $account->settings->ai_monthly_spend_cap_usd;

        $topTopicSnippet = $topPost !== null ? e(Str::limit($topPost->body, 80)) : 'No published posts with metrics yet';

        $message = implode("\n", [
            sprintf('📊 <b>Weekly Digest — @%s</b> (%s)', e($account->handle), e($account->platform->label())),
            '',
            sprintf('• <b>Posts Published (7d):</b> %d', $posts->count()),
            sprintf('• <b>Impressions:</b> %s | <b>Likes:</b> %s | <b>Replies:</b> %s | <b>Reposts:</b> %s',
                number_format($impressions),
                number_format($likes),
                number_format($replies),
                number_format($reposts),
            ),
            sprintf('• <b>Link Clicks:</b> %s | <b>Approval Rate:</b> %.1f%%', number_format($linkClicks), $approvalRate),
            sprintf('• <b>Winning Format:</b> %s | <b>Best Window:</b> %s (%s)', e($winningFormat), $bestHourLabel, e($account->settings->timezone ?: 'UTC')),
            sprintf('• <b>Top Post:</b> %s', $topTopicSnippet),
            sprintf('• <b>Monthly AI Spend:</b> $%.4f / $%.2f', $spent, $cap),
        ]);

        foreach ($account->telegramConnections as $connection) {
            if (! $connection->is_active || $connection->chat === null) {
                continue;
            }

            $connection->chat->html($message)->send();
        }

        $account->update(['last_weekly_digest_at' => $now]);

        activity('analytics')
            ->performedOn($account)
            ->withProperties(['posts_count' => $posts->count(), 'impressions' => $impressions])
            ->log('Sent weekly Telegram digest');
    }
}
