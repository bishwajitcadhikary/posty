<?php

namespace App\Jobs;

use App\Models\SocialAccount;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class RefreshExpiringTokensJob implements ShouldQueue
{
    use Queueable;

    public function __construct()
    {
        $this->onQueue('maintenance');
    }

    public function handle(): void
    {
        $refreshAheadDays = (int) config('posty.oauth.refresh_ahead_days', 7);
        $cutoff = CarbonImmutable::now()->addDays($refreshAheadDays);

        SocialAccount::withoutTenantScope()
            ->where('is_active', true)
            ->where('needs_reauth', false)
            ->whereNotNull('token_expires_at')
            ->where('token_expires_at', '<=', $cutoff)
            ->select(['id', 'user_id'])
            ->chunkById(100, function ($accounts): void {
                foreach ($accounts as $account) {
                    RefreshAccountTokenJob::dispatch($account->id, $account->user_id);
                }
            });
    }
}
