<?php

use App\Data\AccountSettingsData;
use App\Enums\AiProvider;
use App\Exceptions\AiBudgetExceededException;
use App\Models\AiUsageLog;
use App\Models\SocialAccount;
use App\Models\TelegramBot;
use App\Models\TelegramConnection;
use App\Models\TenantAiCredential;
use App\Models\User;
use App\Services\Ai\AiBudgetGuard;
use App\Services\Ai\AiProviderResolver;
use DefStudio\Telegraph\Facades\Telegraph;

test('ai budget guard sends single 80 percent warning and enforces 100 percent hard stop', function () {
    Telegraph::fake();

    $user = User::factory()->create();
    $settings = AccountSettingsData::defaultsForPlatform(500);
    $settings->ai_monthly_spend_cap_usd = 1.00;
    $settings->ai_warning_threshold_percent = 80;

    $account = SocialAccount::factory()->for($user)->create([
        'settings' => $settings,
    ]);

    $bot = TelegramBot::factory()->systemDefault()->create();
    $chat = $bot->chats()->create([
        'chat_id' => '555444333',
        'name' => 'Budget Chat',
    ]);
    TelegramConnection::factory()->for($user)->for($account)->create([
        'telegraph_bot_id' => $bot->id,
        'telegraph_chat_id' => $chat->id,
        'authorized_telegram_user_ids' => [111],
    ]);

    /** @var AiBudgetGuard $guard */
    $guard = app(AiBudgetGuard::class);

    // Seed $0.75 prior spend (under 80%)
    AiUsageLog::factory()->for($user)->for($account)->create(['cost_usd' => 0.750000]);
    $guard->ensureWithinBudget($account);

    // Record usage pushing spend over 80% ($0.75 + $0.06 = $0.81) -> should trigger warning once
    $guard->recordUsage($account, 'TestAgent', 'openai', 'gpt-4o', 'reply_draft', 20000, 1000);
    Telegraph::assertSentData(DefStudio\Telegraph\Telegraph::ENDPOINT_MESSAGE, ['text' => 'AI Budget Warning'], exact: false);

    // Push spend to $1.00+ -> ensureWithinBudget throws AiBudgetExceededException
    AiUsageLog::factory()->for($user)->for($account)->create(['cost_usd' => 0.250000]);

    expect(fn () => $guard->ensureWithinBudget($account))
        ->toThrow(AiBudgetExceededException::class);

    Telegraph::assertSentData(DefStudio\Telegraph\Telegraph::ENDPOINT_MESSAGE, ['text' => 'AI Monthly Spend Cap Reached'], exact: false);
});

test('ai provider resolver registers ephemeral byo key and cleans it up after execution', function () {
    $user = User::factory()->create();
    $settings = AccountSettingsData::defaultsForPlatform(500);
    $settings->preferred_ai_provider = AiProvider::OpenAi->value;

    $account = SocialAccount::factory()->for($user)->create(['settings' => $settings]);
    TenantAiCredential::factory()->for($user)->create([
        'provider' => AiProvider::OpenAi,
        'api_key' => 'sk-tenant-secret-123456',
        'is_active' => true,
    ]);

    /** @var AiProviderResolver $resolver */
    $resolver = app(AiProviderResolver::class);
    $capturedKey = null;

    $providerName = $resolver->withAccountProvider($account, function (?string $name) use (&$capturedKey): ?string {
        $capturedKey = config("ai.providers.{$name}.key");

        return $name;
    });

    expect($providerName)->toStartWith('tenant_')
        ->and($capturedKey)->toBe('sk-tenant-secret-123456')
        ->and(config("ai.providers.{$providerName}"))->toBeNull();
});
