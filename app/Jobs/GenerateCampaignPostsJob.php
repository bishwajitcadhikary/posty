<?php

namespace App\Jobs;

use App\Jobs\Middleware\HydrateTenantContext;
use App\Models\Campaign;
use App\Models\SocialAccount;
use App\Services\Content\CrossPlatformRepurposer;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class GenerateCampaignPostsJob implements ShouldQueue
{
    use Queueable;

    /**
     * @param  array<int, int>  $socialAccountIds
     */
    public function __construct(
        public readonly int $campaignId,
        public readonly int $userId,
        public readonly array $socialAccountIds,
    ) {
        $this->onQueue('ai-drafting');
    }

    /**
     * @return array<int, object>
     */
    public function middleware(): array
    {
        return [new HydrateTenantContext];
    }

    public function handle(CrossPlatformRepurposer $repurposer): void
    {
        $campaign = Campaign::query()->find($this->campaignId);

        if ($campaign === null) {
            return;
        }

        $accounts = SocialAccount::query()
            ->whereIn('id', $this->socialAccountIds)
            ->where('is_active', true)
            ->get();

        $posts = $repurposer->repurpose($campaign, $accounts);

        if ($posts->isNotEmpty()) {
            SendCampaignApprovalBundleJob::dispatch($campaign->id, $campaign->user_id);
        }
    }
}
