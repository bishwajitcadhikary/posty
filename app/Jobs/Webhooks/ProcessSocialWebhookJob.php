<?php

namespace App\Jobs\Webhooks;

use App\Models\SocialAccount;
use App\Services\Comments\CommentIngestionService;
use App\Services\Webhooks\PlatformWebhookNormalizer;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Spatie\WebhookClient\Jobs\ProcessWebhookJob;

class ProcessSocialWebhookJob extends ProcessWebhookJob implements ShouldQueue
{
    public function handle(
        PlatformWebhookNormalizer $normalizer,
        CommentIngestionService $ingestion,
    ): void {
        $this->onQueue('webhooks');

        /** @var array<string, mixed> $payload */
        $payload = $this->webhookCall->payload ?? [];
        $events = $normalizer->normalize((string) $this->webhookCall->name, $payload);

        foreach ($events as $event) {
            if ($event->platformAccountId === '' || $event->platformPostId === '' || $event->platformCommentId === '') {
                continue;
            }

            $account = SocialAccount::withoutTenantScope()
                ->where('platform', $event->platform)
                ->where('platform_account_id', $event->platformAccountId)
                ->where('is_active', true)
                ->first();

            if ($account === null) {
                continue;
            }

            $account->update(['last_webhook_at' => CarbonImmutable::now()]);
            $ingestion->ingest($account, $event, 'webhook');
        }
    }
}
