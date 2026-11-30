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
use App\Services\Social\Connectors\XConnector;
use App\Services\Social\Requests\PlatformRequest;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Saloon\Enums\Method;
use Saloon\Http\Auth\TokenAuthenticator;

class XDriver implements SocialPlatformDriver
{
    public function __construct(
        private readonly XConnector $connector,
    ) {}

    public function platform(): SocialPlatform
    {
        return SocialPlatform::X;
    }

    public function capabilities(): PlatformCapabilitiesData
    {
        return new PlatformCapabilitiesData(
            maxPostCharacters: 280,
            maxReplyCharacters: 280,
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
            expiresAt: CarbonImmutable::now()->addHours(2),
        );
    }

    public function refreshToken(SocialAccount $account): OAuthTokenData
    {
        if (empty($account->refresh_token)) {
            throw SocialPlatformException::permanentAuthFailure('X account has no refresh token.');
        }

        $basicAuth = base64_encode(
            config('services.x.client_id').':'.config('services.x.client_secret')
        );

        $response = $this->connector->send(PlatformRequest::form(
            Method::POST,
            '/oauth2/token',
            payload: [
                'grant_type' => 'refresh_token',
                'refresh_token' => $account->refresh_token,
            ],
            headerParams: [
                'Authorization' => "Basic {$basicAuth}",
            ],
        ));

        if ($response->failed()) {
            $status = $response->status();
            if ($status === 400 || $status === 401) {
                throw SocialPlatformException::permanentAuthFailure('X token refresh rejected: '.$response->body(), $status);
            }

            throw new SocialPlatformException('X token refresh failed: '.$response->body(), code: $status);
        }

        /** @var array{access_token: string, refresh_token?: string, expires_in?: int} $data */
        $data = $response->json();

        return new OAuthTokenData(
            accessToken: $data['access_token'],
            refreshToken: $data['refresh_token'] ?? $account->refresh_token,
            expiresAt: CarbonImmutable::now()->addSeconds((int) ($data['expires_in'] ?? 7200)),
        );
    }

    public function publishPost(SocialAccount $account, PublishPostPayload $payload): PublishedResourceData
    {
        $this->connector->authenticate(new TokenAuthenticator($account->access_token));

        $response = $this->connector->send(
            PlatformRequest::json(Method::POST, '/tweets', [
                'text' => $payload->body,
            ]),
        );

        if ($response->failed()) {
            throw new SocialPlatformException('X publish failed: '.$response->body(), code: $response->status());
        }

        $tweetId = (string) $response->json('data.id');

        return new PublishedResourceData(
            platformId: $tweetId,
            permalink: "https://x.com/{$account->handle}/status/{$tweetId}",
            publishedAt: CarbonImmutable::now(),
        );
    }

    public function publishReply(SocialAccount $account, string $targetPlatformPostOrCommentId, string $body): PublishedResourceData
    {
        $this->connector->authenticate(new TokenAuthenticator($account->access_token));

        $response = $this->connector->send(
            PlatformRequest::json(Method::POST, '/tweets', [
                'text' => $body,
                'reply' => [
                    'in_reply_to_tweet_id' => $targetPlatformPostOrCommentId,
                ],
            ]),
        );

        if ($response->failed()) {
            throw new SocialPlatformException('X reply failed: '.$response->body(), code: $response->status());
        }

        $tweetId = (string) $response->json('data.id');

        return new PublishedResourceData(
            platformId: $tweetId,
            permalink: "https://x.com/{$account->handle}/status/{$tweetId}",
            publishedAt: CarbonImmutable::now(),
        );
    }

    public function fetchRecentPosts(SocialAccount $account, ?CarbonImmutable $since = null): Collection
    {
        $this->connector->authenticate(new TokenAuthenticator($account->access_token));

        $response = $this->connector->send(new PlatformRequest(
            Method::GET,
            "/{$account->platform_account_id}/tweets",
            queryParams: array_filter([
                'tweet.fields' => 'created_at,public_metrics,conversation_id',
                'start_time' => $since?->toIso8601String(),
            ]),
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
            '/tweets/search/recent',
            queryParams: array_filter([
                'query' => "conversation_id:{$platformPostId}",
                'tweet.fields' => 'author_id,created_at,in_reply_to_user_id,referenced_tweets',
                'expansions' => 'author_id',
                'start_time' => $since?->toIso8601String(),
            ]),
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
            "/tweets/{$platformPostId}",
            queryParams: ['tweet.fields' => 'public_metrics'],
        ));

        if ($response->failed()) {
            return new PostMetricsData(capturedAt: CarbonImmutable::now());
        }

        /** @var array{impression_count?: int, like_count?: int, reply_count?: int, retweet_count?: int} $metrics */
        $metrics = $response->json('data.public_metrics') ?? [];

        return new PostMetricsData(
            impressions: (int) ($metrics['impression_count'] ?? 0),
            likes: (int) ($metrics['like_count'] ?? 0),
            replies: (int) ($metrics['reply_count'] ?? 0),
            reposts: (int) ($metrics['retweet_count'] ?? 0),
            capturedAt: CarbonImmutable::now(),
        );
    }
}
