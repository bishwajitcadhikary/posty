<?php

use App\Jobs\Middleware\HydrateTenantContext;
use App\Models\SocialAccount;
use App\Models\TelegramBot;
use App\Models\TelegramConnection;
use App\Models\TenantAiCredential;
use App\Models\User;
use App\Support\TenantContext;
use Spatie\Activitylog\Models\Activity;

test('users cannot view or modify another tenants social accounts or settings', function () {
    $owner = User::factory()->create();
    $intruder = User::factory()->create();

    $account = SocialAccount::factory()->for($owner)->create();

    $this->actingAs($intruder);

    $this->get(route('accounts.show', $account))->assertNotFound();
    $this->post(route('accounts.toggle-pause', $account))->assertNotFound();
    $this->delete(route('accounts.disconnect', $account))->assertNotFound();
});

test('users cannot access another tenants telegram connections or ai credentials', function () {
    $owner = User::factory()->create();
    $intruder = User::factory()->create();

    $account = SocialAccount::factory()->for($owner)->create();
    $bot = TelegramBot::factory()->systemDefault()->create();
    $connection = TelegramConnection::factory()->for($owner)->for($account)->create([
        'telegraph_bot_id' => $bot->id,
    ]);
    $credential = TenantAiCredential::factory()->for($owner)->create();

    $this->actingAs($intruder);

    $this->post(route('telegram.pair', $account))->assertNotFound();
    $this->patch(route('telegram.approvers.update', $connection), [
        'authorized_telegram_user_ids' => [999],
    ])->assertNotFound();
    $this->delete(route('ai-providers.destroy', $credential))->assertNotFound();
});

test('audit logs are strictly scoped to the authenticated tenant', function () {
    $owner = User::factory()->create();
    $intruder = User::factory()->create();

    $ownerAccount = SocialAccount::factory()->for($owner)->create();

    activity()
        ->causedBy($owner)
        ->performedOn($ownerAccount)
        ->log('Owner secret action');

    expect(Activity::query()->count())->toBeGreaterThanOrEqual(1);

    $this->actingAs($intruder);

    $this->get(route('audit-logs.index'))
        ->assertOk()
        ->assertDontSee('Owner secret action');
});

test('hydrate tenant context middleware scopes and cleans up worker context', function () {
    $user = User::factory()->create();
    $middleware = new HydrateTenantContext;

    $job = new class($user->id)
    {
        public function __construct(public readonly int $userId) {}
    };

    expect(TenantContext::id())->toBeNull();

    $captured = $middleware->handle($job, fn (): ?int => TenantContext::id());

    expect($captured)->toBe($user->id)
        ->and(TenantContext::id())->toBeNull();
});
