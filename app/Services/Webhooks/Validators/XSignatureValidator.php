<?php

namespace App\Services\Webhooks\Validators;

use Illuminate\Http\Request;
use Spatie\WebhookClient\SignatureValidator\SignatureValidator;
use Spatie\WebhookClient\WebhookConfig;

class XSignatureValidator implements SignatureValidator
{
    public function isValid(Request $request, WebhookConfig $config): bool
    {
        $signature = $request->header($config->signatureHeaderName);

        if (! is_string($signature) || $signature === '' || $config->signingSecret === '') {
            return false;
        }

        $expected = 'sha256='.base64_encode(hash_hmac('sha256', $request->getContent(), $config->signingSecret, true));

        return hash_equals($expected, $signature);
    }
}
