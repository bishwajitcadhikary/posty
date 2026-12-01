<?php

use App\Ai\Agents\CommentTriageAgent;
use App\Ai\Agents\ReplyDraftAgent;
use App\Enums\CommentFilterMode;
use App\Enums\CommentIntent;
use App\Jobs\DraftCommentReplyJob;
use App\Jobs\TriageSocialCommentJob;
use App\Models\CommentDraft;
use App\Models\Commenter;
use App\Models\SocialAccount;
use App\Models\SocialComment;
use App\Models\SocialPost;
use App\Models\TelegramBot;
use App\Models\TelegramConnection;
use App\Models\User;
use App\Services\Ai\AiProviderResolver;
use App\Services\Content\ReplyConstraintEnforcer;
use App\Services\Context\CommentContextAssembler;
use App\Services\Context\ThreadPolicyEvaluator;
use App\Services\Social\PlatformDriverManager;
use App\Services\Telegram\TelegramAlertService;
use Carbon\CarbonImmutable;
use DefStudio\Telegraph\Facades\Telegraph;
use Laravel\Ai\Embeddings;

test('updating approval timeout and comment filter takes effect immediately without redeployment', function () {
    Telegraph::fake();
    Embeddings::fake();
    ReplyDraftAgent::fake([
        ['reply_text' => 'Updated timeout draft.', 'detected_language' => 'en'],
    ]);

    $user = User::factory()->create();
    $account = SocialAccount::factory()->for($user)->create();

    $this->actingAs($user);

    $this->patch(route('accounts.settings.update', $account), [
        'approval_timeout_hours' => 2,
        'ai_monthly_spend_cap_usd' => 2.50,
        'ai_warning_threshold_percent' => 80,
        'comment_approval_filter' => CommentFilterMode::AllNonSpam->value,
        'max_nested_reply_depth' => 0,
        'daily_new_post_limit' => 2,
        'quiet_hours_start' => '00:00',
        'quiet_hours_end' => '07:00',
        'timezone' => 'UTC',
        'gap_fill_interval_minutes' => 15,
        'reply_max_sentences' => 2,
        'post_max_characters' => 500,
        'default_language' => 'en',
        'match_commenter_language' => true,
        'trusted_mode_min_confidence' => 0.9,
        'trusted_mode_daily_cap' => 10,
        'evergreen_recycle_min_age_days' => 60,
    ])->assertRedirect();

    $post = SocialPost::factory()->for($user)->for($account)->create();
    $commenter = Commenter::factory()->for($user)->for($account)->create();
    $comment = SocialComment::factory()->for($user)->for($account)->for($post)->for($commenter)->create([
        'intent' => CommentIntent::ProductQuestion,
        'is_spam' => false,
    ]);

    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-11-30 12:00:00'));

    (new DraftCommentReplyJob($comment->id, $user->id))->handle(
        app(CommentContextAssembler::class),
        app(AiProviderResolver::class),
        app(ReplyConstraintEnforcer::class),
        app(PlatformDriverManager::class),
    );

    $draft = CommentDraft::withoutTenantScope()->where('social_comment_id', $comment->id)->firstOrFail();

    expect($draft->expires_at->toDateTimeString())->toBe('2026-11-30 14:00:00');

    CarbonImmutable::setTestNow();
});

test('pausing an account via telegram immediately halts triage and drafting', function () {
    Telegraph::fake();
    CommentTriageAgent::fake();

    $user = User::factory()->create();
    $account = SocialAccount::factory()->for($user)->create(['is_paused' => false]);
    $bot = TelegramBot::factory()->systemDefault()->create(['webhook_secret' => 'live-cfg-secret']);
    $chat = $bot->chats()->create(['chat_id' => '991122', 'name' => 'Control']);
    TelegramConnection::factory()->for($user)->for($account)->create([
        'telegraph_bot_id' => $bot->id,
        'telegraph_chat_id' => $chat->id,
        'authorized_telegram_user_ids' => [445566],
    ]);

    $this->postJson(
        route('telegraph.webhook', ['webhook_key' => $bot->webhook_key]),
        [
            'update_id' => 1,
            'message' => [
                'message_id' => 1,
                'from' => ['id' => 445566, 'is_bot' => false, 'first_name' => 'Owner'],
                'chat' => ['id' => 991122, 'type' => 'private'],
                'date' => time(),
                'text' => '/pause',
            ],
        ],
        ['X-Telegram-Bot-Api-Secret-Token' => 'live-cfg-secret'],
    )->assertNoContent();

    $comment = SocialComment::factory()->for($user)->for($account)->create();
    (new TriageSocialCommentJob($comment->id, $user->id))->handle(
        app(AiProviderResolver::class),
        app(TelegramAlertService::class),
        app(ThreadPolicyEvaluator::class),
    );

    CommentTriageAgent::assertNeverPrompted();
});
