<?php

namespace App\Services\Discovery\Fetchers;

use App\Contracts\TopicSourceFetcher;
use App\Data\DiscoveredTopicCandidate;
use App\Models\ContentSource;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;

class NewsApiFetcher implements TopicSourceFetcher
{
    /**
     * @return Collection<int, DiscoveredTopicCandidate>
     */
    public function fetch(ContentSource $source): Collection
    {
        $response = Http::timeout(15)->get($source->url_or_query, $source->config ?? []);

        if ($response->failed()) {
            return collect();
        }

        $source->update(['last_fetched_at' => CarbonImmutable::now()]);

        /** @var array<int, array<string, mixed>> $articles */
        $articles = $response->json('articles') ?? $response->json('results') ?? [];

        return collect($articles)->map(function (array $article): ?DiscoveredTopicCandidate {
            $url = (string) ($article['url'] ?? '');
            $title = trim((string) ($article['title'] ?? ''));

            if ($url === '' || $title === '') {
                return null;
            }

            $summary = trim((string) ($article['description'] ?? $article['content'] ?? $title));

            return new DiscoveredTopicCandidate(
                url: $url,
                title: $title,
                summary: str($summary)->limit(500)->toString(),
                rawExcerpt: str($summary)->limit(1200)->toString(),
                publishedAt: isset($article['publishedAt'])
                    ? CarbonImmutable::parse((string) $article['publishedAt'])
                    : CarbonImmutable::now(),
            );
        })->filter()->values();
    }
}
