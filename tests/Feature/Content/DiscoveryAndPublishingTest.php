<?php

use App\Ai\Agents\PostDraftAgent;
use App\Ai\Agents\TopicDiscoveryAgent;
use App\Data\AccountSettingsData;
use App\Enums\PillarFormat;
use App\Enums\SocialPlatform;
use App\Jobs\AttachFirstCommentLinkJob;
use App\Jobs\DiscoverAccountTopicsJob;
use App\Jobs\GenerateAutonomousPostJob;
use App\Jobs\PublishScheduledPostsJob;
use App\Jobs\PublishSocialPostJob;
use App\Models\ContentSource;
use App\Models\DiscoveredTopic;
use App\Models\SocialAccount;
use App\Models\SocialPost;
use App\Models\TelegramBot;
use App\Models\TelegramConnection;
use App\Models\User;
use App\Services\Ai\AiProviderResolver;
use App\Services\Discovery\Fetchers\RssNewsletterFetcher;
use App\Services\Discovery\UrlCanonicalizer;
use App\Services\Media\VisualCardRenderer;
use App\Services\Scheduling\SmartScheduleCalculator;
use App\Services\Social\Connectors\ThreadsConnector;
use App\Services\Social\PlatformDriverManager;
use App\Services\Telegram\TelegramAlertService;
use App\Services\Vector\VectorSearchService;
use App\States\SocialPost\PendingApproval;
use App\States\SocialPost\Published;
use App\States\SocialPost\Scheduled;
use Carbon\CarbonImmutable;
use DefStudio\Telegraph\Facades\Telegraph;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Laravel\Ai\Embeddings;
use Laravel\Ai\Image as AiImage;
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;

test('rss fetcher parses feed items and honors etag 304 not modified', function () {
    $user = User::factory()->create();
    $account = SocialAccount::factory()->for($user)->create();
    $source = ContentSource::factory()->for($user)->for($account)->create([
        'type' => 'rss',
        'url_or_query' => 'https://example.com/feed.xml',
    ]);

    $rssXml = <<<'XML'
<?xml version="1.0" encoding="UTF-8" ?>
<rss version="2.0"><channel><title>Tech</title>
<item><title>Laravel 13 Released</title><link>https://example.com/posts/l13?utm_source=rss</link><description>Big release.</description></item>
</channel></rss>
XML;

    Http::fake([
        'https://example.com/feed.xml' => Http::sequence()
            ->push($rssXml, 200, ['ETag' => '"etag-v1"'])
            ->push('', 304),
    ]);

    $fetcher = new RssNewsletterFetcher;

    $first = $fetcher->fetch($source);
    expect($first)->toHaveCount(1)
        ->and($first->first()->title)->toBe('Laravel 13 Released')
        ->and($source->fresh()->etag)->toBe('"etag-v1"');

    $second = $fetcher->fetch($source->fresh());
    expect($second)->toBeEmpty();
});

test('url canonicalization and vector semantic deduplication prevent duplicate topics', function () {
    Telegraph::fake();
    $sharedVector = array_fill(0, 1536, 0.02);
    Embeddings::fake([
        [$sharedVector],
        [$sharedVector],
    ]);
    TopicDiscoveryAgent::fake([
        ['relevance_score' => 0.91, 'proposed_angle' => 'Great angle'],
    ]);

    $user = User::factory()->create();
    $account = SocialAccount::factory()->for($user)->create();
    $source = ContentSource::factory()->for($user)->for($account)->create([
        'type' => 'rss',
        'url_or_query' => 'https://example.com/rss.xml',
    ]);

    $rssXml = <<<'XML'
<?xml version="1.0" encoding="UTF-8" ?>
<rss version="2.0"><channel><title>News</title>
<item><title>AI Agents in 2026</title><link>https://example.com/ai-agents?utm_medium=social</link><description>Deep dive into agents.</description></item>
<item><title>AI Agents in 2026 (Copy)</title><link>https://example.com/ai-agents?fbclid=123</link><description>Deep dive into agents.</description></item>
<item><title>Agents for Autonomous Teams</title><link>https://another-site.com/autonomous-agents</link><description>Deep dive into agents.</description></item>
</channel></rss>
XML;

    Http::fake(['https://example.com/rss.xml' => Http::response($rssXml, 200)]);

    (new DiscoverAccountTopicsJob($account->id, $user->id))->handle(
        app(UrlCanonicalizer::class),
        app(VectorSearchService::class),
        app(AiProviderResolver::class),
    );

    expect(DiscoveredTopic::withoutTenantScope()->where('status', 'queued')->count())->toBe(1)
        ->and(DiscoveredTopic::withoutTenantScope()->where('status', 'duplicate')->count())->toBe(1)
        ->and(DiscoveredTopic::withoutTenantScope()->count())->toBe(2);
});

test('autonomous post generation rotates pillar formats, respects daily cap, and caps platform characters', function () {
    Telegraph::fake();
    Embeddings::fake();
    Queue::fake();

    PostDraftAgent::fake([
        [
            'body' => str_repeat('a', 350).' https://example.com/source',
            'first_comment_url' => 'https://example.com/source',
            'visual_strategy' => 'none',
            'visual_payload' => null,
            'alt_text' => null,
        ],
        [
            'body' => 'Second post in a different pillar.',
            'first_comment_url' => 'https://example.com/second',
            'visual_strategy' => 'none',
            'visual_payload' => null,
            'alt_text' => null,
        ],
    ]);

    $user = User::factory()->create();
    $settings = AccountSettingsData::defaultsForPlatform(280);
    $settings->daily_new_post_limit = 2;
    $settings->post_max_characters = 280;

    $account = SocialAccount::factory()->for($user)->create([
        'platform' => SocialPlatform::X,
        'settings' => $settings,
    ]);
    $source = ContentSource::factory()->for($user)->for($account)->create();

    $topic1 = DiscoveredTopic::factory()->for($user)->for($account)->for($source)->create(['status' => 'queued']);
    $topic2 = DiscoveredTopic::factory()->for($user)->for($account)->for($source)->create(['status' => 'queued']);
    $topic3 = DiscoveredTopic::factory()->for($user)->for($account)->for($source)->create(['status' => 'queued']);

    $job1 = new GenerateAutonomousPostJob($account->id, $user->id, $topic1->id);
    $job1->handle(app(AiProviderResolver::class), app(PlatformDriverManager::class), app(VisualCardRenderer::class));

    $job2 = new GenerateAutonomousPostJob($account->id, $user->id, $topic2->id);
    $job2->handle(app(AiProviderResolver::class), app(PlatformDriverManager::class), app(VisualCardRenderer::class));

    // Third post same day should be skipped due to daily_new_post_limit = 2
    $job3 = new GenerateAutonomousPostJob($account->id, $user->id, $topic3->id);
    $job3->handle(app(AiProviderResolver::class), app(PlatformDriverManager::class), app(VisualCardRenderer::class));

    $posts = SocialPost::withoutTenantScope()->where('social_account_id', $account->id)->orderBy('id')->get();

    expect($posts)->toHaveCount(2)
        ->and(mb_strlen($posts[0]->body))->toBeLessThanOrEqual(280)
        ->and($posts[0]->body)->not->toContain('https://example.com/source')
        ->and($posts[0]->first_comment_url)->toBe('https://example.com/source')
        ->and($posts[0]->pillar_format)->not->toBe($posts[1]->pillar_format)
        ->and($posts[0]->state)->toBeInstanceOf(PendingApproval::class);
});

test('smart schedule calculator avoids midnight wrap-around quiet hours and spaces posts by 3 hours', function () {
    $user = User::factory()->create();
    $settings = AccountSettingsData::defaultsForPlatform(500);
    $settings->quiet_hours_start = '22:00';
    $settings->quiet_hours_end = '07:00';
    $settings->timezone = 'America/New_York';

    $account = SocialAccount::factory()->for($user)->create(['settings' => $settings]);

    // Existing scheduled post at 07:30 local
    SocialPost::factory()->for($user)->for($account)->create([
        'state' => Scheduled::class,
        'scheduled_for' => CarbonImmutable::parse('2026-12-01 07:30:00', 'America/New_York')->utc(),
    ]);

    $calculator = new SmartScheduleCalculator;
    $from = CarbonImmutable::parse('2026-11-30 23:00:00', 'America/New_York');
    $slot = $calculator->nextSlot($account, $from);
    $localSlot = $slot->setTimezone('America/New_York');

    expect($calculator->isInQuietHours($localSlot, '22:00', '07:00'))->toBeFalse()
        ->and($localSlot->hour)->toBeGreaterThanOrEqual(10);
});

test('visual card renderer attaches ai generated image to post media collection', function () {
    AiImage::fake();

    $user = User::factory()->create();
    $account = SocialAccount::factory()->for($user)->create();
    $post = SocialPost::factory()->for($user)->for($account)->create([
        'alt_text' => 'Minimalist tech chart',
    ]);

    $renderer = new VisualCardRenderer;
    $url = $renderer->attachVisual($post, 'ai_image', 'Minimalist geometric dashboard');

    expect($url)->not->toBeNull()
        ->and($post->fresh()->getMedia('media'))->toHaveCount(1);
});

test('scheduled publish runs once and chains first comment link placement', function () {
    Telegraph::fake();
    Queue::fake([AttachFirstCommentLinkJob::class]);

    $user = User::factory()->create();
    $account = SocialAccount::factory()->for($user)->create([
        'platform' => SocialPlatform::Threads,
        'platform_account_id' => 'threads-pub-1',
    ]);

    $bot = TelegramBot::factory()->systemDefault()->create();
    $chat = $bot->chats()->create(['chat_id' => '666001', 'name' => 'Pub Chat']);
    TelegramConnection::factory()->for($user)->for($account)->create([
        'telegraph_bot_id' => $bot->id,
        'telegraph_chat_id' => $chat->id,
        'authorized_telegram_user_ids' => [111],
    ]);

    $post = SocialPost::factory()->for($user)->for($account)->create([
        'origin' => 'autonomous',
        'platform_post_id' => null,
        'state' => Scheduled::class,
        'pillar_format' => PillarFormat::HotTake,
        'body' => 'Autonomous insight without inline links.',
        'first_comment_url' => 'https://example.com/deep-dive',
        'scheduled_for' => CarbonImmutable::now()->subMinute(),
    ]);

    $connector = new ThreadsConnector;
    $connector->withMockClient(new MockClient([
        '*/threads' => MockResponse::make(['id' => 'container-1'], 200),
        '*/threads_publish' => MockResponse::make(['id' => 'published-post-777'], 200),
    ]));
    $this->app->instance(ThreadsConnector::class, $connector);

    (new PublishSocialPostJob($post->id, $user->id))->handle(
        app(PlatformDriverManager::class),
        app(TelegramAlertService::class),
    );

    expect($post->fresh()->state)->toBeInstanceOf(Published::class)
        ->and($post->fresh()->platform_post_id)->toBe('published-post-777');

    Queue::assertPushed(AttachFirstCommentLinkJob::class, 1);

    // Executing AttachFirstCommentLinkJob posts the source URL as first reply
    (new AttachFirstCommentLinkJob($post->id, $user->id))->handle(app(PlatformDriverManager::class));
    expect($post->fresh()->first_comment_platform_id)->toBe('published-post-777');

    // PublishScheduledPostsJob skips already-published posts
    Queue::fake([PublishSocialPostJob::class]);
    (new PublishScheduledPostsJob)->handle();
    Queue::assertNothingPushed();
});
