<?php

namespace App\Jobs\Webhooks;

use Illuminate\Contracts\Queue\ShouldQueue;
use Spatie\WebhookClient\Jobs\ProcessWebhookJob;

class ProcessPlatformWebhookJob extends ProcessWebhookJob implements ShouldQueue
{
    public function handle(): void
    {
        activity('webhooks')
            ->performedOn($this->webhookCall)
            ->withProperties([
                'name' => $this->webhookCall->name,
                'url' => $this->webhookCall->url,
            ])
            ->log('Inbound social platform webhook verified and stored');
    }
}
