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
use App\Services\Social\Connectors\ThreadsConnector;
use App\Services\Social\Requests\PlatformRequest;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Saloon\Enums\Method;
use Saloon\Http\Auth\TokenAuthenticator;

class ThreadsDriver implements SocialPlatformDriver
{
    public function __construct(
        private readonly ThreadsConnector $connector,
    ) {}

    public function platform(): SocialPlatform
    {
        return SocialPlatform::Threads;
    }

    public function capabilities(): PlatformCapabilitiesData
    {
        return new PlatformCapabilitiesData(
            maxPostCharacters: 500,
            maxReplyCharacters: 500,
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
            '/access_token',
            queryParams: [
                'grant_type' => 'th_exchange_token',
                'client_secret' => (string) config('services.threads.client_secret'),
                'access_token' => $accessToken,
            ],
        ));

        if ($response->failed()) {
            throw SocialPlatformException::permanentAuthFailure('Threads token exchange failed: '.$response->body(), $response->status());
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
        $response = $this->connector->send(new PlatformRequest(
            Method::GET,
            '/refresh_access_token',
            queryParams: [
                'grant_type' => 'th_refresh_token',
                'access_token' => $account->access_token,
            ],
        ));

        if ($response->failed()) {
            $status = $response->status();
            if ($status === 400 || $status === 401) {
                throw SocialPlatformException::permanentAuthFailure('Threads token refresh rejected: '.$response->body(), $status);
            }

            throw new SocialPlatformException('Threads token refresh failed: '.$response->body(), code: $status);
        }

        /** @var array{access_token: string, expires_in?: int} $data */
        $data = $response->json();

        return new OAuthTokenData(
            accessToken: $data['access_token'],
            refreshToken: $account->refresh_token,
            expiresAt: isset($data['expires_in'])
                ? CarbonImmutable::now()->addSeconds((int) $data['expires_in'])
                : CarbonImmutable::now()->addDays(60),
        );
    }

    public function publishPost(SocialAccount $account, PublishPostPayload $payload): PublishedResourceData
    {
        $this->connector->authenticate(new TokenAuthenticator($account->access_token));

        $containerPayload = [
            'media_type' => $payload->mediaUrls !== [] ? 'IMAGE' : 'TEXT',
            'text' => $payload->body,
        ];

        if ($payload->mediaUrls !== []) {
            $containerPayload['image_url'] = $payload->mediaUrls[0];
            if ($payload->altText !== null) {
                $containerPayload['alt_text'] = $payload->altText;
            }
        }

        $containerResponse = $this->connector->send(
            PlatformRequest::json(Method::POST, "/{$account->platform_account_id}/threads", $containerPayload),
        );

        if ($containerResponse->failed()) {
            throw new SocialPlatformException('Threads container creation failed: '.$containerResponse->body(), code: $containerResponse->status());
        }

        $creationId = (string) $containerResponse->json('id');

        if ($payload->mediaUrls !== []) {
            $this->waitForContainer($creationId);
        }

        $publishResponse = $this->connector->send(
            PlatformRequest::json(Method::POST, "/{$account->platform_account_id}/threads_publish", [
                'creation_id' => $creationId,
            ]),
        );

        if ($publishResponse->failed()) {
            throw new SocialPlatformException('Threads publish failed: '.$publishResponse->body(), code: $publishResponse->status());
        }

        $platformId = (string) $publishResponse->json('id');

        return new PublishedResourceData(
            platformId: $platformId,
            permalink: "https://www.threads.net/@{$account->handle}/post/{$platformId}",
            publishedAt: CarbonImmutable::now(),
        );
    }

    public function publishReply(SocialAccount $account, string $targetPlatformPostOrCommentId, string $body): PublishedResourceData
    {
        $this->connector->authenticate(new TokenAuthenticator($account->access_token));

        $containerResponse = $this->connector->send(
            PlatformRequest::json(Method::POST, "/{$account->platform_account_id}/threads", [
                'media_type' => 'TEXT',
                'text' => $body,
                'reply_to_id' => $targetPlatformPostOrCommentId,
            ]),
        );

        if ($containerResponse->failed()) {
            throw new SocialPlatformException('Threads reply container failed: '.$containerResponse->body(), code: $containerResponse->status());
        }

        $creationId = (string) $containerResponse->json('id');

        $publishResponse = $this->connector->send(
            PlatformRequest::json(Method::POST, "/{$account->platform_account_id}/threads_publish", [
                'creation_id' => $creationId,
            ]),
        );

        if ($publishResponse->failed()) {
            throw new SocialPlatformException('Threads reply publish failed: '.$publishResponse->body(), code: $publishResponse->status());
        }

        return new PublishedResourceData(
            platformId: (string) $publishResponse->json('id'),
            publishedAt: CarbonImmutable::now(),
        );
    }

    public function fetchRecentPosts(SocialAccount $account, ?CarbonImmutable $since = null): Collection
    {
        $this->connector->authenticate(new TokenAuthenticator($account->access_token));

        $response = $this->connector->send(new PlatformRequest(
            Method::GET,
            "/{$account->platform_account_id}/threads",
            queryParams: array_filter([
                'fields' => 'id,text,timestamp,permalink,media_type',
                'since' => $since?->timestamp,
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
            "/{$platformPostId}/replies",
            queryParams: [
                'fields' => 'id,text,username,timestamp,replied_to,root_post',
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
                'metric' => 'views,likes,replies,reposts',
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
            impressions: (int) ($metrics['views'] ?? 0),
            likes: (int) ($metrics['likes'] ?? 0),
            replies: (int) ($metrics['replies'] ?? 0),
            reposts: (int) ($metrics['reposts'] ?? 0),
            capturedAt: CarbonImmutable::now(),
        );
    }

    private function waitForContainer(string $creationId): void
    {
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $statusResponse = $this->connector->send(new PlatformRequest(
                Method::GET,
                "/{$creationId}",
                queryParams: ['fields' => 'status'],
            ));

            $status = (string) $statusResponse->json('status');

            if ($status === 'FINISHED' || $status === '') {
                return;
            }

            if ($status === 'ERROR') {
                throw new SocialPlatformException("Threads media container [{$creationId}] errored.");
            }
        }
    }
}
