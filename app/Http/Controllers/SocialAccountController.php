<?php

namespace App\Http\Controllers;

use App\Data\AccountSettingsData;
use App\Data\BrandVoiceProfileData;
use App\Enums\SocialPlatform;
use App\Http\Requests\UpdateAccountSettingsRequest;
use App\Jobs\AnalyzeBrandVoiceJob;
use App\Models\SocialAccount;
use App\Models\TelegramBot;
use App\Services\Ai\AiBudgetGuard;
use App\Services\Social\PlatformDriverManager;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class SocialAccountController extends Controller
{
    public function __construct(
        private readonly PlatformDriverManager $drivers,
        private readonly AiBudgetGuard $budgetGuard,
    ) {}

    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', SocialAccount::class);

        $accounts = SocialAccount::query()
            ->with('telegramConnections.chat')
            ->orderBy('platform')
            ->orderBy('handle')
            ->get()
            ->map(fn (SocialAccount $account): array => [
                'id' => $account->id,
                'platform' => $account->platform->value,
                'platform_label' => $account->platform->label(),
                'handle' => $account->handle,
                'display_name' => $account->display_name,
                'avatar_url' => $account->avatar_url,
                'account_type' => $account->account_type->value,
                'is_active' => $account->is_active,
                'is_paused' => $account->is_paused,
                'needs_reauth' => $account->needs_reauth,
                'token_expires_at' => $account->token_expires_at?->toIso8601String(),
                'monthly_spend_usd' => $this->budgetGuard->monthlySpend($account),
                'monthly_cap_usd' => $account->settings->ai_monthly_spend_cap_usd,
                'telegram_paired' => $account->telegramConnections->contains(
                    fn ($conn): bool => $conn->is_active && $conn->telegraph_chat_id !== null,
                ),
            ]);

        $platforms = collect(SocialPlatform::cases())->map(fn (SocialPlatform $platform): array => [
            'value' => $platform->value,
            'label' => $platform->label(),
            'capabilities' => $this->drivers->driver($platform)->capabilities()->toArray(),
        ]);

        return Inertia::render('accounts/index', [
            'accounts' => $accounts,
            'platforms' => $platforms,
            'pendingPages' => $request->session()->get('oauth_pending_pages'),
        ]);
    }

    public function show(Request $request, SocialAccount $account): Response
    {
        Gate::authorize('view', $account);

        $account->load('telegramConnections.chat', 'telegramConnections.bot');

        $user = $request->user();
        $bots = TelegramBot::query()
            ->where(fn ($q) => $q->where('is_system_default', true)->when($user !== null, fn ($sub) => $sub->orWhere('user_id', $user->id)))
            ->get(['id', 'name', 'is_system_default', 'webhook_key']);

        return Inertia::render('accounts/show', [
            'account' => [
                'id' => $account->id,
                'platform' => $account->platform->value,
                'platform_label' => $account->platform->label(),
                'handle' => $account->handle,
                'display_name' => $account->display_name,
                'avatar_url' => $account->avatar_url,
                'account_type' => $account->account_type->value,
                'is_active' => $account->is_active,
                'is_paused' => $account->is_paused,
                'needs_reauth' => $account->needs_reauth,
                'token_expires_at' => $account->token_expires_at?->toIso8601String(),
                'settings' => $account->settings->toArray(),
                'brand_voice' => $account->brand_voice->toArray(),
                'capabilities' => $this->drivers->driver($account->platform)->capabilities()->toArray(),
                'monthly_spend_usd' => $this->budgetGuard->monthlySpend($account),
            ],
            'telegramConnections' => $account->telegramConnections->map(fn ($conn): array => [
                'id' => $conn->id,
                'bot_name' => $conn->bot !== null ? $conn->bot->name : 'PostyBot',
                'chat_title' => $conn->chat?->name,
                'is_paired' => $conn->telegraph_chat_id !== null,
                'pairing_code' => $conn->pairing_code,
                'pairing_expires_at' => $conn->pairing_expires_at?->toIso8601String(),
                'authorized_telegram_user_ids' => $conn->authorized_telegram_user_ids ?? [],
                'is_active' => $conn->is_active,
            ]),
            'availableBots' => $bots,
        ]);
    }

    public function updateSettings(UpdateAccountSettingsRequest $request, SocialAccount $account): RedirectResponse
    {
        Gate::authorize('update', $account);

        $capabilities = $this->drivers->driver($account->platform)->capabilities();
        $validated = $request->validated();
        $validated['post_max_characters'] = min(
            (int) $validated['post_max_characters'],
            $capabilities->maxPostCharacters,
        );

        $account->update([
            'settings' => AccountSettingsData::from($validated),
        ]);

        activity()
            ->causedBy($request->user())
            ->performedOn($account)
            ->log('Updated social account runtime settings');

        return back()->with('status', 'Account settings saved.');
    }

    public function togglePause(Request $request, SocialAccount $account): RedirectResponse
    {
        Gate::authorize('update', $account);

        $paused = ! $account->is_paused;

        $account->update([
            'is_paused' => $paused,
            'paused_at' => $paused ? CarbonImmutable::now() : null,
        ]);

        activity()
            ->causedBy($request->user())
            ->performedOn($account)
            ->log($paused ? 'Paused social account' : 'Resumed social account');

        return back()->with('status', $paused ? 'Account paused.' : 'Account resumed.');
    }

    public function updateBrandVoice(Request $request, SocialAccount $account): RedirectResponse
    {
        Gate::authorize('update', $account);

        $validated = $request->validate([
            'tone_summary' => ['nullable', 'string', 'max:500'],
            'sentence_rhythm' => ['nullable', 'string', 'max:300'],
            'preferred_phrases' => ['nullable', 'string', 'max:1000'],
            'banned_cliches' => ['nullable', 'string', 'max:1000'],
            'off_limit_topics' => ['nullable', 'string', 'max:1000'],
            'manual_locked_rules' => ['nullable', 'string', 'max:1000'],
        ]);

        $splitLines = static fn (?string $raw): array => array_values(array_filter(array_map(
            'trim',
            explode(',', (string) $raw),
        )));

        $account->update([
            'brand_voice' => new BrandVoiceProfileData(
                tone_summary: $validated['tone_summary'] ?? null,
                preferred_phrases: $splitLines($validated['preferred_phrases'] ?? null),
                sentence_rhythm: $validated['sentence_rhythm'] ?? null,
                banned_cliches: $splitLines($validated['banned_cliches'] ?? null),
                off_limit_topics: $splitLines($validated['off_limit_topics'] ?? null),
                manual_locked_rules: $splitLines($validated['manual_locked_rules'] ?? null),
                last_analyzed_at: $account->brand_voice->last_analyzed_at,
            ),
        ]);

        return back()->with('status', 'Brand voice profile updated.');
    }

    public function reanalyzeBrandVoice(SocialAccount $account): RedirectResponse
    {
        Gate::authorize('update', $account);

        AnalyzeBrandVoiceJob::dispatch($account->id, $account->user_id);

        return back()->with('status', 'Brand voice analysis queued.');
    }
}
