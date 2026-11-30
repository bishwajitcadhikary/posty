<?php

namespace App\Jobs;

use App\Ai\Agents\TopicDiscoveryAgent;
use App\Contracts\TopicSourceFetcher;
use App\Jobs\Middleware\HydrateTenantContext;
use App\Models\ContentSource;
use App\Models\DiscoveredTopic;
use App\Models\SocialAccount;
use App\Models\SocialPost;
use App\Services\Ai\AiProviderResolver;
use App\Services\Discovery\Fetchers\NewsApiFetcher;
use App\Services\Discovery\Fetchers\RssNewsletterFetcher;
use App\Services\Discovery\Fetchers\SubredditFetcher;
use App\Services\Discovery\Fetchers\TopicKeywordFetcher;
use App\Services\Discovery\UrlCanonicalizer;
use App\Services\Vector\VectorSearchService;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Laravel\Ai\Embeddings;
use Throwable;

class DiscoverAccountTopicsJob implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly int $socialAccountId,
        public readonly int $userId,
    ) {
        $this->onQueue('discovery');
    }

    /**
     * @return array<int, object>
     */
    public function middleware(): array
    {
        return [new HydrateTenantContext];
    }

    public function handle(
        UrlCanonicalizer $canonicalizer,
        VectorSearchService $vectorSearch,
        AiProviderResolver $resolver,
    ): void {
        $account = SocialAccount::query()->find($this->socialAccountId);

        if ($account === null || ! $account->is_active || $account->is_paused) {
            return;
        }

        $sources = ContentSource::query()
            ->where('social_account_id', $account->id)
            ->where('is_active', true)
            ->get();

        foreach ($sources as $source) {
            $fetcher = $this->resolveFetcher($source->type);
            $candidates = $fetcher->fetch($source);

            foreach ($candidates as $candidate) {
                $canonicalUrl = $canonicalizer->canonicalize($candidate->url);
                $urlHash = hash('sha256', $canonicalUrl);

                // Stage 1: Exact canonical URL hash deduplication
                $existsByUrl = DiscoveredTopic::query()
                    ->where('social_account_id', $account->id)
                    ->where('canonical_url_hash', $urlHash)
                    ->exists();

                if ($existsByUrl) {
                    continue;
                }

                // Stage 2: Semantic vector deduplication
                $vector = $this->generateEmbedding($candidate->title."\n".$candidate->summary);
                $isSemanticDuplicate = false;

                if ($vector !== null) {
                    $similarTopic = $vectorSearch->similar(
                        DiscoveredTopic::query()
                            ->where('social_account_id', $account->id)
                            ->where('created_at', '>=', CarbonImmutable::now()->subDays(14)),
                        'embedding',
                        $vector,
                        minSimilarity: 0.82,
                        limit: 1,
                    );

                    $similarPost = $vectorSearch->similar(
                        SocialPost::query()
                            ->where('social_account_id', $account->id)
                            ->where('created_at', '>=', CarbonImmutable::now()->subDays(45)),
                        'embedding',
                        $vector,
                        minSimilarity: 0.82,
                        limit: 1,
                    );

                    $isSemanticDuplicate = $similarTopic->isNotEmpty() || $similarPost->isNotEmpty();
                }

                if ($isSemanticDuplicate) {
                    DiscoveredTopic::create([
                        'user_id' => $account->user_id,
                        'social_account_id' => $account->id,
                        'content_source_id' => $source->id,
                        'canonical_url_hash' => $urlHash,
                        'url' => $canonicalUrl,
                        'title' => $candidate->title,
                        'summary' => $candidate->summary,
                        'raw_excerpt' => $candidate->rawExcerpt,
                        'status' => 'duplicate',
                        'embedding' => $vector,
                        'published_at' => $candidate->publishedAt,
                    ]);

                    continue;
                }

                $scoreResponse = $resolver->withAccountProvider(
                    $account,
                    fn (?string $provider) => (new TopicDiscoveryAgent($account))->prompt(
                        "Title: {$candidate->title}\nSummary: {$candidate->summary}\nURL: {$canonicalUrl}",
                        provider: $provider,
                    ),
                );

                DiscoveredTopic::create([
                    'user_id' => $account->user_id,
                    'social_account_id' => $account->id,
                    'content_source_id' => $source->id,
                    'canonical_url_hash' => $urlHash,
                    'url' => $canonicalUrl,
                    'title' => $candidate->title,
                    'summary' => $candidate->summary,
                    'raw_excerpt' => $candidate->rawExcerpt,
                    'relevance_score' => (float) ($scoreResponse['relevance_score'] ?? 0.5),
                    'proposed_angle' => (string) ($scoreResponse['proposed_angle'] ?? ''),
                    'status' => 'queued',
                    'embedding' => $vector,
                    'published_at' => $candidate->publishedAt,
                ]);
            }
        }
    }

    private function resolveFetcher(string $type): TopicSourceFetcher
    {
        return match ($type) {
            'subreddit' => app(SubredditFetcher::class),
            'news_api' => app(NewsApiFetcher::class),
            'topic_keyword' => app(TopicKeywordFetcher::class),
            default => app(RssNewsletterFetcher::class),
        };
    }

    /**
     * @return array<int, float>|null
     */
    private function generateEmbedding(string $text): ?array
    {
        try {
            $response = Embeddings::for([$text])->generate();
            $vector = $response->embeddings[0] ?? null;

            return is_array($vector) ? array_map('floatval', $vector) : null;
        } catch (Throwable) {
            return null;
        }
    }
}
