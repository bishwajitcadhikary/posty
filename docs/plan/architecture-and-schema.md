# Architecture, Database Schema & Technical Contracts

> Reference specification for all milestones. Read alongside [README.md](./README.md).

---

## 1. Infrastructure & Environment Requirements

- **PostgreSQL 16+ with `pgvector`**: `.env.example` already configures `DB_CONNECTION=pgsql`. Production and staging require `CREATE EXTENSION IF NOT EXISTS vector;`.
- **Redis (`phpredis`)**: Required for Laravel Horizon queues, rate limiting, and atomic `Cache::lock` guards. Update `.env.example` from `database` to `redis` for `QUEUE_CONNECTION`, `CACHE_STORE`, and `SESSION_DRIVER`.
- **Chromium / Puppeteer**: Required on AI/rendering worker hosts for `spatie/browsershot` visual cards. Expose `BROWSERSHOT_NODE_BINARY` and `BROWSERSHOT_CHROME_PATH` in `config/posty.php`.
- **Public Media Disk**: Meta (Threads, Instagram, Facebook) container APIs fetch media from a **publicly reachable HTTPS URL** rather than accepting binary uploads. Configure a dedicated `media` disk in `config/filesystems.php` (S3/R2 in production, `public` symlink locally) and assign it as `spatie/laravel-medialibrary`'s default disk.

### SQLite Test Compatibility Strategy (`pgvector` Guard)

`phpunit.xml` runs Pest tests on `sqlite` (`:memory:`) for speed. SQLite does **not** support `Schema::ensureVectorExtensionExists()`, `vector(1536)` columns, or `whereVectorSimilarTo()`.

1. **Migrations**: Guard `pgvector` DDL with `if (DB::getDriverName() === 'pgsql')`:
    - `pgsql`: `Schema::ensureVectorExtensionExists()`, `$table->vector('embedding', 1536)->nullable()->index()`.
    - `sqlite` (tests): `$table->json('embedding')->nullable()`.
2. **Vector Similarity Adapter (`App\Services\Vector\VectorSearchService`)**:
    - `PgVectorSearchDriver` (active on `pgsql`): executes native Eloquent `whereVectorSimilarTo('embedding', $vector, minSimilarity: $threshold)`.
    - `InMemoryCosineSearchDriver` (active on `sqlite` tests): fetches candidate rows scoped by `social_account_id` and computes exact cosine similarity in PHP.
3. **PostgreSQL Integration Suite**: Tag real `pgvector` tests with `->group('pgvector')` so CI can run them against a PostgreSQL service container while local `php artisan test --compact` stays fast on SQLite.

---

## 2. Multi-Tenancy & Worker Safety

All tenant-owned tables carry `user_id` (`foreignIdFor(User::class)->constrained()->cascadeOnDelete()`).

1. **`App\Support\TenantContext`**:
    - Stores active tenant ID via `Context::addHidden('tenant_id', $userId)` and exposes `id()`, `set(int $userId)`, `clear()`, and `runAs(int $userId, callable $callback)` (with `try/finally` cleanup).
2. **`App\Models\Concerns\BelongsToTenant`**:
    - Registers a global scope applying `where('user_id', $tenantId)` whenever `TenantContext::id() ?? Auth::id()` is non-null.
    - Provides `scopeWithoutTenantScope()` for internal schedulers and webhook entrypoints.
3. **One-Account-Per-Job Rule**:
    - Schedulers (`GapFillCommentsJob`, `DiscoverTopicsJob`, `RefreshExpiringTokensJob`, `SyncPostMetricsJob`) query active accounts using `withoutTenantScope()` and **immediately dispatch one child job per `SocialAccount`**.
    - Every tenant child job attaches `App\Jobs\Middleware\HydrateTenantContext`, which sets `TenantContext::set($job->userId)` before execution and clears it in `finally`—preventing cross-tenant context leakage across long-lived Horizon worker processes.
4. **Strict Authorization Policies**:
    - `SocialAccountPolicy`, `SocialPostPolicy`, `CommentDraftPolicy`, `ContentSourcePolicy`, `TelegramConnectionPolicy`, `AiCredentialPolicy`, `CampaignPolicy`.
    - Every controller action enforces `Gate::authorize(...)`.

---

## 3. Core Database Schema (`database/migrations/`)

1. **`enable_pgvector_extension`**: calls `Schema::ensureVectorExtensionExists()` when driver is `pgsql`.
2. **`tenant_ai_credentials`**:
    - `id`, `user_id`, `provider` (`openai|anthropic|gemini`), `label`, `api_key` (`encrypted` cast), `default_text_model` (nullable), `default_image_model` (nullable), `is_active` (`bool`), `timestamps`.
3. **`social_accounts`**:
    - `id`, `user_id`, `platform` (`threads|x|linkedin|instagram|facebook`), `platform_account_id`, `handle`, `display_name`, `avatar_url`, `account_type` (`personal|business|organization`)
    - `access_token` (`encrypted`), `refresh_token` (`encrypted`), `token_expires_at`, `token_scopes` (`jsonb`), `needs_reauth` (`bool`, default `false`), `reauth_alerted_at` (nullable)
    - `settings` (`jsonb`, cast to `App\Data\AccountSettingsData`)
    - `brand_voice` (`jsonb`, cast to `App\Data\BrandVoiceProfileData`)
    - `is_active` (`bool`), `is_paused` (`bool`), `paused_at` (nullable), `last_gap_fill_at` (nullable), `last_webhook_at` (nullable), `timestamps`
    - Unique index: `['platform', 'platform_account_id']`.
4. **`telegraph_bots` extension + `telegram_connections`**:
    - Extend `telegraph_bots` with: `user_id` (nullable FK), `webhook_key` (`uuid`, unique, indexed), `webhook_secret` (`encrypted`), `is_system_default` (`bool`, default `false`). Encrypt `token` via custom `App\Models\TelegramBot extends TelegraphBot` model cast.
    - `telegram_connections`: `id`, `user_id`, `social_account_id` (nullable = tenant default chat, or account-specific override), `telegraph_bot_id` (FK to `telegraph_bots`), `telegraph_chat_id` (nullable until paired, FK to `telegraph_chats`), `authorized_telegram_user_ids` (`jsonb` array of ints), `pairing_code` (nullable, unique), `pairing_expires_at` (nullable), `is_active` (`bool`), `timestamps`.
5. **`campaigns`** (Phase 3, created in Milestone 3 or M0):
    - `id`, `user_id`, `title`, `core_brief` (`text`), `source_url` (nullable), `telegram_message_id` (nullable), `status`, `timestamps`.
6. **`social_posts`**:
    - `id`, `user_id`, `social_account_id`, `campaign_id` (nullable), `origin` (`ingested|autonomous|repurposed|evergreen|manual`), `platform_post_id` (nullable until published)
    - `state` (Spatie Model State: `Drafted`, `PendingApproval`, `Scheduled`, `Approved`, `Publishing`, `Published`, `Rejected`, `Expired`, `Failed`)
    - `pillar_format` (`hot_take|tactical_breakdown|open_question|data_stat|contrarian_insight`, nullable for ingested), `language`, `body` (`text`), `first_comment_url` (nullable), `first_comment_platform_id` (nullable), `media_prompt` (nullable), `alt_text` (nullable)
    - `embedding` (`vector(1536)` indexed on `pgsql` / `json` on `sqlite`)
    - `scheduled_for` (nullable, UTC), `published_at` (nullable), `expires_at` (nullable), `idempotency_key` (unique), `telegram_message_id` (nullable), `edit_prompt_message_id` (nullable), `awaiting_edit_reply` (`bool`, default `false`), `source_topic_id` (nullable), `recycled_from_post_id` (nullable), `metadata` (`jsonb`), `timestamps`
    - Unique index: `['social_account_id', 'platform_post_id']`.
7. **`commenters`**:
    - `id`, `user_id`, `social_account_id`, `platform_user_id`, `handle`, `display_name`, `profile_url`, `interaction_count` (`int`, default `0`), `last_interacted_at`, `sentiment_summary` (nullable), `notes` (nullable), `timestamps`
    - Unique index: `['social_account_id', 'platform_user_id']`.
8. **`social_comments`**:
    - `id`, `user_id`, `social_account_id`, `social_post_id`, `commenter_id`, `parent_comment_id` (nullable self-FK), `root_comment_id` (nullable self-FK), `platform_comment_id`, `depth` (`int`, default `0`), `body` (`text`), `detected_language` (nullable), `intent` (`high_value_lead|product_question|praise|criticism_support|spam_abuse`, nullable), `triage_confidence` (`float`, nullable), `is_spam` (`bool`, default `false`), `needs_priority_alert` (`bool`, default `false`), `ingested_via` (`webhook|gap_fill`), `raw_payload` (`jsonb`), `commented_at`, `timestamps`
    - Unique index: `['social_account_id', 'platform_comment_id']`.
9. **`comment_drafts`**:
    - `id`, `user_id`, `social_account_id`, `social_comment_id`, `version` (`int`, default `1`), `state` (Spatie Model State: `PendingApproval`, `Approved`, `Rejected`, `Expired`, `Publishing`, `Published`, `Failed`, `Superseded`)
    - `draft_text` (`text`), `final_text` (`text`, nullable), `tone_modifier` (`default|shorter|warmer|more_direct`), `decision` (`approved|edited|rejected|expired|trusted_auto`, nullable), `decided_by_telegram_user_id` (`bigInteger`, nullable), `decided_at` (nullable), `expires_at`, `published_platform_reply_id` (nullable), `idempotency_key` (unique), `telegram_message_id` (nullable), `edit_prompt_message_id` (nullable), `awaiting_edit_reply` (`bool`, default `false`), `stop_conversation` (`bool`, default `false`), `timestamps`.
10. **`brand_voice_examples`**:
    - `id`, `user_id`, `social_account_id`, `example_type` (`reply_approved|reply_edited|reply_rejected|post_approved|post_edited|post_rejected`), `context_snippet` (`text`), `original_draft` (`text`), `final_text` (`text`, nullable), `feedback_note` (nullable), `embedding` (`vector(1536)` indexed on `pgsql` / `json` on `sqlite`), `timestamps`.
11. **`content_sources` & `discovered_topics`**:
    - `content_sources`: `id`, `user_id`, `social_account_id`, `type` (`rss|newsletter|subreddit|news_api|topic_keyword`), `name`, `url_or_query`, `config` (`jsonb`), `is_active` (`bool`), `last_fetched_at` (nullable), `etag` (nullable), `timestamps`.
    - `discovered_topics`: `id`, `user_id`, `social_account_id`, `content_source_id`, `canonical_url_hash` (`char(64)`), `url`, `title`, `summary` (`text`), `raw_excerpt` (`text`), `relevance_score` (`float`, nullable), `status` (`queued|drafted|duplicate|skipped`), `embedding` (`vector(1536)` indexed on `pgsql` / `json` on `sqlite`), `published_at` (nullable), `timestamps`.
    - Unique index on `discovered_topics`: `['social_account_id', 'canonical_url_hash']`.
12. **`post_metric_snapshots` & `tracked_links`**:
    - `post_metric_snapshots`: `id`, `user_id`, `social_post_id`, `impressions`, `likes`, `replies`, `reposts`, `link_clicks`, `engagement_rate` (`decimal(8,4)`), `captured_at` (indexed on `['social_post_id', 'captured_at']`).
    - `tracked_links`: `id`, `user_id`, `social_post_id`, `code` (unique), `destination_url`, `click_count` (`unsignedBigInteger`, default `0`), `timestamps`.
13. **`ai_usage_logs`**:
    - `id`, `user_id`, `social_account_id`, `agent_name`, `provider`, `model`, `operation` (`triage|reply_draft|topic_score|post_draft|repurpose|voice_extract|conversation_stop|evergreen_refresh|embedding|image`), `prompt_tokens`, `completion_tokens`, `cached_tokens`, `image_count`, `cost_usd` (`decimal(10,6)`), `usage_month` (`char(7)`, e.g. `'2026-11'`), `created_at` (indexed on `['social_account_id', 'usage_month']`).

---

## 4. Typed Runtime Settings (`App\Data\AccountSettingsData`)

Stored in `social_accounts.settings` (`jsonb`). Every property has a sensible default seeded from `config/posty.php` and platform capabilities:

- `approval_timeout_hours`: `6`
- `ai_monthly_spend_cap_usd`: `1.00`
- `ai_warning_threshold_percent`: `80`
- `comment_approval_filter`: `CommentFilterMode::AllNonSpam`
- `max_nested_reply_depth`: `0` (Phase 1 default; `0..3` in Phase 3)
- `daily_new_post_limit`: `2`
- `quiet_hours_start`: `'00:00'`, `quiet_hours_end`: `'07:00'`, `timezone`: `'UTC'`
- `gap_fill_interval_minutes`: `15`
- `reply_max_sentences`: `2`
- `post_max_characters`: seeded from `$driver->capabilities()->maxPostCharacters` (`280` X, `500` Threads, `2200` Instagram, `3000` LinkedIn, `2000` Facebook default) and runtime-capped to `min($settings->post_max_characters, $driver->capabilities()->maxPostCharacters)`
- `default_language`: `'en'`, `match_commenter_language`: `true`
- `allow_hashtags_if_unprompted`: `false`, `allow_links_if_unprompted`: `false`, `allow_emojis_if_unprompted`: `false`
- `niche_keywords`: `string[]`, `content_pillars`: `string[]`
- `trusted_mode_enabled`: `false`, `trusted_mode_intents`: `['praise']`, `trusted_mode_min_confidence`: `0.90`, `trusted_mode_daily_cap`: `10`
- `evergreen_recycle_min_age_days`: `60`
- `preferred_ai_provider`: `?string` (`null` = system default)

---

## 5. Modular Platform Driver Contract & Platform Caveats

`App\Contracts\SocialPlatformDriver` + `App\Services\Social\PlatformDriverManager`:

```php
interface SocialPlatformDriver
{
    public function platform(): SocialPlatform;
    public function capabilities(): PlatformCapabilitiesData;
    public function exchangeAndExtendToken(string $accessToken, ?string $refreshToken = null): OAuthTokenData;
    public function refreshToken(SocialAccount $account): OAuthTokenData;
    public function publishPost(SocialAccount $account, PublishPostPayload $payload): PublishedResourceData;
    public function publishReply(SocialAccount $account, string $targetPlatformPostOrCommentId, string $body): PublishedResourceData;
    public function fetchRecentPosts(SocialAccount $account, ?CarbonImmutable $since = null): Collection;
    public function fetchPostComments(SocialAccount $account, string $platformPostId, ?CarbonImmutable $since = null): Collection;
    public function fetchPostMetrics(SocialAccount $account, string $platformPostId): PostMetricsData;
}
```

### Critical Platform-Specific Implementation Rules

- **Meta (Threads, Instagram, Facebook)**:
    - Share Graph API webhook handshake (`GET` `hub.challenge` + `POST` `X-Hub-Signature-256`).
    - Media publishing is a **2-step container flow** (`create container` -> **poll status until `FINISHED` with bounded backoff** -> `publish container`). Media must be served via a publicly reachable HTTPS URL.
    - Facebook & Instagram Business onboarding requires a **Page / IG Business Account selection step** after OAuth callback.
- **X (Twitter)**:
    - Built-in Socialite driver name is `x` (OAuth 2.0 PKCE with `offline.access`).
    - **Rotating single-use refresh tokens**: all token refresh operations MUST acquire `Cache::lock("oauth:refresh:{$account->id}", 30)` so concurrent jobs never invalidate each other's refresh token.
    - Media posts require a 2-step upload (`media/upload` -> `POST /2/tweets` with `media.media_ids`).
    - Standard Basic/Pro tiers lack real-time Account Activity Webhooks; `capabilities()->supportsRealTimeWebhooks` defaults to `false` unless enabled, making `GapFillCommentsJob` the primary comment ingestion path.
- **LinkedIn**:
    - Built-in Socialite driver is `linkedin-openid` + Community Management scopes.
    - `ORGANIZATION_SOCIAL_ACTION_NOTIFICATIONS` webhook applies to Organization Pages only (partner approval required). Personal profiles fall back cleanly to `GapFillCommentsJob`.
    - Onboarding includes an Organization Page selector alongside personal profile option.

---

## 6. AI Engine, Budget Guard & Ephemeral BYO Keys (`laravel/ai`)

- **Agent Architecture**: All agents live in `app/Ai/Agents/`, implement `Laravel\Ai\Contracts\Agent`, `HasStructuredOutput`, `HasMiddleware`, and use `Laravel\Ai\Promptable`.
- **Ephemeral BYO Key Resolution (`App\Services\Ai\AiProviderResolver`)**:
    - Resolves active `TenantAiCredential` for the account's `user_id` + `preferred_ai_provider`.
    - Registers a scoped runtime provider config (`ai.providers.tenant_{$credential->id}`) inside a `try/finally` block that **clears the ephemeral config entry immediately after the call** so decrypted tenant API keys never persist across Horizon worker jobs.
    - Falls back to system `config/ai.php` providers with multi-provider failover (`[Lab::OpenAI, Lab::Anthropic]`) when no BYO key is configured.
- **Cost Ceiling (`App\Services\Ai\AiBudgetGuard` + `MeterAndGuardAiUsage` middleware)**:
    - Pre-check sums `ai_usage_logs.cost_usd` for `(social_account_id, current_month)`. If `>= ai_monthly_spend_cap_usd`, throws `AiBudgetExceededException` and sends **one** monthly Telegram cap-reached notice (tracked via cache/log flag). Raw inbound webhooks still persist comments!
    - Post-hook records exact tokens + USD cost using `config/ai_pricing.php`. Crossing `ai_warning_threshold_percent` (default 80%) sends **one** monthly Telegram warning notice.
- **Testing**: Use per-agent `AgentClass::fake(...)`, `Image::fake(...)`, `Embeddings::fake(...)`, and `preventStrayPrompts()` in base test setup.

---

## 7. Telegram Bot Control Plane Security (`defstudio/telegraph`)

1. **No Raw Bot Tokens in Webhook URLs**:
    - Custom model `App\Models\TelegramBot extends TelegraphBot` encrypts `token` and `webhook_secret` and exposes a unique `webhook_key` (UUID).
    - Register custom webhook route `POST /telegraph/{webhook_key}/webhook` (excluded from CSRF via `preventRequestForgery`) that resolves the bot by `webhook_key`.
2. **Inbound Secret-Token Enforcement**:
    - Register `App\Http\Middleware\VerifyTelegramWebhookSecret` in `config('telegraph.webhook.middleware')`.
    - Verifies `hash_equals($bot->webhook_secret, (string) $request->header('X-Telegram-Bot-Api-Secret-Token'))`; aborts `401` on mismatch.
3. **Authorized Sender ACL**:
    - `PostyWebhookHandler::authorizeSender()` verifies that the acting Telegram user ID (`callbackQuery->from()->id()` or `message->from()->id()`) is in `TelegramConnection::$authorized_telegram_user_ids`. Unauthorized actors are logged via `spatie/laravel-activitylog` and rejected.
4. **Conflict-Free Mobile Edit UX**:
    - Tapping `✏️ Edit` sends `$chat->message("Reply to this message with your exact text (or send /cancel):")->forceReply(placeholder: 'Type your edited text...', selective: true)->send()` and stores the returned Telegram message ID in `edit_prompt_message_id` (`awaiting_edit_reply = true`).
    - `handleChatMessage()` matches `$message->replyToMessage()?->id()` against `edit_prompt_message_id` (falling back only if exactly one active edit prompt exists within 15 minutes in a private chat). `/cancel` clears pending edit states cleanly.
