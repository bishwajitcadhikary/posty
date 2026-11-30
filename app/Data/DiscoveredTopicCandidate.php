<?php

namespace App\Data;

use Carbon\CarbonImmutable;
use Spatie\LaravelData\Data;

class DiscoveredTopicCandidate extends Data
{
    public function __construct(
        public string $url,
        public string $title,
        public string $summary,
        public ?string $rawExcerpt = null,
        public ?CarbonImmutable $publishedAt = null,
    ) {}
}
