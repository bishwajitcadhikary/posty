<?php

namespace App\Data;

use App\Enums\SocialPlatform;
use Carbon\CarbonImmutable;
use Spatie\LaravelData\Data;

class InboundCommentEventData extends Data
{
    /**
     * @param  array<string, mixed>  $rawPayload
     */
    public function __construct(
        public SocialPlatform $platform,
        public string $platformAccountId,
        public string $platformPostId,
        public string $platformCommentId,
        public string $commenterPlatformUserId,
        public string $commenterHandle,
        public string $commenterDisplayName,
        public string $body,
        public CarbonImmutable $commentedAt,
        public ?string $parentPlatformCommentId = null,
        public ?string $commenterProfileUrl = null,
        public array $rawPayload = [],
    ) {}
}
