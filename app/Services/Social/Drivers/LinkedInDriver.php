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
use App\Services\Social\Connectors\LinkedInConnector;
use App\Services\Social\Requests\PlatformRequest;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Saloon\Enums\Method;
use Saloon\Http\Auth\TokenAuthenticator;

class LinkedInDriver implements SocialPlatformDriver
{
    public function __construct(
        private readonly LinkedInConnector $connector,
    ) {}

    public function platform(): SocialPlatform
    {
        return SocialPlatform::LinkedIn;
    }

    public function capabilities(): PlatformCapabilitiesData
    {
        return new PlatformCapabilitiesData(
            maxPostCharacters: 3000,
            maxReplyCharacters: 1250,
            supportsRealTimeWebhooks: false,
            supportsFirstComment: true,
            supportsMedia: true,
            requiresPublicMediaUrl: false,
            supportsNestedReplies: true,
        );
    }

    public function exchangeAndExtendToken(string $accessToken, ?string $refreshToken = null): OAuthTokenData
    {
        return new OAuthTokenData(
            accessToken: $accessToken,
            refreshToken: $refreshToken,
            expiresAt: CarbonImmutable::now()->addDays(60),
        );
    }

    public function refreshToken(SocialAccount $account): OAuthTokenData
    {
        if (empty($account->refresh_token)) {
            throw SocialPlatformException::permanentAuthFailure('LinkedIn account has no refresh token.');
        }

        $response = Http::asForm()->post('https://www.linkedin.com/oauth/v2/accessToken', [
            'grant_type' => 'refresh_token',
            'refresh_token' => $account->refresh_token,
            'client_id' => (string) config('services.linkedin-openid.client_id'),
            'client_secret' => (string) config('services.linkedin-openid.client_secret'),
        ]);

        if ($response->failed()) {
            $status = $response->status();
            if ($status === 400 || $status === 401) {
                throw SocialPlatformException::permanentAuthFailure('LinkedIn token refresh rejected: '.$response->body(), $status);
            }

            throw new SocialPlatformException('LinkedIn token refresh failed: '.$response->body(), code: $status);
        }

        /** @var array{access_token: string, refresh_token?: string, expires_in?: int} $data */
        $data = $response->json();

        return new OAuthTokenData(
            accessToken: $data['access_token'],
            refreshToken: $data['refresh_token'] ?? $account->refresh_token,
            expiresAt: CarbonImmutable::now()->addSeconds((int) ($data['expires_in'] ?? 5184000)),
        );
    }

    public function publishPost(SocialAccount $account, PublishPostPayload $payload): PublishedResourceData
    {
        $this->connector->authenticate(new TokenAuthenticator($account->access_token));

        $authorUrn = str_starts_with($account->platform_account_id, 'urn:')
            ? $account->platform_account_id
            : "urn:li:person:{$account->platform_account_id}";

        $response = $this->connector->send(
            PlatformRequest::json(Method::POST, '/posts', [
                'author' => $authorUrn,
                'commentary' => $payload->body,
                'visibility' => 'PUBLIC',
                'distribution' => [
                    'feedDistribution' => 'MAIN_FEED',
                ],
                'lifecycleState' => 'PUBLISHED',
            ]),
        );

        if ($response->failed()) {
            throw new SocialPlatformException('LinkedIn publish failed: '.$response->body(), code: $response->status());
        }

        $urn = (string) ($response->header('x-restli-id') ?? $response->json('id') ?? '');

        return new PublishedResourceData(
            platformId: $urn,
            publishedAt: CarbonImmutable::now(),
        );
    }

    public function publishReply(SocialAccount $account, string $targetPlatformPostOrCommentId, string $body): PublishedResourceData
    {
        $this->connector->authenticate(new TokenAuthenticator($account->access_token));

        $actorUrn = str_starts_with($account->platform_account_id, 'urn:')
            ? $account->platform_account_id
            : "urn:li:person:{$account->platform_account_id}";

        $encodedTarget = rawurlencode($targetPlatformPostOrCommentId);

        $response = $this->connector->send(
            PlatformRequest::json(Method::POST, "/socialActions/{$encodedTarget}/comments", [
                'actor' => $actorUrn,
                'message' => ['text' => $body],
            ]),
        );

        if ($response->failed()) {
            throw new SocialPlatformException('LinkedIn reply failed: '.$response->body(), code: $response->status());
        }

        return new PublishedResourceData(
            platformId: (string) ($response->json('id') ?? $response->header('x-restli-id') ?? ''),
            publishedAt: CarbonImmutable::now(),
        );
    }

    public function fetchRecentPosts(SocialAccount $account, ?CarbonImmutable $since = null): Collection
    {
        return collect();
    }

    public function fetchPostComments(SocialAccount $account, string $platformPostId, ?CarbonImmutable $since = null): Collection
    {
        $this->connector->authenticate(new TokenAuthenticator($account->access_token));
        $encoded = rawurlencode($platformPostId);

        $response = $this->connector->send(new PlatformRequest(
            Method::GET,
            "/socialActions/{$encoded}/comments",
        ));

        if ($response->failed()) {
            return collect();
        }

        /** @var array<int, array<string, mixed>> $items */
        $items = $response->json('elements') ?? [];

        return collect($items);
    }

    public function fetchPostMetrics(SocialAccount $account, string $platformPostId): PostMetricsData
    {
        return new PostMetricsData(capturedAt: CarbonImmutable::now());
    }
}
