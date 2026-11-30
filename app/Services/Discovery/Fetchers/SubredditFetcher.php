<?php

namespace App\Services\Discovery\Fetchers;

use App\Contracts\TopicSourceFetcher;
use App\Data\DiscoveredTopicCandidate;
use App\Models\ContentSource;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;

class SubredditFetcher implements TopicSourceFetcher
{
    /**
     * @return Collection<int, DiscoveredTopicCandidate>
     */
    public function fetch(ContentSource $source): Collection
    {
        $subreddit = ltrim(trim($source->url_or_query), 'r/');
        $url = str_starts_with($source->url_or_query, 'http')
            ? $source->url_or_query
            : "https://www.reddit.com/r/{$subreddit}/hot.json?limit=15";

        $response = Http::withHeaders([
            'User-Agent' => 'PostyDiscovery/1.0',
        ])->timeout(15)->get($url);

        if ($response->failed()) {
            return collect();
        }

        $source->update(['last_fetched_at' => CarbonImmutable::now()]);

        /** @var array<int, array{data?: array<string, mixed>}> $children */
        $children = $response->json('data.children') ?? [];

        return collect($children)->map(function (array $child): ?DiscoveredTopicCandidate {
            $data = $child['data'] ?? [];
            $title = trim((string) ($data['title'] ?? ''));
            $permalink = (string) ($data['permalink'] ?? '');
            $url = (string) ($data['url'] ?? ($permalink !== '' ? "https://www.reddit.com{$permalink}" : ''));

            if ($title === '' || $url === '') {
                return null;
            }

            $selftext = trim((string) ($data['selftext'] ?? ''));

            return new DiscoveredTopicCandidate(
                url: $url,
                title: $title,
                summary: $selftext !== '' ? str($selftext)->limit(500)->toString() : $title,
                rawExcerpt: str($selftext)->limit(1200)->toString(),
                publishedAt: isset($data['created_utc'])
                    ? CarbonImmutable::createFromTimestamp((int) $data['created_utc'])
                    : CarbonImmutable::now(),
            );
        })->filter()->values();
    }
}
