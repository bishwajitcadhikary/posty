<?php

namespace App\Services\Social\Drivers;

use App\Contracts\SocialPlatformDriver;
use App\Data\OAuthTokenData;
use App\Data\PlatformCapabilitiesData;
use App\Data\PostMetricsData;
use App\Data\PublishedResourceData;
use App\Data\PublishPostPayload;
use App\Enums\SocialPlatform;
use App\Exceptions\SocialPlatformException;
use App\Models\SocialAccount;
use App\Services\Social\Connectors\FacebookConnector;
use App\Services\Social\Requests\PlatformRequest;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Saloon\Enums\Method;
use Saloon\Http\Auth\TokenAuthenticator;

class FacebookDriver implements SocialPlatformDriver
{
    public function __construct(
        private readonly FacebookConnector $connector,
    ) {}

    public function platform(): SocialPlatform
    {
        return SocialPlatform::Facebook;
    }

    public function capabilities(): PlatformCapabilitiesData
    {
        return new PlatformCapabilitiesData(
            maxPostCharacters: 2000,
            maxReplyCharacters: 2000,
            supportsRealTimeWebhooks: true,
            supportsFirstComment: true,
            supportsMedia: true,
            requiresPublicMediaUrl: true,
            supportsNestedReplies: true,
        );
    }

    public function exchangeAndExtendToken(string $accessToken, ?string $refreshToken = null): OAuthTokenData
    {
        $response = $this->connector->send(new PlatformRequest(
            Method::GET,
            '/oauth/access_token',
            queryParams: [
                'grant_type' => 'fb_exchange_token',
                'client_id' => (string) config('services.facebook.client_id'),
                'client_secret' => (string) config('services.facebook.client_secret'),
                'fb_exchange_token' => $accessToken,
            ],
        ));

        if ($response->failed()) {
            throw SocialPlatformException::permanentAuthFailure('Facebook token exchange failed: '.$response->body(), $response->status());
        }

        /** @var array{access_token: string, expires_in?: int} $data */
        $data = $response->json();

        return new OAuthTokenData(
            accessToken: $data['access_token'],
            refreshToken: $refreshToken,
            expiresAt: isset($data['expires_in'])
                ? CarbonImmutable::now()->addSeconds((int) $data['expires_in'])
                : CarbonImmutable::now()->addDays(60),
        );
    }

    public function refreshToken(SocialAccount $account): OAuthTokenData
    {
        return $this->exchangeAndExtendToken($account->access_token, $account->refresh_token);
    }

    /**
     * @return Collection<int, array{id: string, name: string, access_token: string}>
     */
    public function listOwnedPages(string $userAccessToken): Collection
    {
        $this->connector->authenticate(new TokenAuthenticator($userAccessToken));

        $response = $this->connector->send(new PlatformRequest(
            Method::GET,
            '/me/accounts',
            queryParams: ['fields' => 'id,name,access_token'],
        ));

        if ($response->failed()) {
            return collect();
        }

        /** @var array<int, array{id: string, name: string, access_token: string}> $pages */
        $pages = $response->json('data') ?? [];

        return collect($pages);
    }

    public function publishPost(SocialAccount $account, PublishPostPayload $payload): PublishedResourceData
    {
        $this->connector->authenticate(new TokenAuthenticator($account->access_token));

        $endpoint = $payload->mediaUrls !== []
            ? "/{$account->platform_account_id}/photos"
            : "/{$account->platform_account_id}/feed";

        $body = $payload->mediaUrls !== []
            ? ['url' => $payload->mediaUrls[0], 'caption' => $payload->body]
            : ['message' => $payload->body];

        $response = $this->connector->send(
            PlatformRequest::json(Method::POST, $endpoint, $body),
        );

        if ($response->failed()) {
            throw new SocialPlatformException('Facebook publish failed: '.$response->body(), code: $response->status());
        }

        return new PublishedResourceData(
            platformId: (string) $response->json('id'),
            publishedAt: CarbonImmutable::now(),
        );
    }

    public function publishReply(SocialAccount $account, string $targetPlatformPostOrCommentId, string $body): PublishedResourceData
    {
        $this->connector->authenticate(new TokenAuthenticator($account->access_token));

        $response = $this->connector->send(
            PlatformRequest::json(Method::POST, "/{$targetPlatformPostOrCommentId}/comments", [
                'message' => $body,
            ]),
        );

        if ($response->failed()) {
            throw new SocialPlatformException('Facebook reply failed: '.$response->body(), code: $response->status());
        }

        return new PublishedResourceData(
            platformId: (string) $response->json('id'),
            publishedAt: CarbonImmutable::now(),
        );
    }

    public function fetchRecentPosts(SocialAccount $account, ?CarbonImmutable $since = null): Collection
    {
        $this->connector->authenticate(new TokenAuthenticator($account->access_token));

        $response = $this->connector->send(new PlatformRequest(
            Method::GET,
            "/{$account->platform_account_id}/posts",
            queryParams: ['fields' => 'id,message,created_time,permalink_url'],
        ));

        if ($response->failed()) {
            return collect();
        }

        /** @var array<int, array<string, mixed>> $items */
        $items = $response->json('data') ?? [];

        return collect($items);
    }

    public function fetchPostComments(SocialAccount $account, string $platformPostId, ?CarbonImmutable $since = null): Collection
    {
        $this->connector->authenticate(new TokenAuthenticator($account->access_token));

        $response = $this->connector->send(new PlatformRequest(
            Method::GET,
            "/{$platformPostId}/comments",
            queryParams: ['fields' => 'id,message,from,created_time,parent'],
        ));

        if ($response->failed()) {
            return collect();
        }

        /** @var array<int, array<string, mixed>> $items */
        $items = $response->json('data') ?? [];

        return collect($items);
    }

    public function fetchPostMetrics(SocialAccount $account, string $platformPostId): PostMetricsData
    {
        $this->connector->authenticate(new TokenAuthenticator($account->access_token));

        $response = $this->connector->send(new PlatformRequest(
            Method::GET,
            "/{$platformPostId}",
            queryParams: ['fields' => 'shares,reactions.summary(total_count),comments.summary(total_count)'],
        ));

        if ($response->failed()) {
            return new PostMetricsData(capturedAt: CarbonImmutable::now());
        }

        return new PostMetricsData(
            likes: (int) ($response->json('reactions.summary.total_count') ?? 0),
            replies: (int) ($response->json('comments.summary.total_count') ?? 0),
            reposts: (int) ($response->json('shares.count') ?? 0),
            capturedAt: CarbonImmutable::now(),
        );
    }
}
