<?php

namespace App\Http\Controllers\Webhooks;

use App\Enums\SocialPlatform;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class PlatformWebhookChallengeController extends Controller
{
    public function __invoke(Request $request, string $platform): Response|JsonResponse
    {
        $resolved = SocialPlatform::tryFrom($platform);

        if ($resolved === null) {
            abort(404);
        }

        return match ($resolved) {
            SocialPlatform::Threads, SocialPlatform::Instagram, SocialPlatform::Facebook => $this->handleMetaChallenge($request, $resolved),
            SocialPlatform::X => $this->handleXChallenge($request),
            SocialPlatform::LinkedIn => $this->handleLinkedInChallenge($request),
        };
    }

    private function handleMetaChallenge(Request $request, SocialPlatform $platform): Response
    {
        $mode = $request->query('hub_mode', $request->query('hub.mode'));
        $verifyToken = (string) $request->query('hub_verify_token', $request->query('hub.verify_token', ''));
        $challenge = (string) $request->query('hub_challenge', $request->query('hub.challenge', ''));

        $expectedToken = (string) config("services.{$platform->value}.webhook_verify_token", '');

        if ($mode !== 'subscribe' || $expectedToken === '' || ! hash_equals($expectedToken, $verifyToken)) {
            abort(403, 'Invalid webhook verification token.');
        }

        return response($challenge, 200, ['Content-Type' => 'text/plain']);
    }

    private function handleXChallenge(Request $request): JsonResponse
    {
        $crcToken = (string) $request->query('crc_token', '');
        $secret = (string) config('services.x.webhook_secret', '');

        if ($crcToken === '' || $secret === '') {
            abort(403, 'Missing CRC token or X webhook secret.');
        }

        $hmac = hash_hmac('sha256', $crcToken, $secret, true);

        return response()->json([
            'response_token' => 'sha256='.base64_encode($hmac),
        ]);
    }

    private function handleLinkedInChallenge(Request $request): JsonResponse
    {
        $challengeCode = (string) $request->query('challengeCode', '');
        $secret = (string) config('services.linkedin-openid.webhook_secret', '');

        if ($challengeCode === '' || $secret === '') {
            abort(403, 'Missing challengeCode or LinkedIn webhook secret.');
        }

        return response()->json([
            'challengeCode' => $challengeCode,
            'challengeResponse' => hash_hmac('sha256', $challengeCode, $secret),
        ]);
    }
}
