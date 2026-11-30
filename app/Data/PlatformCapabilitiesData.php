<?php

namespace App\Data;

use Spatie\LaravelData\Data;

class PlatformCapabilitiesData extends Data
{
    public function __construct(
        public int $maxPostCharacters,
        public int $maxReplyCharacters,
        public bool $supportsRealTimeWebhooks,
        public bool $supportsFirstComment,
        public bool $supportsMedia,
        public bool $requiresPublicMediaUrl,
        public bool $supportsNestedReplies,
    ) {}
}
