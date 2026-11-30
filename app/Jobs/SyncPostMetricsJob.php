<?php

namespace App\Jobs;

use App\Models\SocialAccount;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class SyncPostMetricsJob implements ShouldQueue
{
    use Queueable;

    public function __construct()
    {
        $this->onQueue('analytics');
    }

    public function handle(): void
    {
        SocialAccount::withoutGlobalScopes()
            ->where('is_active', true)
            ->where('is_paused', false)
            ->where('needs_reauth', false)
            ->select(['id', 'user_id'])
            ->chunkById(50, function ($accounts): void {
                foreach ($accounts as $account) {
                    SyncAccountMetricsJob::dispatch($account->id, $account->user_id);
                }
            });
    }
}
