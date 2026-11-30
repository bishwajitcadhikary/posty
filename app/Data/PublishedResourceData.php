<?php

namespace App\Data;

use Carbon\CarbonImmutable;
use Spatie\LaravelData\Data;

class PublishedResourceData extends Data
{
    public function __construct(
        public string $platformId,
        public ?string $permalink = null,
        public ?CarbonImmutable $publishedAt = null,
    ) {}
}
