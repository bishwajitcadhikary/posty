<?php

namespace App\Jobs;

use App\Exceptions\SocialPlatformException;
use App\Jobs\Middleware\HydrateTenantContext;
use App\Models\SocialAccount;
use App\Services\Social\PlatformDriverManager;
use App\Services\Telegram\TelegramAlertService;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Throwable;

class RefreshAccountTokenJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var array<int, int> */
    public array $backoff = [30, 120, 300];

    public function __construct(
        public readonly int $socialAccountId,
        public readonly int $userId,
    ) {
        $this->onQueue('maintenance');
    }

    /**
     * @return array<int, object>
     */
    public function middleware(): array
    {
        return [new HydrateTenantContext];
    }

    public function handle(PlatformDriverManager $drivers, TelegramAlertService $alerts): void
    {
        Cache::lock("oauth:refresh:{$this->socialAccountId}", 30)->block(5, function () use ($drivers, $alerts): void {
            $account = SocialAccount::query()->find($this->socialAccountId);

            if ($account === null || ! $account->is_active || $account->needs_reauth) {
                return;
            }

            try {
                $tokenData = $drivers->driver($account->platform)->refreshToken($account);

                $account->update([
                    'access_token' => $tokenData->accessToken,
                    'refresh_token' => $tokenData->refreshToken ?? $account->refresh_token,
                    'token_expires_at' => $tokenData->expiresAt,
                    'needs_reauth' => false,
                    'reauth_alerted_at' => null,
                ]);

                activity()
                    ->performedOn($account)
                    ->withProperties(['platform' => $account->platform->value])
                    ->log('Refreshed OAuth access token');
            } catch (SocialPlatformException $exception) {
                if ($exception->isPermanentAuthFailure) {
                    $this->markNeedsReauth($account, $alerts, $exception);

                    return;
                }

                throw $exception;
            }
        });
    }

    public function failed(?Throwable $exception): void
    {
        $account = SocialAccount::withoutTenantScope()->find($this->socialAccountId);

        if ($account === null) {
            return;
        }

        $this->markNeedsReauth($account, app(TelegramAlertService::class), $exception);
    }

    private function markNeedsReauth(SocialAccount $account, TelegramAlertService $alerts, ?Throwable $exception): void
    {
        $alreadyAlerted = $account->reauth_alerted_at !== null;

        $account->update([
            'needs_reauth' => true,
            'reauth_alerted_at' => $account->reauth_alerted_at ?? CarbonImmutable::now(),
        ]);

        activity()
            ->performedOn($account)
            ->withProperties([
                'platform' => $account->platform->value,
                'error' => $exception?->getMessage(),
            ])
            ->log('OAuth token refresh failed; manual re-authentication required');

        if (! $alreadyAlerted) {
            $reconnectUrl = route('accounts.show', $account);
            $alerts->sendAccountAlert(
                $account,
                "⚠️ <b>OAuth Re-Authentication Required</b>\n"
                ."Account: <b>@{$account->handle}</b> ({$account->platform->label()})\n"
                ."Token refresh failed. Reconnect here: {$reconnectUrl}",
            );
        }
    }
}
