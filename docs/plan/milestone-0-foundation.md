# Milestone 0 — Foundation, Packages, Tenancy, OAuth & Telegram Pairing

> **Prerequisites**: Read [README.md](./README.md) and [architecture-and-schema.md](./architecture-and-schema.md).  
> **Goal**: Install and configure the verified Laravel 13 package stack, multi-tenant database foundation, OAuth lifecycle, webhook security, AI budget guard, Telegram pairing, and base Inertia v3 control plane.

---

## 1. Dependencies & Runtime Configuration

### 1.1 PHP & Composer Packages

1. Update `composer.json` `"require.php"` from `"^8.3"` to `"^8.4"` (required by `spatie/laravel-activitylog:^5.1` and `spatie/laravel-model-states:^2.13`).
2. Install backend packages:
    ```bash
    composer require \
      laravel/ai \
      laravel/horizon \
      laravel/socialite \
      socialiteproviders/manager \
      socialiteproviders/threads \
      socialiteproviders/instagram \
      defstudio/telegraph \
      saloonphp/saloon:^4.0 \
      saloonphp/laravel-plugin:^5.0 \
      spatie/laravel-webhook-client \
      spatie/laravel-model-states \
      spatie/laravel-activitylog:^5.1 \
      spatie/laravel-data:^4.20 \
      spatie/laravel-medialibrary:^11.0 \
      spatie/browsershot \
      intervention/image-laravel:^4.0 \
      simplepie/simplepie
    ```
3. Install frontend packages:
    ```bash
    npm install recharts @tanstack/react-table
    npm install --save-optional puppeteer
    ```
    - Add `"immer": ">=11.0.1"` to `package.json` `overrides` (prevents React 19 `"lanes" is read-only` crash in Recharts v3.6+).

### 1.2 Environment & Config Publishing

- Publish configs & vendor migrations: `ai`, `horizon`, `telegraph`, `webhook-client`, `activitylog`, `medialibrary`, `data`, `model-states`, `saloon`.
- **[MODIFY] `.env.example`**: switch `QUEUE_CONNECTION=redis`, `CACHE_STORE=redis`, `SESSION_DRIVER=redis` (keep existing `DB_CONNECTION=pgsql`), add `FILESYSTEM_MEDIA_DISK=public`, `POSTY_SYSTEM_TELEGRAM_BOT_TOKEN`, `POSTY_TELEGRAM_WEBHOOK_SECRET`, `HORIZON_ADMIN_EMAILS`, and OAuth / AI env placeholders.
- **[MODIFY] `config/filesystems.php`**: add dedicated `media` disk (configurable via `FILESYSTEM_MEDIA_DISK`, defaulting to `public` locally / `s3` in prod).
- **[MODIFY] `config/horizon.php`** + `app/Providers/HorizonServiceProvider.php`:
    - `supervisor-critical`: queues `['telegram', 'webhooks', 'publishing']` (low latency `< 60s` SLA).
    - `supervisor-ai`: queues `['ai-drafting', 'discovery']` (concurrency-controlled for LLM/image/Chromium workloads).
    - `supervisor-maintenance`: queues `['gap-fill', 'analytics', 'maintenance']`.
    - Gate `/horizon` in `HorizonServiceProvider::gate()` to `HORIZON_ADMIN_EMAILS`.
- **[MODIFY] `bootstrap/app.php`**:
    - Exclude `webhooks/*` and `telegraph/*` via `$middleware->preventRequestForgery(except: ['webhooks/*', 'telegraph/*'])`.
    - Render `Spatie\WebhookClient\Exceptions\WebhookFailed` as HTTP `401` JSON response instead of `500`.
- **[MODIFY] `app/Providers/AppServiceProvider.php`**:
    - Register `SocialiteWasCalled` listeners for `threads` and `instagram` (`x`, `facebook`, `linkedin-openid` are built into Socialite).
    - Bind `VectorSearchDriver` based on `DB::getDriverName()` (`PgVectorSearchDriver` for `pgsql`, `InMemoryCosineSearchDriver` for `sqlite`).
- **[NEW] `config/posty.php`**: system default values for seeding `AccountSettingsData`, platform driver registry, Browsershot binary paths, and global safety ceilings.
- **[NEW] `config/ai_pricing.php`**: model rate card (`input_per_1m`, `output_per_1m`, `cached_input_per_1m`, `image_per_unit`, `embedding_per_1m`).

---

## 2. Tenancy, Schema & Core Models

- **[NEW] `app/Support/TenantContext.php`**, **`app/Models/Concerns/BelongsToTenant.php`**, **`app/Jobs/Middleware/HydrateTenantContext.php`**.
- **[NEW] Migrations** (following [architecture-and-schema.md §3](./architecture-and-schema.md)):
    - `enable_pgvector_extension` (guarded for `pgsql`)
    - `create_tenant_ai_credentials_table`
    - `create_social_accounts_table`
    - `extend_telegraph_bots_table` (`user_id`, `webhook_key`, `webhook_secret`, `is_system_default`)
    - `create_telegram_connections_table`
    - `create_ai_usage_logs_table`
- **[NEW] Typed DTOs (`app/Data/`)**:
    - `AccountSettingsData`, `BrandVoiceProfileData`, `PlatformCapabilitiesData`, `OAuthTokenData`, `PublishPostPayload`, `PublishedResourceData`, `PostMetricsData`, `InboundCommentEventData`.
- **[NEW] Enums (`app/Enums/`)** (TitleCase keys per `AGENTS.md`):
    - `SocialPlatform` (`Threads`, `X`, `LinkedIn`, `Instagram`, `Facebook`)
    - `AccountType` (`Personal`, `Business`, `Organization`)
    - `CommentFilterMode`, `AiProvider`, `PillarFormat`, `CommentIntent`.
- **[NEW] Models + Factories + Policies**:
    - `TenantAiCredential`, `SocialAccount`, `TelegramBot` (extends `DefStudio\Telegraph\Models\TelegraphBot`), `TelegramConnection`, `AiUsageLog`.
    - Policies: `SocialAccountPolicy`, `TelegramConnectionPolicy`, `AiCredentialPolicy`.

---

## 3. Platform Driver Architecture & OAuth Lifecycle

- **[NEW] `app/Contracts/SocialPlatformDriver.php`** & **`app/Services/Social/PlatformDriverManager.php`**.
- **[NEW] Saloon Connectors & Drivers (`app/Services/Social/Connectors/` & `Drivers/`)**:
    - `ThreadsConnector` / `ThreadsDriver` (short -> 60-day long-lived exchange, container poll + publish)
    - `InstagramConnector` / `InstagramDriver` (Meta Business Login, container poll + publish)
    - `FacebookConnector` / `FacebookDriver` (Page Access Token exchange + Page selector)
    - `XConnector` / `XDriver` (OAuth 2.0 PKCE `offline.access`, rotating refresh token lock, 2-step media upload)
    - `LinkedInConnector` / `LinkedInDriver` (`linkedin-openid`, Organization Page selector)
- **[NEW] `app/Http/Controllers/OAuthConnectionController.php`**:
    - `redirect(SocialPlatform $platform)`
    - `callback(SocialPlatform $platform)` (handles single account connect OR redirects to Page/Organization picker when multiple owned pages exist)
    - `disconnect(SocialAccount $account)` (revokes token where supported, cancels pending/scheduled items, logs to `activitylog`).
- **[NEW] `app/Jobs/RefreshExpiringTokensJob.php`**:
    - Scheduled hourly in `routes/console.php`. Dispatches per-account `RefreshAccountTokenJob` wrapped in `Cache::lock("oauth:refresh:{$account->id}", 30)`.
    - On permanent failure (`invalid_grant`/401): marks `needs_reauth = true`, logs to `activitylog`, sends deduplicated urgent Telegram alert with reconnect link.

---

## 4. Webhook Security & AI Budget Guard

- **[NEW] `app/Http/Controllers/Webhooks/PlatformWebhookChallengeController.php`**:
    - Handles `GET /webhooks/{platform}` verification (`hub.challenge` for Meta, `crc_token` HMAC for X, `challengeCode` HMAC for LinkedIn).
- **[NEW] Signature Validators (`app/Services/Webhooks/Validators/`)**:
    - `MetaSignatureValidator` (`X-Hub-Signature-256` with `hash_equals`)
    - `XSignatureValidator` (`X-Twitter-Webhooks-Signature`)
    - `LinkedInSignatureValidator` (`X-LI-Signature`)
- Configure `config/webhook-client.php` with `delete_after_days => 14` and schedule `model:prune` daily in `routes/console.php`.
- **[NEW] `app/Services/Ai/AiProviderResolver.php`** (ephemeral BYO key registration + `finally` cleanup).
- **[NEW] `app/Services/Ai/AiBudgetGuard.php`** & **`app/Ai/Middleware/MeterAndGuardAiUsage.php`**.

---

## 5. Telegram Control Plane & Pairing

- **[NEW] `app/Http/Middleware/VerifyTelegramWebhookSecret.php`** registered in `config/telegraph.webhook.middleware`.
- **[NEW] `app/Http/Controllers/Telegram/WebhookController.php`** bound to `POST /telegraph/{webhook_key}/webhook` (resolves `TelegramBot` by `webhook_key`, delegates to `PostyWebhookHandler`).
- **[NEW] `app/Http/Telegram/PostyWebhookHandler.php`**:
    - Implements `authorizeSender()`, `/pair <code>`, `/pause [handle|all]`, `/resume [handle|all]`, `/status`, `/cancel`.
- **[NEW] `app/Http/Controllers/TelegramConnectionController.php`**:
    - Generates time-limited `/pair <code>` tokens, manages `authorized_telegram_user_ids`, and registers optional tenant BYO bots (encrypting token + generating `webhook_key` & `webhook_secret` + calling `registerWebhook(secretToken: ...)`).

---

## 6. Base Inertia v3 Control Plane

- **[MODIFY] `resources/js/components/app-sidebar.tsx`**: add navigation items for Dashboard, Social Accounts, Content Sources, Posts & Calendar, Comments, Analytics, Audit Log.
- **[MODIFY] `resources/js/layouts/settings/layout.tsx`**: add `AI Providers` tab.
- **[NEW] Pages & Controllers**:
    - `SocialAccountController` -> `pages/accounts/index.tsx`, `pages/accounts/show.tsx` (OAuth connect buttons, Page/Org picker, `AccountSettingsData` editor, Telegram pairing wizard).
    - `AiCredentialController` -> `pages/settings/ai-providers.tsx` (BYO encrypted API keys).
    - `AuditLogController` -> `pages/audit-logs/index.tsx` (tenant-scoped `InfiniteScroll` over `spatie/laravel-activitylog`).

---

## 7. Milestone 0 Tests & Definition of Done

### Automated Tests (`php artisan make:test --pest ...`)

- `tests/Feature/Tenancy/TenantIsolationTest.php`: cross-tenant `403`/`404` on accounts, Telegram connections, AI credentials, and audit logs; verifies `HydrateTenantContext` cleanup between jobs.
- `tests/Feature/OAuth/OAuthAndTokenRefreshTest.php`: `Socialite::fake()`, token extension, atomic refresh lock, permanent failure -> `needs_reauth` + single Telegram alert.
- `tests/Feature/Webhooks/SocialWebhookSecurityTest.php`: `GET` challenges + `POST` signature verification (`401` on invalid signature, `200` on valid).
- `tests/Feature/Telegram/TelegramSecurityAndPairingTest.php`: secret-token middleware rejects missing/wrong header (`401`), `/pair <code>` binds chat + authorized user ID, unauthorized Telegram users rejected, `/pause` & `/resume` toggle account state.
- `tests/Feature/Ai/AiBudgetGuardTest.php`: 80% single monthly warning, 100% hard stop (`AiBudgetExceededException`), ephemeral BYO key cleanup.

### Verification Commands

```bash
vendor/bin/pint --dirty --format agent
composer lint:check
composer types:check
npm run check
npm run types:check
php artisan test --compact
```
