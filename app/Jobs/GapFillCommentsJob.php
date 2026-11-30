<?php

namespace App\Jobs;

use App\Models\SocialAccount;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class GapFillCommentsJob implements ShouldQueue
{
    use Queueable;

    public function __construct()
    {
        $this->onQueue('gap-fill');
    }

    public function handle(): void
    {
        $now = CarbonImmutable::now();

        SocialAccount::withoutTenantScope()
            ->where('is_active', true)
            ->where('is_paused', false)
            ->where('needs_reauth', false)
            ->chunkById(100, function ($accounts) use ($now): void {
                foreach ($accounts as $account) {
                    $intervalMinutes = $account->settings->gap_fill_interval_minutes;

                    if (
                        $account->last_gap_fill_at === null
                        || $account->last_gap_fill_at->addMinutes($intervalMinutes)->lte($now)
                    ) {
                        GapFillAccountCommentsJob::dispatch($account->id, $account->user_id);
                    }
                }
            });
    }
}
