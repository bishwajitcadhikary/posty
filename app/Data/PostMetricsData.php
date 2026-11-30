<?php

namespace App\Data;

use Carbon\CarbonImmutable;
use Spatie\LaravelData\Data;

class PostMetricsData extends Data
{
    public function __construct(
        public int $impressions = 0,
        public int $likes = 0,
        public int $replies = 0,
        public int $reposts = 0,
        public int $linkClicks = 0,
        public ?CarbonImmutable $capturedAt = null,
    ) {}
}
