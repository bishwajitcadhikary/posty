<?php

use App\Ai\Agents\CommentTriageAgent;
use App\Ai\Agents\ReplyDraftAgent;
use App\Data\AccountSettingsData;
use App\Data\PlatformCapabilitiesData;
use App\Enums\CommentFilterMode;
use App\Enums\CommentIntent;
use App\Enums\SocialPlatform;
use App\Jobs\ExpirePendingDraftsJob;
use App\Jobs\GapFillAccountCommentsJob;
use App\Jobs\TriageSocialCommentJob;
use App\Models\BrandVoiceExample;
use App\Models\CommentDraft;
use App\Models\Commenter;
use App\Models\SocialAccount;
use App\Models\SocialComment;
use App\Models\SocialPost;
use App\Models\TelegramBot;
use App\Models\TelegramConnection;
use App\Models\User;
use App\Services\Ai\AiProviderResolver;
use App\Services\Comments\CommentIngestionService;
use App\Services\Content\ReplyConstraintEnforcer;
use App\Services\Context\ThreadPolicyEvaluator;
use App\Services\Social\Connectors\ThreadsConnector;
use App\Services\Social\PlatformDriverManager;
use App\Services\Telegram\ApprovalCardSender;
use App\Services\Telegram\TelegramAlertService;
use App\States\CommentDraft\Expired;
use App\States\CommentDraft\Published;
use App\States\CommentDraft\Rejected;
use App\States\CommentDraft\Superseded;
use Carbon\CarbonImmutable;
use DefStudio\Telegraph\Facades\Telegraph;
use Laravel\Ai\Embeddings;
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;
use Spatie\WebhookClient\WebhookConfigRepository;

function setupConnectedAccount(): array
{
    $user = User::factory()->create();
    $account = SocialAccount::factory()->for($user)->create([
        'platform' => SocialPlatform::Threads,
        'platform_account_id' => 'threads-acc-1',
        'handle' => 'posty_owner',
    ]);
    $bot = TelegramBot::factory()->systemDefault()->create([
        'webhook_secret' => 'tg-secret-1',
    ]);
    $chat = $bot->chats()->create([
        'chat_id' => '888001',
        'name' => 'Owner Approvals',
    ]);
    $connection = TelegramConnection::factory()->for($user)->for($account)->create([
        'telegraph_bot_id' => $bot->id,
        'telegraph_chat_id' => $chat->id,
        'authorized_telegram_user_ids' => [777111],
        'pairing_code' => null,
        'pairing_expires_at' => null,
    ]);

    return [$user, $account, $bot, $chat, $connection];
}

test('full happy path webhook to triage to draft to telegram approve publishes strictly once', function () {
    Telegraph::fake();
    Embeddings::fake();
    CommentTriageAgent::fake([
        [
            'intent' => CommentIntent::ProductQuestion->value,
            'confidence' => 0.94,
            'language' => 'en',
            'is_spam' => false,
            'needs_priority_alert' => false,
            'reasoning' => 'User asked how pricing works.',
        ],
    ]);
    ReplyDraftAgent::fake([
        [
            'reply_text' => 'Our starter plan includes 500 posts per month.',
            'detected_language' => 'en',
        ],
    ]);

    [, $account, $bot] = setupConnectedAccount();

    $publishCalls = 0;
    $connector = new ThreadsConnector;
    $connector->withMockClient(new MockClient([
        '*/threads' => MockResponse::make(['id' => 'container-1'], 200),
        '*/threads_publish' => function () use (&$publishCalls): MockResponse {
            $publishCalls++;

            return MockResponse::make(['id' => 'published-reply-999'], 200);
        },
    ]));
    $this->app->instance(ThreadsConnector::class, $connector);

    config()->set('webhook-client.configs.0.signing_secret', 'meta-secret');
    $this->app->forgetInstance(WebhookConfigRepository::class);

    $payload = json_encode([
        'object' => 'threads',
        'entry' => [[
            'id' => 'threads-acc-1',
            'changes' => [[
                'field' => 'replies',
                'value' => [
                    'id' => 'comment-100',
                    'text' => 'How does pricing work?',
                    'username' => 'curious_dev',
                    'from' => ['id' => 'user-55', 'name' => 'Curious Dev'],
                    'root_post' => ['id' => 'post-100'],
                ],
            ]],
        ]],
    ]);
    $sig = 'sha256='.hash_hmac('sha256', (string) $payload, 'meta-secret');

    // Deliver same webhook twice to verify webhook idempotency
    $this->call('POST', '/webhooks/threads', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_X_HUB_SIGNATURE_256' => $sig,
    ], (string) $payload)->assertOk();

    $this->call('POST', '/webhooks/threads', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_X_HUB_SIGNATURE_256' => $sig,
    ], (string) $payload)->assertOk();

    expect(SocialComment::withoutTenantScope()->count())->toBe(1)
        ->and(CommentDraft::withoutTenantScope()->count())->toBe(1);

    $draft = CommentDraft::withoutTenantScope()->firstOrFail();

    // Tap Approve twice (double-tap idempotency)
    $tgUrl = route('telegraph.webhook', ['webhook_key' => $bot->webhook_key]);
    $tgHeaders = ['X-Telegram-Bot-Api-Secret-Token' => 'tg-secret-1'];

    $callbackPayload = fn (int $updateId): array => [
        'update_id' => $updateId,
        'callback_query' => [
            'id' => 1000 + $updateId,
            'from' => ['id' => 777111, 'is_bot' => false, 'first_name' => 'Owner'],
            'message' => [
                'message_id' => 50,
                'chat' => ['id' => 888001, 'type' => 'private'],
                'date' => time(),
                'text' => 'Approval card',
            ],
            'data' => "action:approve_reply;id:{$draft->id}",
        ],
    ];

    $this->postJson($tgUrl, $callbackPayload(1), $tgHeaders)->assertNoContent();
    $this->postJson($tgUrl, $callbackPayload(2), $tgHeaders)->assertNoContent();

    $draft->refresh();
    expect($publishCalls)->toBe(1)
        ->and($draft->state)->toBeInstanceOf(Published::class)
        ->and($draft->published_platform_reply_id)->toBe('published-reply-999')
        ->and(BrandVoiceExample::withoutTenantScope()->where('example_type', 'reply_approved')->count())->toBe(1);
});

test('unauthorized telegram user tapping approve is rejected and nothing publishes', function () {
    Telegraph::fake();

    [$user, $account, $bot] = setupConnectedAccount();
    $draft = CommentDraft::factory()->for($user)->for($account)->create();

    $this->postJson(
        route('telegraph.webhook', ['webhook_key' => $bot->webhook_key]),
        [
            'update_id' => 10,
            'callback_query' => [
                'id' => 1010,
                'from' => ['id' => 999999, 'is_bot' => false, 'first_name' => 'Intruder'],
                'message' => [
                    'message_id' => 50,
                    'chat' => ['id' => 888001, 'type' => 'private'],
                    'date' => time(),
                    'text' => 'Card',
                ],
                'data' => "action:approve_reply;id:{$draft->id}",
            ],
        ],
        ['X-Telegram-Bot-Api-Secret-Token' => 'tg-secret-1'],
    )->assertNoContent();

    expect($draft->fresh()->state)->not->toBeInstanceOf(Published::class)
        ->and($draft->fresh()->decision)->toBeNull();
});

test('edit flow via reply_to_message publishes exact verbatim text and records reply_edited', function () {
    Telegraph::fake();

    [$user, $account, $bot] = setupConnectedAccount();
    $post = SocialPost::factory()->for($user)->for($account)->create();
    $commenter = Commenter::factory()->for($user)->for($account)->create();
    $comment = SocialComment::factory()->for($user)->for($account)->for($post)->for($commenter)->create();
    $draft = CommentDraft::factory()->for($user)->for($account)->for($comment)->create([
        'draft_text' => 'Original AI text',
    ]);

    $connector = new ThreadsConnector;
    $connector->withMockClient(new MockClient([
        '*/threads' => MockResponse::make(['id' => 'c-1'], 200),
        '*/threads_publish' => MockResponse::make(['id' => 'reply-edited-1'], 200),
    ]));
    $this->app->instance(ThreadsConnector::class, $connector);

    $tgUrl = route('telegraph.webhook', ['webhook_key' => $bot->webhook_key]);
    $headers = ['X-Telegram-Bot-Api-Secret-Token' => 'tg-secret-1'];

    $this->postJson($tgUrl, [
        'update_id' => 20,
        'callback_query' => [
            'id' => 2020,
            'from' => ['id' => 777111, 'is_bot' => false, 'first_name' => 'Owner'],
            'message' => [
                'message_id' => 50,
                'chat' => ['id' => 888001, 'type' => 'private'],
                'date' => time(),
                'text' => 'Card',
            ],
            'data' => "action:edit_reply;id:{$draft->id}",
        ],
    ], $headers)->assertNoContent();

    expect($draft->fresh()->awaiting_edit_reply)->toBeTrue();

    $this->postJson($tgUrl, [
        'update_id' => 21,
        'message' => [
            'message_id' => 61,
            'from' => ['id' => 777111, 'is_bot' => false, 'first_name' => 'Owner'],
            'chat' => ['id' => 888001, 'type' => 'private'],
            'date' => time(),
            'text' => 'Exact owner written reply.',
        ],
    ], $headers)->assertNoContent();

    $draft->refresh();
    expect($draft->state)->toBeInstanceOf(Published::class)
        ->and($draft->final_text)->toBe('Exact owner written reply.')
        ->and($draft->decision)->toBe('edited')
        ->and(BrandVoiceExample::withoutTenantScope()->where('example_type', 'reply_edited')->first()?->final_text)
        ->toBe('Exact owner written reply.');
});

test('reject publishes nothing and records reply_rejected while regenerate supersedes v1', function () {
    Telegraph::fake();
    Embeddings::fake();
    ReplyDraftAgent::fake([
        ['reply_text' => 'Short version.', 'detected_language' => 'en'],
    ]);

    [$user, $account, $bot] = setupConnectedAccount();
    $post = SocialPost::factory()->for($user)->for($account)->create();
    $commenter = Commenter::factory()->for($user)->for($account)->create();
    $comment1 = SocialComment::factory()->for($user)->for($account)->for($post)->for($commenter)->create();
    $comment2 = SocialComment::factory()->for($user)->for($account)->for($post)->for($commenter)->create();
    $draft1 = CommentDraft::factory()->for($user)->for($account)->for($comment1)->create(['version' => 1]);
    $draft2 = CommentDraft::factory()->for($user)->for($account)->for($comment2)->create(['version' => 1]);

    $tgUrl = route('telegraph.webhook', ['webhook_key' => $bot->webhook_key]);
    $headers = ['X-Telegram-Bot-Api-Secret-Token' => 'tg-secret-1'];

    $this->postJson($tgUrl, [
        'update_id' => 30,
        'callback_query' => [
            'id' => 3030,
            'from' => ['id' => 777111, 'is_bot' => false, 'first_name' => 'Owner'],
            'message' => [
                'message_id' => 70,
                'chat' => ['id' => 888001, 'type' => 'private'],
                'date' => time(),
                'text' => 'Card',
            ],
            'data' => "action:reject_reply;id:{$draft1->id}",
        ],
    ], $headers)->assertNoContent();

    expect($draft1->fresh()->state)->toBeInstanceOf(Rejected::class)
        ->and($draft1->fresh()->published_platform_reply_id)->toBeNull()
        ->and(BrandVoiceExample::withoutTenantScope()->where('example_type', 'reply_rejected')->count())->toBe(1);

    $this->postJson($tgUrl, [
        'update_id' => 31,
        'callback_query' => [
            'id' => 3031,
            'from' => ['id' => 777111, 'is_bot' => false, 'first_name' => 'Owner'],
            'message' => [
                'message_id' => 71,
                'chat' => ['id' => 888001, 'type' => 'private'],
                'date' => time(),
                'text' => 'Card 2',
            ],
            'data' => "action:regen_reply;id:{$draft2->id};tone:shorter",
        ],
    ], $headers)->assertNoContent();

    expect($draft2->fresh()->state)->toBeInstanceOf(Superseded::class)
        ->and(CommentDraft::withoutTenantScope()->where('social_comment_id', $draft2->social_comment_id)->where('version', 2)->exists())->toBeTrue();
});

test('spam comment stops at triage without drafting and priority lead triggers alert', function () {
    Telegraph::fake();
    Embeddings::fake();

    CommentTriageAgent::fake([
        [
            'intent' => CommentIntent::SpamAbuse->value,
            'confidence' => 0.99,
            'language' => 'en',
            'is_spam' => true,
            'needs_priority_alert' => false,
            'reasoning' => 'Crypto scam link.',
        ],
        [
            'intent' => CommentIntent::HighValueLead->value,
            'confidence' => 0.95,
            'language' => 'en',
            'is_spam' => false,
            'needs_priority_alert' => true,
            'reasoning' => 'Enterprise inquiry.',
        ],
    ]);
    ReplyDraftAgent::fake([
        ['reply_text' => 'Happy to share enterprise details!', 'detected_language' => 'en'],
    ]);

    [$user, $account] = setupConnectedAccount();
    $post = SocialPost::factory()->for($user)->for($account)->create();
    $commenter = Commenter::factory()->for($user)->for($account)->create();

    $spam = SocialComment::factory()->for($user)->for($account)->for($post)->for($commenter)->create(['body' => 'Buy cheap crypto!']);
    (new TriageSocialCommentJob($spam->id, $user->id))->handle(
        app(AiProviderResolver::class),
        app(TelegramAlertService::class),
        app(ThreadPolicyEvaluator::class),
    );

    expect($spam->fresh()->is_spam)->toBeTrue()
        ->and(CommentDraft::withoutTenantScope()->where('social_comment_id', $spam->id)->count())->toBe(0);

    $lead = SocialComment::factory()->for($user)->for($account)->for($post)->for($commenter)->create(['body' => 'We need 50 seats for our agency!']);
    (new TriageSocialCommentJob($lead->id, $user->id))->handle(
        app(AiProviderResolver::class),
        app(TelegramAlertService::class),
        app(ThreadPolicyEvaluator::class),
    );

    expect($lead->fresh()->needs_priority_alert)->toBeTrue()
        ->and(CommentDraft::withoutTenantScope()->where('social_comment_id', $lead->id)->count())->toBe(1);

    Telegraph::assertSentData(DefStudio\Telegraph\Telegraph::ENDPOINT_MESSAGE, ['text' => 'Priority Comment Alert'], exact: false);
});

test('reply constraint enforcer strips unprompted hashtags links and emojis', function () {
    $enforcer = new ReplyConstraintEnforcer;
    $settings = AccountSettingsData::defaultsForPlatform(500);
    $caps = new PlatformCapabilitiesData(500, 500, true, true, true, true, true);

    $cleaned = $enforcer->enforce(
        'Thanks for reaching out! 😊 Check https://example.com #SaaS #Growth',
        'Nice post!',
        $settings,
        $caps,
    );

    expect($cleaned)->toBe('Thanks for reaching out! Check');
});

test('expire pending drafts job expires overdue drafts without publishing and sends one notice', function () {
    Telegraph::fake();

    [$user, $account] = setupConnectedAccount();
    $draft = CommentDraft::factory()->for($user)->for($account)->create([
        'expires_at' => CarbonImmutable::now()->subMinute(),
    ]);

    (new ExpirePendingDraftsJob)->handle(
        app(ApprovalCardSender::class),
        app(TelegramAlertService::class),
    );

    expect($draft->fresh()->state)->toBeInstanceOf(Expired::class)
        ->and($draft->fresh()->published_platform_reply_id)->toBeNull();

    Telegraph::assertSentData(DefStudio\Telegraph\Telegraph::ENDPOINT_MESSAGE, ['text' => 'Reply Draft Expired'], exact: false);
});

test('gap fill catches missed comments and ignores already ingested ids', function () {
    Telegraph::fake();
    Embeddings::fake();
    CommentTriageAgent::fake([
        [
            'intent' => CommentIntent::Praise->value,
            'confidence' => 0.9,
            'language' => 'en',
            'is_spam' => false,
            'needs_priority_alert' => false,
            'reasoning' => 'Compliment.',
        ],
    ]);
    ReplyDraftAgent::fake([
        ['reply_text' => 'Thank you!', 'detected_language' => 'en'],
    ]);

    [$user, $account] = setupConnectedAccount();
    $post = SocialPost::factory()->for($user)->for($account)->create([
        'platform_post_id' => 'post-gap-1',
    ]);
    SocialComment::factory()->for($user)->for($account)->for($post)->create([
        'platform_comment_id' => 'already-known-1',
    ]);

    $connector = new ThreadsConnector;
    $connector->withMockClient(new MockClient([
        '*/threads*' => MockResponse::make(['data' => []], 200),
        '*/post-gap-1/replies*' => MockResponse::make([
            'data' => [
                ['id' => 'already-known-1', 'text' => 'Old comment', 'username' => 'old_user'],
                ['id' => 'missed-comment-2', 'text' => 'Great breakdown!', 'username' => 'new_user'],
            ],
        ], 200),
    ]));
    $this->app->instance(ThreadsConnector::class, $connector);

    (new GapFillAccountCommentsJob($account->id, $user->id))->handle(
        app(PlatformDriverManager::class),
        app(CommentIngestionService::class),
    );

    expect(SocialComment::withoutTenantScope()->where('platform_comment_id', 'missed-comment-2')->exists())->toBeTrue()
        ->and(SocialComment::withoutTenantScope()->where('platform_comment_id', 'already-known-1')->count())->toBe(1)
        ->and($account->fresh()->last_gap_fill_at)->not->toBeNull();
});

test('comment approval filter skips praise when set to high_value_and_questions', function () {
    Telegraph::fake();
    CommentTriageAgent::fake([
        [
            'intent' => CommentIntent::Praise->value,
            'confidence' => 0.95,
            'language' => 'en',
            'is_spam' => false,
            'needs_priority_alert' => false,
            'reasoning' => 'Simple praise.',
        ],
    ]);

    [$user, $account] = setupConnectedAccount();
    $settings = $account->settings;
    $settings->comment_approval_filter = CommentFilterMode::HighValueAndQuestions;
    $account->update(['settings' => $settings]);

    $comment = SocialComment::factory()->for($user)->for($account)->create(['body' => 'Love this!']);
    (new TriageSocialCommentJob($comment->id, $user->id))->handle(
        app(AiProviderResolver::class),
        app(TelegramAlertService::class),
        app(ThreadPolicyEvaluator::class),
    );

    expect(CommentDraft::withoutTenantScope()->where('social_comment_id', $comment->id)->count())->toBe(0);
});
