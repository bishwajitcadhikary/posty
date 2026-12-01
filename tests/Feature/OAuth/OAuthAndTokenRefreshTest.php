<?php

use App\Enums\SocialPlatform;
use App\Jobs\RefreshAccountTokenJob;
use App\Jobs\RefreshExpiringTokensJob;
use App\Models\SocialAccount;
use App\Models\TelegramBot;
use App\Models\TelegramConnection;
use App\Models\User;
use App\Services\Social\Connectors\ThreadsConnector;
use App\Services\Social\PlatformDriverManager;
use App\Services\Telegram\TelegramAlertService;
use Carbon\CarbonImmutable;
use DefStudio\Telegraph\Facades\Telegraph;
use Illuminate\Support\Facades\Queue;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialiteUser;
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;

test('oauth callback connects threads account and extends short-lived token', function () {
    $user = User::factory()->create();
    $this->actingAs($user);

    $longAvatarUrl = 'https://scontent-iad6-1.cdninstagram.com/v/t51.2885-19/avatar.jpg?'.str_repeat('param=value&', 60).'oe=6B14C70C';

    $socialiteUser = (new SocialiteUser)->map([
        'id' => 'threads-user-123',
        'nickname' => 'posty_creator',
        'name' => 'Posty Creator',
        'avatar' => $longAvatarUrl,
    ]);
    $socialiteUser->token = 'short-lived-token';
    $socialiteUser->refreshToken = null;

    Socialite::fake('threads', $socialiteUser);

    $connector = new ThreadsConnector;
    $connector->withMockClient(new MockClient([
        '*' => MockResponse::make([
            'access_token' => 'long-lived-60d-token',
            'expires_in' => 5184000,
        ], 200),
    ]));
    $this->app->instance(ThreadsConnector::class, $connector);

    $response = $this->get(route('oauth.callback', ['platform' => 'threads']));

    $account = SocialAccount::query()->where('platform_account_id', 'threads-user-123')->first();
    expect($account)->not->toBeNull()
        ->and($account->platform)->toBe(SocialPlatform::Threads)
        ->and($account->handle)->toBe('posty_creator')
        ->and($account->avatar_url)->toBe($longAvatarUrl)
        ->and($account->access_token)->toBe('long-lived-60d-token')
        ->and($account->needs_reauth)->toBeFalse();

    $response->assertRedirect(route('accounts.show', $account));
});

test('refresh expiring tokens job dispatches only accounts expiring within threshold', function () {
    Queue::fake();

    $user = User::factory()->create();
    $expiring = SocialAccount::factory()->for($user)->expiringSoon()->create();
    SocialAccount::factory()->for($user)->create([
        'token_expires_at' => CarbonImmutable::now()->addDays(30),
    ]);

    (new RefreshExpiringTokensJob)->handle();

    Queue::assertPushed(RefreshAccountTokenJob::class, 1);
    Queue::assertPushed(RefreshAccountTokenJob::class, fn (RefreshAccountTokenJob $job): bool => $job->socialAccountId === $expiring->id);
});

test('permanent refresh failure marks needs_reauth and sends single telegram alert', function () {
    Telegraph::fake();

    $user = User::factory()->create();
    $account = SocialAccount::factory()->for($user)->expiringSoon()->create([
        'platform' => SocialPlatform::Threads,
        'handle' => 'broken_account',
    ]);

    $bot = TelegramBot::factory()->systemDefault()->create();
    $chat = $bot->chats()->create([
        'chat_id' => '123456789',
        'name' => 'Owner DM',
    ]);
    TelegramConnection::factory()->for($user)->for($account)->create([
        'telegraph_bot_id' => $bot->id,
        'telegraph_chat_id' => $chat->id,
        'authorized_telegram_user_ids' => [987654],
    ]);

    $connector = new ThreadsConnector;
    $connector->withMockClient(new MockClient([
        '*' => MockResponse::make(['error' => 'invalid_grant'], 401),
    ]));
    $this->app->instance(ThreadsConnector::class, $connector);

    $job = new RefreshAccountTokenJob($account->id, $user->id);
    $job->handle(
        app(PlatformDriverManager::class),
        app(TelegramAlertService::class),
    );

    $account->refresh();
    expect($account->needs_reauth)->toBeTrue()
        ->and($account->reauth_alerted_at)->not->toBeNull();

    Telegraph::assertSentData(DefStudio\Telegraph\Telegraph::ENDPOINT_MESSAGE, ['text' => 'OAuth Re-Authentication Required'], exact: false);
});
