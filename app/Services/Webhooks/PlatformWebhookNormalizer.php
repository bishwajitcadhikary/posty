<?php

namespace App\Services\Webhooks;

use App\Data\InboundCommentEventData;
use App\Enums\SocialPlatform;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

class PlatformWebhookNormalizer
{
    /**
     * @param  array<string, mixed>  $payload
     * @return Collection<int, InboundCommentEventData>
     */
    public function normalize(string $platformName, array $payload): Collection
    {
        $platform = SocialPlatform::tryFrom($platformName);

        if ($platform === null) {
            return collect();
        }

        return match ($platform) {
            SocialPlatform::Threads => $this->normalizeThreads($payload),
            SocialPlatform::Instagram => $this->normalizeInstagram($payload),
            SocialPlatform::Facebook => $this->normalizeFacebook($payload),
            SocialPlatform::X => $this->normalizeX($payload),
            SocialPlatform::LinkedIn => $this->normalizeLinkedIn($payload),
        };
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return Collection<int, InboundCommentEventData>
     */
    private function normalizeThreads(array $payload): Collection
    {
        $events = collect();

        /** @var array<int, array<string, mixed>> $entries */
        $entries = $payload['entry'] ?? [];

        foreach ($entries as $entry) {
            $accountId = (string) ($entry['id'] ?? '');
            /** @var array<int, array<string, mixed>> $changes */
            $changes = $entry['changes'] ?? [];

            foreach ($changes as $change) {
                $value = $change['value'] ?? [];
                if (! is_array($value) || empty($value['id']) || empty($value['text'])) {
                    continue;
                }

                $events->push(new InboundCommentEventData(
                    platform: SocialPlatform::Threads,
                    platformAccountId: $accountId,
                    platformPostId: (string) ($value['root_post']['id'] ?? $value['replied_to']['id'] ?? $value['post_id'] ?? ''),
                    platformCommentId: (string) $value['id'],
                    commenterPlatformUserId: (string) ($value['from']['id'] ?? $value['user_id'] ?? $value['username'] ?? ''),
                    commenterHandle: (string) ($value['username'] ?? $value['from']['username'] ?? 'unknown'),
                    commenterDisplayName: (string) ($value['from']['name'] ?? $value['username'] ?? 'Unknown'),
                    body: (string) $value['text'],
                    commentedAt: isset($value['timestamp'])
                        ? CarbonImmutable::parse((string) $value['timestamp'])
                        : CarbonImmutable::now(),
                    parentPlatformCommentId: isset($value['replied_to']['id']) && $value['replied_to']['id'] !== ($value['root_post']['id'] ?? null)
                        ? (string) $value['replied_to']['id']
                        : null,
                    rawPayload: $value,
                ));
            }
        }

        return $events;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return Collection<int, InboundCommentEventData>
     */
    private function normalizeInstagram(array $payload): Collection
    {
        $events = collect();

        /** @var array<int, array<string, mixed>> $entries */
        $entries = $payload['entry'] ?? [];

        foreach ($entries as $entry) {
            $accountId = (string) ($entry['id'] ?? '');
            /** @var array<int, array<string, mixed>> $changes */
            $changes = $entry['changes'] ?? [];

            foreach ($changes as $change) {
                $value = $change['value'] ?? [];
                if (($change['field'] ?? '') !== 'comments' || ! is_array($value) || empty($value['id'])) {
                    continue;
                }

                $events->push(new InboundCommentEventData(
                    platform: SocialPlatform::Instagram,
                    platformAccountId: $accountId,
                    platformPostId: (string) ($value['media']['id'] ?? ''),
                    platformCommentId: (string) $value['id'],
                    commenterPlatformUserId: (string) ($value['from']['id'] ?? ''),
                    commenterHandle: (string) ($value['from']['username'] ?? 'unknown'),
                    commenterDisplayName: (string) ($value['from']['username'] ?? 'Unknown'),
                    body: (string) ($value['text'] ?? ''),
                    commentedAt: CarbonImmutable::now(),
                    parentPlatformCommentId: isset($value['parent_id']) ? (string) $value['parent_id'] : null,
                    rawPayload: $value,
                ));
            }
        }

        return $events;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return Collection<int, InboundCommentEventData>
     */
    private function normalizeFacebook(array $payload): Collection
    {
        $events = collect();

        /** @var array<int, array<string, mixed>> $entries */
        $entries = $payload['entry'] ?? [];

        foreach ($entries as $entry) {
            $accountId = (string) ($entry['id'] ?? '');
            /** @var array<int, array<string, mixed>> $changes */
            $changes = $entry['changes'] ?? [];

            foreach ($changes as $change) {
                $value = $change['value'] ?? [];
                if (! is_array($value) || ($value['item'] ?? '') !== 'comment' || empty($value['comment_id'])) {
                    continue;
                }

                $events->push(new InboundCommentEventData(
                    platform: SocialPlatform::Facebook,
                    platformAccountId: $accountId,
                    platformPostId: (string) ($value['post_id'] ?? ''),
                    platformCommentId: (string) $value['comment_id'],
                    commenterPlatformUserId: (string) ($value['from']['id'] ?? ''),
                    commenterHandle: (string) ($value['from']['name'] ?? 'unknown'),
                    commenterDisplayName: (string) ($value['from']['name'] ?? 'Unknown'),
                    body: (string) ($value['message'] ?? ''),
                    commentedAt: isset($value['created_time'])
                        ? CarbonImmutable::createFromTimestamp((int) $value['created_time'])
                        : CarbonImmutable::now(),
                    parentPlatformCommentId: isset($value['parent_id']) && $value['parent_id'] !== ($value['post_id'] ?? null)
                        ? (string) $value['parent_id']
                        : null,
                    rawPayload: $value,
                ));
            }
        }

        return $events;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return Collection<int, InboundCommentEventData>
     */
    private function normalizeX(array $payload): Collection
    {
        $events = collect();
        $accountId = (string) ($payload['for_user_id'] ?? '');

        /** @var array<int, array<string, mixed>> $tweets */
        $tweets = $payload['tweet_create_events'] ?? [];

        foreach ($tweets as $tweet) {
            if (empty($tweet['id_str']) || empty($tweet['in_reply_to_status_id_str'])) {
                continue;
            }

            $events->push(new InboundCommentEventData(
                platform: SocialPlatform::X,
                platformAccountId: $accountId,
                platformPostId: (string) $tweet['in_reply_to_status_id_str'],
                platformCommentId: (string) $tweet['id_str'],
                commenterPlatformUserId: (string) ($tweet['user']['id_str'] ?? ''),
                commenterHandle: (string) ($tweet['user']['screen_name'] ?? 'unknown'),
                commenterDisplayName: (string) ($tweet['user']['name'] ?? 'Unknown'),
                body: (string) ($tweet['text'] ?? ''),
                commentedAt: isset($tweet['created_at'])
                    ? CarbonImmutable::parse((string) $tweet['created_at'])
                    : CarbonImmutable::now(),
                rawPayload: $tweet,
            ));
        }

        return $events;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return Collection<int, InboundCommentEventData>
     */
    private function normalizeLinkedIn(array $payload): Collection
    {
        if (empty($payload['comment']) || empty($payload['object'])) {
            return collect();
        }

        $comment = is_array($payload['comment']) ? $payload['comment'] : [];

        return collect([
            new InboundCommentEventData(
                platform: SocialPlatform::LinkedIn,
                platformAccountId: (string) ($payload['organization'] ?? ''),
                platformPostId: (string) $payload['object'],
                platformCommentId: (string) ($comment['id'] ?? ''),
                commenterPlatformUserId: (string) ($comment['actor'] ?? ''),
                commenterHandle: (string) ($comment['actorName'] ?? 'linkedin-member'),
                commenterDisplayName: (string) ($comment['actorName'] ?? 'LinkedIn Member'),
                body: (string) ($comment['message']['text'] ?? ''),
                commentedAt: CarbonImmutable::now(),
                rawPayload: $payload,
            ),
        ]);
    }
}
