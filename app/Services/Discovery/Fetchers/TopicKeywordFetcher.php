<?php

namespace App\Services\Discovery\Fetchers;

use App\Contracts\TopicSourceFetcher;
use App\Data\DiscoveredTopicCandidate;
use App\Models\ContentSource;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

class TopicKeywordFetcher implements TopicSourceFetcher
{
    /**
     * @return Collection<int, DiscoveredTopicCandidate>
     */
    public function fetch(ContentSource $source): Collection
    {
        $source->update(['last_fetched_at' => CarbonImmutable::now()]);
        $dateSlug = CarbonImmutable::now()->format('Y-m-d');

        return collect([
            new DiscoveredTopicCandidate(
                url: 'topic://'.md5($source->url_or_query.'|'.$dateSlug),
                title: $source->url_or_query,
                summary: "Evergreen niche topic prompt: {$source->url_or_query}",
                rawExcerpt: $source->url_or_query,
                publishedAt: CarbonImmutable::now(),
            ),
        ]);
    }
}
