<?php

use App\Jobs\DiscoverTopicsJob;
use App\Jobs\ExpirePendingDraftsJob;
use App\Jobs\GapFillCommentsJob;
use App\Jobs\PublishScheduledPostsJob;
use App\Jobs\RecycleEvergreenPostsJob;
use App\Jobs\RefreshExpiringTokensJob;
use App\Jobs\SendWeeklyDigestJob;
use App\Jobs\SyncPostMetricsJob;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use Spatie\WebhookClient\Models\WebhookCall;

Artisan::command('inspire', function (): void {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::job(new GapFillCommentsJob)->everyMinute();
Schedule::job(new PublishScheduledPostsJob)->everyMinute();
Schedule::job(new ExpirePendingDraftsJob)->everyFiveMinutes();
Schedule::job(new DiscoverTopicsJob)->everyThirtyMinutes();
Schedule::job(new SyncPostMetricsJob)->everyThirtyMinutes();
Schedule::job(new RefreshExpiringTokensJob)->hourly();
Schedule::job(new SendWeeklyDigestJob)->hourly();
Schedule::job(new RecycleEvergreenPostsJob)->daily();
Schedule::command('model:prune', ['--model' => [WebhookCall::class]])->daily();
Schedule::command('horizon:snapshot')->everyFiveMinutes();
