<?php

namespace App\Jobs;

use App\Models\SocialAccount;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class DiscoverTopicsJob implements ShouldQueue
{
    use Queueable;

    public function __construct()
    {
        $this->onQueue('discovery');
    }

    public function handle(): void
    {
        SocialAccount::withoutTenantScope()
            ->where('is_active', true)
            ->where('is_paused', false)
            ->select(['id', 'user_id'])
            ->chunkById(100, function ($accounts): void {
                foreach ($accounts as $account) {
                    DiscoverAccountTopicsJob::dispatch($account->id, $account->user_id);
                }
            });
    }
}
