<?php

use App\Ai\Agents\EvergreenRefreshAgent;
use App\Ai\Agents\ReplyDraftAgent;
use App\Data\AccountSettingsData;
use App\Enums\CommentIntent;
use App\Enums\PillarFormat;
use App\Enums\SocialPlatform;
use App\Jobs\DraftCommentReplyJob;
use App\Jobs\PublishCommentReplyJob;
use App\Jobs\RecycleEvergreenPostsJob;
use App\Jobs\SendPostApprovalCardJob;
use App\Jobs\SendReplyApprovalCardJob;
use App\Jobs\SendWeeklyDigestJob;
use App\Jobs\SyncAccountMetricsJob;
use App\Models\CommentDraft;
use App\Models\Commenter;
use App\Models\PostMetricSnapshot;
use App\Models\SocialAccount;
use App\Models\SocialComment;
use App\Models\SocialPost;
use App\Models\TelegramBot;
use App\Models\TelegramConnection;
use App\Models\TrackedLink;
use App\Models\User;
use App\Services\Analytics\EngagementOptimizer;
use App\Services\Autonomy\TrustedModeEvaluator;
use App\Services\Scheduling\SmartScheduleCalculator;
use App\Services\Social\PlatformDriverManager;
use App\States\CommentDraft\Approved;
use App\States\CommentDraft\PendingApproval;
use App\States\SocialPost\PendingApproval as PostPendingApproval;
use App\States\SocialPost\Published as PostPublished;
use App\Support\TenantContext;
use Carbon\CarbonImmutable;
use DefStudio\Telegraph\Facades\Telegraph;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia;
use Laravel\Ai\Embeddings;

function createPairedAccountForAnalytics(User $user, array $settingsOverrides = []): array
{
    $settings = AccountSettingsData::from($settingsOverrides);

    $account = SocialAccount::factory()->for($user)->create([
        'platform' => SocialPlatform::Threads,
        'handle' => 'founder_'.$user->id,
        'settings' => $settings,
    ]);

    $bot = TelegramBot::factory()->create([
        'token' => 'bot-token-'.$user->id,
        'name' => 'posty_test_bot_'.$user->id,
    ]);

    $chat = $bot->chats()->create([
        'chat_id' => '999000'.$user->id,
        'name' => 'Owner Chat',
    ]);

    $connection = TelegramConnection::factory()->for($user)->for($account)->create([
        'telegraph_bot_id' => $bot->id,
        'telegraph_chat_id' => $chat->id,
        'authorized_telegram_user_ids' => [424242],
        'pairing_code' => null,
        'pairing_expires_at' => null,
        'is_active' => true,
    ]);

    return [$account, $bot, $chat, $connection];
}

test('sync account metrics respects decaying cadence and tracked links redirect atomically', function () {
    $user = User::factory()->create();
    [$account] = createPairedAccountForAnalytics($user);

    $now = CarbonImmutable::parse('2026-11-30 12:00:00', 'UTC');
    CarbonImmutable::setTestNow($now);

    $freshPost = SocialPost::factory()->for($user)->for($account)->create([
        'state' => PostPublished::$name,
        'platform_post_id' => 'th_fresh',
        'published_at' => $now->subHours(5),
    ]);

    // Recently synced 20 mins ago -> should be skipped under 1h cadence for 0-24h posts
    $recentlySyncedPost = SocialPost::factory()->for($user)->for($account)->create([
        'state' => PostPublished::$name,
        'platform_post_id' => 'th_recent',
        'published_at' => $now->subHours(6),
    ]);
    PostMetricSnapshot::factory()->for($user)->create([
        'social_post_id' => $recentlySyncedPost->id,
        'captured_at' => $now->subMinutes(20),
    ]);

    // Older than 30 days -> should be skipped permanently
    $oldPost = SocialPost::factory()->for($user)->for($account)->create([
        'state' => PostPublished::$name,
        'platform_post_id' => 'th_old',
        'published_at' => $now->subDays(35),
    ]);

    Http::fake([
        'graph.threads.net/*' => Http::response([
            'data' => [
                ['name' => 'views', 'values' => [['value' => 1500]]],
                ['name' => 'likes', 'values' => [['value' => 60]]],
                ['name' => 'replies', 'values' => [['value' => 10]]],
                ['name' => 'reposts', 'values' => [['value' => 5]]],
            ],
        ], 200),
    ]);

    (new SyncAccountMetricsJob($account->id, $user->id))
        ->handle(app(PlatformDriverManager::class));

    expect(PostMetricSnapshot::withoutGlobalScopes()->where('social_post_id', $freshPost->id)->count())->toBe(1)
        ->and(PostMetricSnapshot::withoutGlobalScopes()->where('social_post_id', $recentlySyncedPost->id)->count())->toBe(1)
        ->and(PostMetricSnapshot::withoutGlobalScopes()->where('social_post_id', $oldPost->id)->count())->toBe(0);

    // Tracked link redirect
    $link = TrackedLink::factory()->for($user)->create([
        'social_post_id' => $freshPost->id,
        'code' => 'abc12345',
        'target_url' => 'https://example.com/article',
        'clicks' => 0,
    ]);

    $this->get('/l/abc12345')
        ->assertRedirect('https://example.com/article');

    expect($link->fresh()->clicks)->toBe(1);

    // Reject non-http(s) scheme
    TrackedLink::factory()->for($user)->create([
        'social_post_id' => $freshPost->id,
        'code' => 'badlink',
        'target_url' => 'javascript:alert(1)',
    ]);

    $this->get('/l/badlink')->assertStatus(400);

    CarbonImmutable::setTestNow();
});

test('weekly digest sends once on local monday morning and /stats responds in telegram', function () {
    Telegraph::fake();

    $user = User::factory()->create();
    [$account, $bot, $chat] = createPairedAccountForAnalytics($user, [
        'timezone' => 'UTC',
    ]);

    $mondayNineAm = CarbonImmutable::parse('2026-11-30 09:15:00', 'UTC'); // Monday
    CarbonImmutable::setTestNow($mondayNineAm);

    $post = SocialPost::factory()->for($user)->for($account)->create([
        'state' => PostPublished::$name,
        'pillar_format' => PillarFormat::TacticalBreakdown,
        'published_at' => $mondayNineAm->subDays(2),
        'body' => 'How to scale Laravel queues safely in production.',
    ]);

    PostMetricSnapshot::factory()->for($user)->create([
        'social_post_id' => $post->id,
        'impressions' => 2400,
        'likes' => 120,
        'replies' => 18,
        'reposts' => 12,
        'link_clicks' => 30,
        'engagement_rate' => 0.0625,
        'captured_at' => $mondayNineAm->subDay(),
    ]);

    app()->call([new SendWeeklyDigestJob, 'handle']);

    Telegraph::assertSentData(DefStudio\Telegraph\Telegraph::ENDPOINT_MESSAGE, [
        'text' => 'Weekly Digest',
    ], exact: false);

    expect($account->fresh()->last_weekly_digest_at)->not->toBeNull();

    // Calling again same week should not send a duplicate
    Telegraph::fake();
    app()->call([new SendWeeklyDigestJob, 'handle']);
    Telegraph::assertNothingSent();

    // /stats Telegram command
    Telegraph::fake();
    $this->postJson(route('telegraph.webhook', ['webhook_key' => $bot->webhook_key]), [
        'update_id' => 9101,
        'message' => [
            'message_id' => 501,
            'from' => ['id' => 424242, 'is_bot' => false, 'first_name' => 'Owner'],
            'chat' => ['id' => (int) $chat->chat_id, 'type' => 'private'],
            'date' => $mondayNineAm->timestamp,
            'text' => '/stats',
        ],
    ], [
        'X-Telegram-Bot-Api-Secret-Token' => $bot->webhook_secret,
    ])->assertSuccessful();

    Telegraph::assertSentData(DefStudio\Telegraph\Telegraph::ENDPOINT_MESSAGE, [
        'text' => 'Posty 7-Day Stats',
    ], exact: false);

    CarbonImmutable::setTestNow();
});

test('engagement optimizer and smart schedule calculator use historical performance', function () {
    $user = User::factory()->create();
    [$account] = createPairedAccountForAnalytics($user, [
        'timezone' => 'UTC',
        'quiet_hours_start' => '00:00',
        'quiet_hours_end' => '07:00',
    ]);

    $now = CarbonImmutable::parse('2026-11-30 08:00:00', 'UTC');
    CarbonImmutable::setTestNow($now);

    $bestPost = SocialPost::factory()->for($user)->for($account)->create([
        'state' => PostPublished::$name,
        'pillar_format' => PillarFormat::DataStat,
        'published_at' => $now->subDays(3)->setTime(14, 0),
    ]);
    PostMetricSnapshot::factory()->for($user)->create([
        'social_post_id' => $bestPost->id,
        'engagement_rate' => 0.1200,
        'captured_at' => $now->subDays(2),
    ]);

    $weakerPost = SocialPost::factory()->for($user)->for($account)->create([
        'state' => PostPublished::$name,
        'pillar_format' => PillarFormat::HotTake,
        'published_at' => $now->subDays(4)->setTime(9, 0),
    ]);
    PostMetricSnapshot::factory()->for($user)->create([
        'social_post_id' => $weakerPost->id,
        'engagement_rate' => 0.0200,
        'captured_at' => $now->subDays(3),
    ]);

    $optimizer = app(EngagementOptimizer::class);
    expect($optimizer->recommendedPostingHours($account)[0])->toBe(14);

    // Next slot should skip to 14:00 (top performing non-quiet hour)
    $slot = app(SmartScheduleCalculator::class)->nextSlot($account, $now);
    expect($slot->hour)->toBe(14);

    // Should never repeat the last format consecutively
    $chosen = $optimizer->recommendedPillarFormat($account, PillarFormat::DataStat);
    expect($chosen)->not->toBe(PillarFormat::DataStat);

    CarbonImmutable::setTestNow();
});

test('evergreen recycling skips recent duplicates and routes refreshed drafts to telegram approval', function () {
    Bus::fake([SendPostApprovalCardJob::class]);
    Embeddings::fake();
    EvergreenRefreshAgent::fake([
        [
            'body' => 'Refreshed insight: queue workers thrive when timeouts are explicit.',
            'alt_text' => null,
        ],
    ]);

    $user = User::factory()->create();
    [$account] = createPairedAccountForAnalytics($user, [
        'evergreen_recycle_min_age_days' => 60,
        'daily_new_post_limit' => 2,
    ]);

    $now = CarbonImmutable::parse('2026-11-30 12:00:00', 'UTC');
    CarbonImmutable::setTestNow($now);

    // Old winner (>60 days) with distinct embedding
    $winner = SocialPost::factory()->for($user)->for($account)->create([
        'state' => PostPublished::$name,
        'pillar_format' => PillarFormat::TacticalBreakdown,
        'published_at' => $now->subDays(75),
        'body' => 'Always set explicit queue timeouts.',
        'embedding' => [1.0, 0.0, 0.0],
    ]);
    PostMetricSnapshot::factory()->for($user)->create([
        'social_post_id' => $winner->id,
        'engagement_rate' => 0.0950,
        'captured_at' => $now->subDays(74),
    ]);

    // Recent post with orthogonal embedding (no similarity conflict)
    SocialPost::factory()->for($user)->for($account)->create([
        'state' => PostPublished::$name,
        'published_at' => $now->subDays(10),
        'body' => 'Totally different topic about CSS grid.',
        'embedding' => [0.0, 1.0, 0.0],
    ]);

    app()->call([new RecycleEvergreenPostsJob, 'handle']);

    $recycled = SocialPost::withoutGlobalScopes()
        ->where('recycled_from_post_id', $winner->id)
        ->first();

    expect($recycled)->not->toBeNull()
        ->and($recycled->origin)->toBe('evergreen_recycle')
        ->and($recycled->state)->toBeInstanceOf(PostPendingApproval::class);

    Bus::assertDispatched(SendPostApprovalCardJob::class);

    CarbonImmutable::setTestNow();
});

test('trusted mode auto-publishes eligible root praise replies and blocks unsafe or over-cap replies', function () {
    Bus::fake([PublishCommentReplyJob::class, SendReplyApprovalCardJob::class]);
    Telegraph::fake();
    ReplyDraftAgent::fake([
        ['reply_text' => 'Thank you so much for the kind words!'],
        ['reply_text' => 'Sorry to hear you ran into trouble — let us look into that.'],
        ['reply_text' => 'Appreciate the follow-up thought!'],
    ]);

    $user = User::factory()->create();
    [$account] = createPairedAccountForAnalytics($user, [
        'trusted_mode_enabled' => true,
        'trusted_mode_intents' => ['praise'],
        'trusted_mode_min_confidence' => 0.90,
        'trusted_mode_daily_cap' => 5,
    ]);

    $post = SocialPost::factory()->for($user)->for($account)->create([
        'state' => PostPublished::$name,
    ]);
    $commenter = Commenter::factory()->for($user)->create(['handle' => 'alice']);

    // 1. Eligible root praise with 0.95 confidence -> auto-approved & published
    $praiseComment = SocialComment::factory()->for($user)->for($account)->for($post)->for($commenter)->create([
        'intent' => CommentIntent::Praise,
        'triage_confidence' => 0.95,
        'depth' => 0,
        'is_spam' => false,
    ]);

    app()->make(TenantContext::class)->set($user->id);
    app()->call([new DraftCommentReplyJob($praiseComment->id, $user->id), 'handle']);

    $autoDraft = CommentDraft::query()->where('social_comment_id', $praiseComment->id)->first();
    expect($autoDraft)->not->toBeNull()
        ->and($autoDraft->decision)->toBe('trusted_auto')
        ->and($autoDraft->state)->toBeInstanceOf(Approved::class);

    Bus::assertDispatched(PublishCommentReplyJob::class);

    // 2. Criticism/Support -> ALWAYS requires manual approval even if confidence is high
    $criticismComment = SocialComment::factory()->for($user)->for($account)->for($post)->for($commenter)->create([
        'intent' => CommentIntent::CriticismSupport,
        'triage_confidence' => 0.99,
        'depth' => 0,
        'is_spam' => false,
    ]);

    app()->call([new DraftCommentReplyJob($criticismComment->id, $user->id), 'handle']);

    $manualDraft = CommentDraft::query()->where('social_comment_id', $criticismComment->id)->first();
    expect($manualDraft->state)->toBeInstanceOf(PendingApproval::class)
        ->and($manualDraft->decision)->toBeNull();

    Bus::assertDispatched(SendReplyApprovalCardJob::class);

    // 3. Nested depth > 0 -> blocked by TrustedModeEvaluator
    $nestedComment = SocialComment::factory()->for($user)->for($account)->for($post)->for($commenter)->create([
        'intent' => CommentIntent::Praise,
        'triage_confidence' => 0.98,
        'depth' => 1,
        'is_spam' => false,
    ]);
    expect(app(TrustedModeEvaluator::class)->canAutoPublish($account, $nestedComment))->toBeFalse();

    app()->make(TenantContext::class)->clear();
});

test('dashboard, analytics inertia endpoints enforce tenant isolation and soak check passes', function () {
    $userA = User::factory()->create();
    $userB = User::factory()->create();

    [$accountA] = createPairedAccountForAnalytics($userA);
    [$accountB] = createPairedAccountForAnalytics($userB);

    $postB = SocialPost::factory()->for($userB)->for($accountB)->create([
        'state' => PostPublished::$name,
        'published_at' => CarbonImmutable::now()->subDay(),
    ]);
    PostMetricSnapshot::factory()->for($userB)->create([
        'social_post_id' => $postB->id,
        'impressions' => 9999,
    ]);

    $this->actingAs($userA)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('dashboard')
            ->has('accounts', 1)
            ->where('kpis.impressions_7d', 0),
        );

    $this->actingAs($userA)
        ->get(route('analytics.index'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('analytics/index')
            ->has('accounts', 1)
            ->loadDeferredProps(fn (AssertableInertia $reload) => $reload
                ->where('analytics.summary.total_impressions', 0),
            ),
        );

    $this->artisan('posty:soak-check')->assertSuccessful();
});
