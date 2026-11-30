<?php

namespace App\Services\Webhooks\Validators;

use Illuminate\Http\Request;
use Spatie\WebhookClient\SignatureValidator\SignatureValidator;
use Spatie\WebhookClient\WebhookConfig;

class LinkedInSignatureValidator implements SignatureValidator
{
    public function isValid(Request $request, WebhookConfig $config): bool
    {
        $signature = $request->header($config->signatureHeaderName);

        if (! is_string($signature) || $signature === '' || $config->signingSecret === '') {
            return false;
        }

        $expected = 'hmacsha256='.hash_hmac('sha256', $request->getContent(), $config->signingSecret);

        return hash_equals($expected, $signature);
    }
}
