<?php

namespace App\Jobs;

use App\Ai\Agents\EvergreenRefreshAgent;
use App\Models\PostMetricSnapshot;
use App\Models\SocialAccount;
use App\Models\SocialPost;
use App\Services\Ai\AiBudgetGuard;
use App\Services\Ai\AiProviderResolver;
use App\Services\Social\PlatformDriverManager;
use App\Services\Vector\VectorSearchService;
use App\States\SocialPost\PendingApproval;
use App\States\SocialPost\Published;
use App\States\SocialPost\Scheduled;
use App\Support\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Str;
use Laravel\Ai\Embeddings;
use Throwable;

class RecycleEvergreenPostsJob implements ShouldQueue
{
    use Queueable;

    public function __construct()
    {
        $this->onQueue('content');
    }

    public function handle(
        AiBudgetGuard $budgetGuard,
        AiProviderResolver $providerResolver,
        PlatformDriverManager $drivers,
        VectorSearchService $vectorSearch,
        TenantContext $tenantContext,
    ): void {
        $now = CarbonImmutable::now();

        SocialAccount::withoutGlobalScopes()
            ->where('is_active', true)
            ->where('is_paused', false)
            ->where('needs_reauth', false)
            ->chunkById(50, function ($accounts) use ($now, $budgetGuard, $providerResolver, $drivers, $vectorSearch, $tenantContext): void {
                foreach ($accounts as $account) {
                    $tenantContext->set($account->user_id);

                    try {
                        $this->processAccount($account, $now, $budgetGuard, $providerResolver, $drivers, $vectorSearch);
                    } finally {
                        $tenantContext->clear();
                    }
                }
            });
    }

    protected function processAccount(
        SocialAccount $account,
        CarbonImmutable $now,
        AiBudgetGuard $budgetGuard,
        AiProviderResolver $providerResolver,
        PlatformDriverManager $drivers,
        VectorSearchService $vectorSearch,
    ): void {
        $cap = $account->settings->ai_monthly_spend_cap_usd;
        if ($cap > 0 && $budgetGuard->monthlySpend($account) >= $cap) {
            return;
        }

        $dailyLimit = $account->settings->daily_new_post_limit;
        if ($dailyLimit <= 0) {
            return;
        }

        $todayCount = SocialPost::query()
            ->where('social_account_id', $account->id)
            ->where(function ($q) use ($now): void {
                $q->where(function ($q2) use ($now): void {
                    $q2->whereIn('state', [PendingApproval::$name, Scheduled::$name])
                        ->where('created_at', '>=', $now->startOfDay());
                })->orWhere(function ($q2) use ($now): void {
                    $q2->where('state', Published::$name)
                        ->where('published_at', '>=', $now->startOfDay());
                });
            })
            ->count();

        if ($todayCount >= $dailyLimit) {
            return;
        }

        $minAgeDays = $account->settings->evergreen_recycle_min_age_days;
        $ageCutoff = $now->subDays($minAgeDays);

        $recycledIds = SocialPost::query()
            ->where('social_account_id', $account->id)
            ->whereNotNull('recycled_from_post_id')
            ->pluck('recycled_from_post_id')
            ->all();

        $candidates = SocialPost::query()
            ->where('social_account_id', $account->id)
            ->where('state', Published::$name)
            ->whereNotNull('published_at')
            ->where('published_at', '<=', $ageCutoff)
            ->when($recycledIds !== [], fn ($q) => $q->whereNotIn('id', $recycledIds))
            ->get();

        if ($candidates->isEmpty()) {
            return;
        }

        $scored = $candidates->map(function (SocialPost $post): array {
            $latest = PostMetricSnapshot::query()
                ->where('social_post_id', $post->id)
                ->latest('captured_at')
                ->first();

            return [
                'post' => $post,
                'rate' => $latest !== null ? $latest->engagement_rate : -1.0,
            ];
        })->filter(fn (array $item): bool => $item['rate'] >= 0.0)
            ->sortByDesc('rate')
            ->values();

        if ($scored->isEmpty()) {
            return;
        }

        $topCount = max(1, (int) ceil($scored->count() * 0.25));
        $topQuartile = $scored->take($topCount);

        $recentCutoff = $now->subDays(45);
        $selected = null;

        foreach ($topQuartile as $item) {
            /** @var SocialPost $candidate */
            $candidate = $item['post'];

            if ($candidate->embedding !== null && $candidate->embedding !== []) {
                $recentQuery = SocialPost::query()
                    ->where('social_account_id', $account->id)
                    ->where('id', '!=', $candidate->id)
                    ->whereNotNull('published_at')
                    ->where('published_at', '>=', $recentCutoff);

                $similar = $vectorSearch->similar(
                    $recentQuery,
                    'embedding',
                    $candidate->embedding,
                    minSimilarity: 0.8501,
                    limit: 5,
                );

                if ($similar->isNotEmpty()) {
                    continue;
                }
            }

            $selected = $candidate;
            break;
        }

        if ($selected === null) {
            return;
        }

        $capabilities = $drivers->driver($account->platform)->capabilities();
        $maxChars = min(
            $account->settings->post_max_characters,
            $capabilities->maxPostCharacters,
        );

        $prompt = "Original post (published {$selected->published_at?->toDateString()}):\n{$selected->body}";

        $response = $providerResolver->withAccountProvider(
            $account,
            fn (?string $provider) => (new EvergreenRefreshAgent($account, $maxChars))
                ->prompt($prompt, provider: $provider),
        );

        $body = Str::limit(trim((string) ($response['body'] ?? '')), $maxChars, '');
        if ($body === '') {
            return;
        }

        $recycled = SocialPost::create([
            'user_id' => $account->user_id,
            'social_account_id' => $account->id,
            'origin' => 'evergreen_recycle',
            'state' => PendingApproval::$name,
            'pillar_format' => $selected->pillar_format,
            'language' => $selected->language,
            'body' => $body,
            'first_comment_url' => $selected->first_comment_url,
            'alt_text' => isset($response['alt_text']) ? (string) $response['alt_text'] : $selected->alt_text,
            'embedding' => $this->embed($body),
            'expires_at' => $now->addHours($account->settings->approval_timeout_hours),
            'idempotency_key' => Str::uuid()->toString(),
            'recycled_from_post_id' => $selected->id,
        ]);

        SendPostApprovalCardJob::dispatch($recycled->id, $account->user_id);
    }

    /**
     * @return array<int, float>|null
     */
    private function embed(string $text): ?array
    {
        try {
            $response = Embeddings::for([$text])->generate();

            return $response->embeddings[0] ?? null;
        } catch (Throwable) {
            return null;
        }
    }
}
