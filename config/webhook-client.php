<?php

use App\Jobs\Webhooks\ProcessSocialWebhookJob;
use App\Services\Webhooks\Validators\LinkedInSignatureValidator;
use App\Services\Webhooks\Validators\MetaSignatureValidator;
use App\Services\Webhooks\Validators\XSignatureValidator;
use Spatie\WebhookClient\Models\WebhookCall;
use Spatie\WebhookClient\WebhookProfile\ProcessEverythingWebhookProfile;
use Spatie\WebhookClient\WebhookResponse\DefaultRespondsTo;

return [
    'configs' => [
        [
            'name' => 'threads',
            'signing_secret' => env('THREADS_WEBHOOK_SECRET', env('META_WEBHOOK_SECRET')),
            'signature_header_name' => 'X-Hub-Signature-256',
            'signature_validator' => MetaSignatureValidator::class,
            'webhook_profile' => ProcessEverythingWebhookProfile::class,
            'webhook_response' => DefaultRespondsTo::class,
            'webhook_model' => WebhookCall::class,
            'store_headers' => ['X-Hub-Signature-256'],
            'store_attachments' => false,
            'process_webhook_job' => ProcessSocialWebhookJob::class,
        ],
        [
            'name' => 'instagram',
            'signing_secret' => env('META_WEBHOOK_SECRET'),
            'signature_header_name' => 'X-Hub-Signature-256',
            'signature_validator' => MetaSignatureValidator::class,
            'webhook_profile' => ProcessEverythingWebhookProfile::class,
            'webhook_response' => DefaultRespondsTo::class,
            'webhook_model' => WebhookCall::class,
            'store_headers' => ['X-Hub-Signature-256'],
            'store_attachments' => false,
            'process_webhook_job' => ProcessSocialWebhookJob::class,
        ],
        [
            'name' => 'facebook',
            'signing_secret' => env('META_WEBHOOK_SECRET'),
            'signature_header_name' => 'X-Hub-Signature-256',
            'signature_validator' => MetaSignatureValidator::class,
            'webhook_profile' => ProcessEverythingWebhookProfile::class,
            'webhook_response' => DefaultRespondsTo::class,
            'webhook_model' => WebhookCall::class,
            'store_headers' => ['X-Hub-Signature-256'],
            'store_attachments' => false,
            'process_webhook_job' => ProcessSocialWebhookJob::class,
        ],
        [
            'name' => 'x',
            'signing_secret' => env('X_WEBHOOK_SECRET'),
            'signature_header_name' => 'X-Twitter-Webhooks-Signature',
            'signature_validator' => XSignatureValidator::class,
            'webhook_profile' => ProcessEverythingWebhookProfile::class,
            'webhook_response' => DefaultRespondsTo::class,
            'webhook_model' => WebhookCall::class,
            'store_headers' => ['X-Twitter-Webhooks-Signature'],
            'store_attachments' => false,
            'process_webhook_job' => ProcessSocialWebhookJob::class,
        ],
        [
            'name' => 'linkedin',
            'signing_secret' => env('LINKEDIN_WEBHOOK_SECRET'),
            'signature_header_name' => 'X-LI-Signature',
            'signature_validator' => LinkedInSignatureValidator::class,
            'webhook_profile' => ProcessEverythingWebhookProfile::class,
            'webhook_response' => DefaultRespondsTo::class,
            'webhook_model' => WebhookCall::class,
            'store_headers' => ['X-LI-Signature'],
            'store_attachments' => false,
            'process_webhook_job' => ProcessSocialWebhookJob::class,
        ],
    ],

    'delete_after_days' => 14,

    'add_unique_token_to_route_name' => false,
];
