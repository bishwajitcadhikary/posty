<?php

namespace App\Contracts;

use App\Data\OAuthTokenData;
use App\Data\PlatformCapabilitiesData;
use App\Data\PostMetricsData;
use App\Data\PublishedResourceData;
use App\Data\PublishPostPayload;
use App\Enums\SocialPlatform;
use App\Models\SocialAccount;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

interface SocialPlatformDriver
{
    public function platform(): SocialPlatform;

    public function capabilities(): PlatformCapabilitiesData;

    public function exchangeAndExtendToken(string $accessToken, ?string $refreshToken = null): OAuthTokenData;

    public function refreshToken(SocialAccount $account): OAuthTokenData;

    public function publishPost(SocialAccount $account, PublishPostPayload $payload): PublishedResourceData;

    public function publishReply(SocialAccount $account, string $targetPlatformPostOrCommentId, string $body): PublishedResourceData;

    /**
     * @return Collection<int, array<string, mixed>>
     */
    public function fetchRecentPosts(SocialAccount $account, ?CarbonImmutable $since = null): Collection;

    /**
     * @return Collection<int, array<string, mixed>>
     */
    public function fetchPostComments(SocialAccount $account, string $platformPostId, ?CarbonImmutable $since = null): Collection;

    public function fetchPostMetrics(SocialAccount $account, string $platformPostId): PostMetricsData;
}
