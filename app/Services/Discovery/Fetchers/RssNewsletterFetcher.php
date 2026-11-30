<?php

namespace App\Services\Discovery\Fetchers;

use App\Contracts\TopicSourceFetcher;
use App\Data\DiscoveredTopicCandidate;
use App\Models\ContentSource;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use SimplePie\SimplePie;

class RssNewsletterFetcher implements TopicSourceFetcher
{
    /**
     * @return Collection<int, DiscoveredTopicCandidate>
     */
    public function fetch(ContentSource $source): Collection
    {
        $headers = [
            'User-Agent' => 'PostyBot/1.0 (+https://posty.app)',
        ];

        if ($source->etag !== null && $source->etag !== '') {
            $headers['If-None-Match'] = $source->etag;
        }

        $response = Http::withHeaders($headers)
            ->timeout(15)
            ->get($source->url_or_query);

        if ($response->status() === 304) {
            $source->update(['last_fetched_at' => CarbonImmutable::now()]);

            return collect();
        }

        if ($response->failed()) {
            return collect();
        }

        $newEtag = $response->header('ETag');
        $source->update([
            'etag' => $newEtag !== '' ? $newEtag : $source->etag,
            'last_fetched_at' => CarbonImmutable::now(),
        ]);

        $feed = new SimplePie;
        $feed->set_raw_data($response->body());
        $feed->enable_cache(false);
        $feed->init();

        $items = $feed->get_items(0, 15) ?: [];

        return collect($items)->map(function ($item): ?DiscoveredTopicCandidate {
            $link = (string) ($item->get_permalink() ?? '');
            $title = trim(strip_tags((string) ($item->get_title() ?? '')));

            if ($link === '' || $title === '') {
                return null;
            }

            $description = trim(strip_tags((string) ($item->get_description() ?? $item->get_content() ?? '')));
            $date = $item->get_date('c');

            return new DiscoveredTopicCandidate(
                url: $link,
                title: $title,
                summary: str($description)->limit(500)->toString(),
                rawExcerpt: str($description)->limit(1200)->toString(),
                publishedAt: $date !== null ? CarbonImmutable::parse($date) : CarbonImmutable::now(),
            );
        })->filter()->values();
    }
}
