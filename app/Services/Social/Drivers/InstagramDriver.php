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
use App\Services\Social\Connectors\InstagramConnector;
use App\Services\Social\Requests\PlatformRequest;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Saloon\Enums\Method;
use Saloon\Http\Auth\TokenAuthenticator;

class InstagramDriver implements SocialPlatformDriver
{
    public function __construct(
        private readonly InstagramConnector $connector,
    ) {}

    public function platform(): SocialPlatform
    {
        return SocialPlatform::Instagram;
    }

    public function capabilities(): PlatformCapabilitiesData
    {
        return new PlatformCapabilitiesData(
            maxPostCharacters: 2200,
            maxReplyCharacters: 1000,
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
                'client_id' => (string) config('services.instagram.client_id'),
                'client_secret' => (string) config('services.instagram.client_secret'),
                'fb_exchange_token' => $accessToken,
            ],
        ));

        if ($response->failed()) {
            throw SocialPlatformException::permanentAuthFailure('Instagram token exchange failed: '.$response->body(), $response->status());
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

    public function publishPost(SocialAccount $account, PublishPostPayload $payload): PublishedResourceData
    {
        $this->connector->authenticate(new TokenAuthenticator($account->access_token));

        $containerPayload = [
            'caption' => $payload->body,
            'image_url' => $payload->mediaUrls[0] ?? '',
        ];

        $containerResponse = $this->connector->send(
            PlatformRequest::json(Method::POST, "/{$account->platform_account_id}/media", $containerPayload),
        );

        if ($containerResponse->failed()) {
            throw new SocialPlatformException('Instagram media container failed: '.$containerResponse->body(), code: $containerResponse->status());
        }

        $creationId = (string) $containerResponse->json('id');

        $publishResponse = $this->connector->send(
            PlatformRequest::json(Method::POST, "/{$account->platform_account_id}/media_publish", [
                'creation_id' => $creationId,
            ]),
        );

        if ($publishResponse->failed()) {
            throw new SocialPlatformException('Instagram publish failed: '.$publishResponse->body(), code: $publishResponse->status());
        }

        return new PublishedResourceData(
            platformId: (string) $publishResponse->json('id'),
            publishedAt: CarbonImmutable::now(),
        );
    }

    public function publishReply(SocialAccount $account, string $targetPlatformPostOrCommentId, string $body): PublishedResourceData
    {
        $this->connector->authenticate(new TokenAuthenticator($account->access_token));

        $endpoint = str_contains($targetPlatformPostOrCommentId, '_comment_')
            ? "/{$targetPlatformPostOrCommentId}/replies"
            : "/{$targetPlatformPostOrCommentId}/comments";

        $response = $this->connector->send(
            PlatformRequest::json(Method::POST, $endpoint, ['message' => $body]),
        );

        if ($response->failed()) {
            throw new SocialPlatformException('Instagram reply failed: '.$response->body(), code: $response->status());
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
            "/{$account->platform_account_id}/media",
            queryParams: [
                'fields' => 'id,caption,timestamp,permalink,media_type',
            ],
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
            queryParams: [
                'fields' => 'id,text,username,timestamp,parent_id',
            ],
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
            "/{$platformPostId}/insights",
            queryParams: [
                'metric' => 'impressions,likes,comments,shares',
            ],
        ));

        if ($response->failed()) {
            return new PostMetricsData(capturedAt: CarbonImmutable::now());
        }

        /** @var array<int, array{name: string, values?: array<int, array{value?: int}>}> $data */
        $data = $response->json('data') ?? [];
        $metrics = collect($data)->mapWithKeys(fn (array $item): array => [
            $item['name'] => (int) ($item['values'][0]['value'] ?? 0),
        ]);

        return new PostMetricsData(
            impressions: (int) ($metrics['impressions'] ?? 0),
            likes: (int) ($metrics['likes'] ?? 0),
            replies: (int) ($metrics['comments'] ?? 0),
            reposts: (int) ($metrics['shares'] ?? 0),
            capturedAt: CarbonImmutable::now(),
        );
    }
}
