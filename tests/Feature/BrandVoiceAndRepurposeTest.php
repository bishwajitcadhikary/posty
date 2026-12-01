<?php

use App\Ai\Agents\BrandVoiceExtractorAgent;
use App\Ai\Agents\CommentTriageAgent;
use App\Ai\Agents\ConversationStopAgent;
use App\Ai\Agents\CrossPlatformRepurposeAgent;
use App\Ai\Agents\ReplyDraftAgent;
use App\Data\AccountSettingsData;
use App\Data\BrandVoiceProfileData;
use App\Enums\CommentIntent;
use App\Enums\SocialPlatform;
use App\Jobs\AnalyzeBrandVoiceJob;
use App\Jobs\PublishSocialPostJob;
use App\Jobs\SendPostApprovalCardJob;
use App\Jobs\TriageSocialCommentJob;
use App\Models\BrandVoiceExample;
use App\Models\Campaign;
use App\Models\CommentDraft;
use App\Models\Commenter;
use App\Models\SocialAccount;
use App\Models\SocialComment;
use App\Models\SocialPost;
use App\Models\TelegramBot;
use App\Models\TelegramConnection;
use App\Models\User;
use App\Services\Ai\AiProviderResolver;
use App\Services\Content\CrossPlatformRepurposer;
use App\Services\Context\ThreadPolicyEvaluator;
use App\Services\Telegram\TelegramAlertService;
use App\States\SocialPost\Approved;
use App\States\SocialPost\PendingApproval;
use App\States\SocialPost\Rejected;
use App\States\SocialPost\Scheduled;
use DefStudio\Telegraph\Facades\Telegraph;
use Illuminate\Support\Facades\Queue;

test('analyze brand voice job extracts profile from edit diffs while preserving manual locked rules', function () {
    BrandVoiceExtractorAgent::fake([
        [
            'tone_summary' => 'Direct, tactical, zero fluff.',
            'preferred_phrases' => ['ship fast', 'in practice'],
            'sentence_rhythm' => 'Short punchy sentences.',
            'banned_cliches' => ['game changer', 'delve into'],
            'off_limit_topics' => ['crypto'],
        ],
    ]);

    $user = User::factory()->create();
    $account = SocialAccount::factory()->for($user)->create([
        'brand_voice' => new BrandVoiceProfileData(
            manual_locked_rules: ['Never mention CompetitorX'],
        ),
    ]);

    BrandVoiceExample::factory()->for($user)->for($account)->create([
        'example_type' => 'reply_edited',
        'original_draft' => 'This is a game changer!',
        'final_text' => 'In practice, shipping fast wins.',
    ]);
    BrandVoiceExample::factory()->for($user)->for($account)->create([
        'example_type' => 'post_rejected',
        'original_draft' => 'Let us delve into crypto.',
        'final_text' => null,
    ]);

    (new AnalyzeBrandVoiceJob($account->id, $user->id))->handle(app(AiProviderResolver::class));

    $voice = $account->fresh()->brand_voice;

    expect($voice->tone_summary)->toBe('Direct, tactical, zero fluff.')
        ->and($voice->preferred_phrases)->toBe(['ship fast', 'in practice'])
        ->and($voice->banned_cliches)->toBe(['game changer', 'delve into'])
        ->and($voice->manual_locked_rules)->toBe(['Never mention CompetitorX'])
        ->and($voice->last_analyzed_at)->not->toBeNull();
});

test('cross platform repurposer creates native variants respecting each platform character limit', function () {
    $user = User::factory()->create();

    $xSettings = AccountSettingsData::defaultsForPlatform(280);
    $xSettings->post_max_characters = 280;
    $xAccount = SocialAccount::factory()->for($user)->create([
        'platform' => SocialPlatform::X,
        'handle' => 'x_handle',
        'settings' => $xSettings,
    ]);

    $threadsSettings = AccountSettingsData::defaultsForPlatform(500);
    $threadsSettings->post_max_characters = 500;
    $threadsAccount = SocialAccount::factory()->for($user)->create([
        'platform' => SocialPlatform::Threads,
        'handle' => 'threads_handle',
        'settings' => $threadsSettings,
    ]);

    $liSettings = AccountSettingsData::defaultsForPlatform(3000);
    $liSettings->post_max_characters = 3000;
    $liAccount = SocialAccount::factory()->for($user)->create([
        'platform' => SocialPlatform::LinkedIn,
        'handle' => 'li_handle',
        'settings' => $liSettings,
    ]);

    CrossPlatformRepurposeAgent::fake([
        [
            'variants' => [
                [
                    'social_account_id' => $xAccount->id,
                    'body' => str_repeat('x', 320),
                    'first_comment_url' => 'https://example.com/launch',
                    'visual_strategy' => 'none',
                    'visual_payload' => null,
                    'alt_text' => null,
                ],
                [
                    'social_account_id' => $threadsAccount->id,
                    'body' => 'Threads launch take without inline links.',
                    'first_comment_url' => 'https://example.com/launch',
                    'visual_strategy' => 'none',
                    'visual_payload' => null,
                    'alt_text' => null,
                ],
                [
                    'social_account_id' => $liAccount->id,
                    'body' => str_repeat('L', 800),
                    'first_comment_url' => 'https://example.com/launch',
                    'visual_strategy' => 'none',
                    'visual_payload' => null,
                    'alt_text' => null,
                ],
            ],
        ],
    ]);

    $campaign = Campaign::factory()->for($user)->create();
    $posts = app(CrossPlatformRepurposer::class)->repurpose(
        $campaign,
        collect([$xAccount, $threadsAccount, $liAccount]),
    );

    expect($posts)->toHaveCount(3);
    $xPost = $posts->firstWhere('social_account_id', $xAccount->id);
    $liPost = $posts->firstWhere('social_account_id', $liAccount->id);

    expect(mb_strlen($xPost->body))->toBeLessThanOrEqual(280)
        ->and(mb_strlen($liPost->body))->toBe(800)
        ->and($xPost->origin)->toBe('repurposed')
        ->and($xPost->state)->toBeInstanceOf(PendingApproval::class);
});

test('telegram bundle callbacks approve, schedule, reject, and review child posts atomically', function () {
    Telegraph::fake();
    Queue::fake([PublishSocialPostJob::class, SendPostApprovalCardJob::class]);

    $user = User::factory()->create();
    $account = SocialAccount::factory()->for($user)->create();
    $bot = TelegramBot::factory()->systemDefault()->create(['webhook_secret' => 'bundle-secret']);
    $chat = $bot->chats()->create(['chat_id' => '445500', 'name' => 'Bundle Chat']);
    TelegramConnection::factory()->for($user)->for($account)->create([
        'telegraph_bot_id' => $bot->id,
        'telegraph_chat_id' => $chat->id,
        'authorized_telegram_user_ids' => [334455],
    ]);

    $tgUrl = route('telegraph.webhook', ['webhook_key' => $bot->webhook_key]);
    $headers = ['X-Telegram-Bot-Api-Secret-Token' => 'bundle-secret'];

    $sendBundleCallback = function (string $action, int $campaignId, int $updateId) use ($tgUrl, $headers): void {
        $this->postJson($tgUrl, [
            'update_id' => $updateId,
            'callback_query' => [
                'id' => 5000 + $updateId,
                'from' => ['id' => 334455, 'is_bot' => false, 'first_name' => 'Owner'],
                'message' => [
                    'message_id' => 90,
                    'chat' => ['id' => 445500, 'type' => 'private'],
                    'date' => time(),
                    'text' => 'Bundle',
                ],
                'data' => "action:{$action};id:{$campaignId}",
            ],
        ], $headers)->assertNoContent();
    };

    // Approve All
    $c1 = Campaign::factory()->for($user)->create();
    $p1 = SocialPost::factory()->for($user)->for($account)->create(['campaign_id' => $c1->id, 'state' => PendingApproval::class]);
    $p2 = SocialPost::factory()->for($user)->for($account)->create(['campaign_id' => $c1->id, 'state' => PendingApproval::class]);
    $sendBundleCallback('approve_bundle', $c1->id, 1);
    expect($p1->fresh()->state)->toBeInstanceOf(Approved::class)
        ->and($p2->fresh()->state)->toBeInstanceOf(Approved::class);
    Queue::assertPushed(PublishSocialPostJob::class, 2);

    // Schedule All
    $c2 = Campaign::factory()->for($user)->create();
    $p3 = SocialPost::factory()->for($user)->for($account)->create(['campaign_id' => $c2->id, 'state' => PendingApproval::class]);
    $sendBundleCallback('schedule_bundle', $c2->id, 2);
    expect($p3->fresh()->state)->toBeInstanceOf(Scheduled::class)
        ->and($p3->fresh()->scheduled_for)->not->toBeNull();

    // Reject All
    $c3 = Campaign::factory()->for($user)->create();
    $p4 = SocialPost::factory()->for($user)->for($account)->create(['campaign_id' => $c3->id, 'state' => PendingApproval::class]);
    $sendBundleCallback('reject_bundle', $c3->id, 3);
    expect($p4->fresh()->state)->toBeInstanceOf(Rejected::class);

    // Review Individually
    $c4 = Campaign::factory()->for($user)->create();
    SocialPost::factory()->for($user)->for($account)->create(['campaign_id' => $c4->id, 'state' => PendingApproval::class]);
    SocialPost::factory()->for($user)->for($account)->create(['campaign_id' => $c4->id, 'state' => PendingApproval::class]);
    $sendBundleCallback('review_bundle', $c4->id, 4);
    Queue::assertPushed(SendPostApprovalCardJob::class, 2);
});

test('nested thread depth ceiling and conversation stop agent prevent endless reply loops', function () {
    Telegraph::fake();
    Queue::fake();

    $user = User::factory()->create();

    // Depth 0 blocks nested depth 1
    $settings0 = AccountSettingsData::defaultsForPlatform(500);
    $settings0->max_nested_reply_depth = 0;
    $acc0 = SocialAccount::factory()->for($user)->create(['settings' => $settings0]);
    $post0 = SocialPost::factory()->for($user)->for($acc0)->create();
    $commenter0 = Commenter::factory()->for($user)->for($acc0)->create();
    $nested1 = SocialComment::factory()->for($user)->for($acc0)->for($post0)->for($commenter0)->create(['depth' => 1]);

    $evaluator = app(ThreadPolicyEvaluator::class);
    expect($evaluator->isEligibleForReply($nested1))->toBeFalse();

    // Depth 2 allows depth 1-2 and blocks depth 3
    $settings2 = AccountSettingsData::defaultsForPlatform(500);
    $settings2->max_nested_reply_depth = 2;
    $acc2 = SocialAccount::factory()->for($user)->create(['settings' => $settings2]);
    $post2 = SocialPost::factory()->for($user)->for($acc2)->create();
    $commenter2 = Commenter::factory()->for($user)->for($acc2)->create();

    $d1 = SocialComment::factory()->for($user)->for($acc2)->for($post2)->for($commenter2)->create(['depth' => 1]);
    $d2 = SocialComment::factory()->for($user)->for($acc2)->for($post2)->for($commenter2)->create(['depth' => 2]);
    $d3 = SocialComment::factory()->for($user)->for($acc2)->for($post2)->for($commenter2)->create(['depth' => 3]);

    expect($evaluator->isEligibleForReply($d1))->toBeTrue()
        ->and($evaluator->isEligibleForReply($d2))->toBeTrue()
        ->and($evaluator->isEligibleForReply($d3))->toBeFalse();

    // ConversationStopAgent returning should_stop = true halts drafting cleanly
    CommentTriageAgent::fake([
        [
            'intent' => CommentIntent::Praise->value,
            'confidence' => 0.9,
            'language' => 'en',
            'is_spam' => false,
            'needs_priority_alert' => false,
            'reasoning' => 'User said thanks.',
        ],
    ]);
    ConversationStopAgent::fake([
        [
            'should_stop' => true,
            'reason' => 'Simple acknowledgment / thanks.',
        ],
    ]);
    ReplyDraftAgent::fake();

    (new TriageSocialCommentJob($d1->id, $user->id))->handle(
        app(AiProviderResolver::class),
        app(TelegramAlertService::class),
        $evaluator,
    );

    ReplyDraftAgent::assertNeverPrompted();
    expect(CommentDraft::withoutTenantScope()->where('social_comment_id', $d1->id)->count())->toBe(0);
});
