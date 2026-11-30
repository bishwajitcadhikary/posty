<?php

namespace App\Jobs;

use App\Models\SocialPost;
use App\States\SocialPost\Scheduled;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class PublishScheduledPostsJob implements ShouldQueue
{
    use Queueable;

    public function __construct()
    {
        $this->onQueue('publishing');
    }

    public function handle(): void
    {
        SocialPost::withoutTenantScope()
            ->whereState('state', Scheduled::class)
            ->where('scheduled_for', '<=', CarbonImmutable::now())
            ->select(['id', 'user_id'])
            ->chunkById(50, function ($posts): void {
                foreach ($posts as $post) {
                    PublishSocialPostJob::dispatch($post->id, $post->user_id);
                }
            });
    }
}
