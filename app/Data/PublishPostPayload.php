<?php

namespace App\Data;

use Spatie\LaravelData\Data;

class PublishPostPayload extends Data
{
    /**
     * @param  array<int, string>  $mediaUrls
     */
    public function __construct(
        public string $body,
        public array $mediaUrls = [],
        public ?string $altText = null,
    ) {}
}
