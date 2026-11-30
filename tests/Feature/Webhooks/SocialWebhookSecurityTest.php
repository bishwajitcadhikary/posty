<?php

use Illuminate\Support\Facades\Bus;
use Spatie\WebhookClient\WebhookConfigRepository;

test('meta webhook challenge verifies token and rejects mismatch', function () {
    config()->set('services.threads.webhook_verify_token', 'threads-verify-secret');

    $this->get('/webhooks/threads?hub_mode=subscribe&hub_verify_token=threads-verify-secret&hub_challenge=challenge-123')
        ->assertOk()
        ->assertSee('challenge-123');

    $this->get('/webhooks/threads?hub_mode=subscribe&hub_verify_token=wrong-token&hub_challenge=challenge-123')
        ->assertForbidden();
});

test('x and linkedin webhook challenges return expected hmac signatures', function () {
    config()->set('services.x.webhook_secret', 'x-secret');
    config()->set('services.linkedin-openid.webhook_secret', 'li-secret');

    $expectedX = 'sha256='.base64_encode(hash_hmac('sha256', 'crc-abc', 'x-secret', true));
    $this->getJson('/webhooks/x?crc_token=crc-abc')
        ->assertOk()
        ->assertJson(['response_token' => $expectedX]);

    $expectedLi = hash_hmac('sha256', 'li-code-123', 'li-secret');
    $this->getJson('/webhooks/linkedin?challengeCode=li-code-123')
        ->assertOk()
        ->assertJson([
            'challengeCode' => 'li-code-123',
            'challengeResponse' => $expectedLi,
        ]);
});

test('social webhook post rejects invalid signature with 401 and accepts valid hmac', function () {
    Bus::fake();

    config()->set('webhook-client.configs.0.signing_secret', 'meta-app-secret');
    $this->app->forgetInstance(WebhookConfigRepository::class);

    $payload = json_encode(['object' => 'threads', 'entry' => [['id' => '123']]]);
    $validSig = 'sha256='.hash_hmac('sha256', (string) $payload, 'meta-app-secret');

    $this->call('POST', '/webhooks/threads', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_X_HUB_SIGNATURE_256' => 'sha256=invalid',
    ], (string) $payload)->assertUnauthorized();

    $this->call('POST', '/webhooks/threads', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_X_HUB_SIGNATURE_256' => $validSig,
    ], (string) $payload)->assertOk();

    $this->assertDatabaseCount('webhook_calls', 1);
});
