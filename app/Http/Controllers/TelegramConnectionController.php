<?php

namespace App\Http\Controllers;

use App\Models\SocialAccount;
use App\Models\TelegramBot;
use App\Models\TelegramConnection;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

class TelegramConnectionController extends Controller
{
    public function generatePairingCode(Request $request, SocialAccount $account): RedirectResponse
    {
        Gate::authorize('update', $account);

        $user = $request->user();
        abort_if($user === null, 403);

        $validated = $request->validate([
            'telegraph_bot_id' => ['nullable', 'integer'],
        ]);

        $bot = isset($validated['telegraph_bot_id'])
            ? TelegramBot::query()
                ->where('id', $validated['telegraph_bot_id'])
                ->where(fn ($q) => $q->where('user_id', $user->id)->orWhere('is_system_default', true))
                ->firstOrFail()
            : $this->resolveOrCreateSystemBot();

        $code = strtoupper(Str::random(8));
        $ttl = (int) config('posty.telegram.pairing_ttl_minutes', 15);

        $connection = TelegramConnection::create([
            'user_id' => $user->id,
            'social_account_id' => $account->id,
            'telegraph_bot_id' => $bot->id,
            'authorized_telegram_user_ids' => [],
            'pairing_code' => $code,
            'pairing_expires_at' => CarbonImmutable::now()->addMinutes($ttl),
            'is_active' => true,
        ]);

        activity('telegram')
            ->causedBy($user)
            ->performedOn($connection)
            ->withProperties(['social_account_id' => $account->id])
            ->log('Generated Telegram pairing code');

        return back()->with('status', "Pairing code generated: /pair {$code}");
    }

    public function updateAuthorizedUsers(Request $request, TelegramConnection $connection): RedirectResponse
    {
        Gate::authorize('update', $connection);

        $validated = $request->validate([
            'authorized_telegram_user_ids' => ['required', 'array'],
            'authorized_telegram_user_ids.*' => ['integer', 'min:1'],
        ]);

        $connection->update([
            'authorized_telegram_user_ids' => array_values(array_unique(array_map('intval', $validated['authorized_telegram_user_ids']))),
        ]);

        return back()->with('status', 'Authorized Telegram approvers updated.');
    }

    public function registerCustomBot(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_if($user === null, 403);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'token' => ['required', 'string', 'max:255'],
        ]);

        $bot = TelegramBot::create([
            'user_id' => $user->id,
            'name' => $validated['name'],
            'token' => $validated['token'],
            'is_system_default' => false,
        ]);

        $bot->registerWebhook(secretToken: (string) $bot->webhook_secret)->send();

        activity('telegram')
            ->causedBy($user)
            ->performedOn($bot)
            ->log('Registered custom BYO Telegram bot');

        return back()->with('status', 'Custom Telegram bot registered.');
    }

    public function destroy(TelegramConnection $connection): RedirectResponse
    {
        Gate::authorize('delete', $connection);

        $connection->delete();

        return back()->with('status', 'Telegram connection removed.');
    }

    private function resolveOrCreateSystemBot(): TelegramBot
    {
        $existing = TelegramBot::query()->where('is_system_default', true)->first();

        if ($existing !== null) {
            return $existing;
        }

        return TelegramBot::create([
            'user_id' => null,
            'name' => (string) config('posty.telegram.default_bot_name', 'PostyBot'),
            'token' => (string) (config('posty.telegram.default_bot_token') ?: 'system-placeholder-token'),
            'webhook_secret' => config('posty.telegram.webhook_secret') ?: null,
            'is_system_default' => true,
        ]);
    }
}
