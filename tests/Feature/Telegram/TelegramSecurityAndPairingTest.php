<?php

use App\Models\SocialAccount;
use App\Models\TelegramBot;
use App\Models\TelegramConnection;
use App\Models\User;
use Carbon\CarbonImmutable;
use DefStudio\Telegraph\Facades\Telegraph;

test('telegram webhook rejects missing or invalid secret token', function () {
    $bot = TelegramBot::factory()->systemDefault()->create([
        'webhook_secret' => 'super-secret-tg-token',
    ]);

    $payload = ['update_id' => 1001];

    $this->postJson(route('telegraph.webhook', ['webhook_key' => $bot->webhook_key]), $payload)
        ->assertUnauthorized();

    $this->postJson(route('telegraph.webhook', ['webhook_key' => $bot->webhook_key]), $payload, [
        'X-Telegram-Bot-Api-Secret-Token' => 'wrong-secret',
    ])->assertUnauthorized();
});

test('telegram pair command binds chat, authorizes sender, and allows pause/resume', function () {
    Telegraph::fake();

    $user = User::factory()->create();
    $account = SocialAccount::factory()->for($user)->create([
        'handle' => 'mythreads',
        'is_paused' => false,
    ]);
    $bot = TelegramBot::factory()->systemDefault()->create([
        'webhook_secret' => 'valid-tg-secret',
    ]);

    $connection = TelegramConnection::factory()->for($user)->for($account)->create([
        'telegraph_bot_id' => $bot->id,
        'telegraph_chat_id' => null,
        'pairing_code' => 'PAIR1234',
        'pairing_expires_at' => CarbonImmutable::now()->addMinutes(10),
        'authorized_telegram_user_ids' => [],
    ]);

    $webhookUrl = route('telegraph.webhook', ['webhook_key' => $bot->webhook_key]);
    $headers = ['X-Telegram-Bot-Api-Secret-Token' => 'valid-tg-secret'];

    // 1. Pair chat as Telegram user 555001
    $this->postJson($webhookUrl, [
        'update_id' => 1,
        'message' => [
            'message_id' => 10,
            'from' => ['id' => 555001, 'is_bot' => false, 'first_name' => 'Owner'],
            'chat' => ['id' => 777001, 'type' => 'private', 'title' => 'Owner DM'],
            'date' => time(),
            'text' => '/pair PAIR1234',
        ],
    ], $headers)->assertNoContent();

    $connection->refresh();
    expect($connection->telegraph_chat_id)->not->toBeNull()
        ->and($connection->pairing_code)->toBeNull()
        ->and($connection->authorized_telegram_user_ids)->toBe([555001]);

    // 2. Unauthorized Telegram user 999999 cannot pause
    $this->postJson($webhookUrl, [
        'update_id' => 2,
        'message' => [
            'message_id' => 11,
            'from' => ['id' => 999999, 'is_bot' => false, 'first_name' => 'Stranger'],
            'chat' => ['id' => 777001, 'type' => 'private'],
            'date' => time(),
            'text' => '/pause',
        ],
    ], $headers)->assertNoContent();

    expect($account->fresh()->is_paused)->toBeFalse();

    // 3. Authorized Telegram user 555001 pauses and resumes
    $this->postJson($webhookUrl, [
        'update_id' => 3,
        'message' => [
            'message_id' => 12,
            'from' => ['id' => 555001, 'is_bot' => false, 'first_name' => 'Owner'],
            'chat' => ['id' => 777001, 'type' => 'private'],
            'date' => time(),
            'text' => '/pause',
        ],
    ], $headers)->assertNoContent();

    expect($account->fresh()->is_paused)->toBeTrue();

    $this->postJson($webhookUrl, [
        'update_id' => 4,
        'message' => [
            'message_id' => 13,
            'from' => ['id' => 555001, 'is_bot' => false, 'first_name' => 'Owner'],
            'chat' => ['id' => 777001, 'type' => 'private'],
            'date' => time(),
            'text' => '/resume',
        ],
    ], $headers)->assertNoContent();

    expect($account->fresh()->is_paused)->toBeFalse();
});
