# Posty — Autonomous Social Media Manager (Master Implementation Plan)

> **Agent-Agnostic Plan Index** — Designed to be read and executed sequentially by any coding agent (Claude Code, Codex, Cursor, Gemini, OpenCode, etc.) or human engineer. Always read this file and [AGENTS.md](../../AGENTS.md) before starting any milestone.

## 1. Goal & Core Principle

Build **Posty**, a multi-tenant, multi-platform autonomous social media management system on top of the existing **Laravel 13 + Inertia v3 + React 19 + Wayfinder** starter kit.

Posty discovers same-day niche topics, drafts media-rich posts, triages and drafts context-aware comment replies, learns brand voice from owner feedback, and continuously optimizes engagement—while enforcing a strict **human-in-the-loop approval gate via Telegram** so nothing is published without explicit owner authorization (unless strictly opted into Phase 4 Trusted Mode rules).

---

## 2. Verified Tech Stack & Package Matrix

| Layer                      | Package(s)                                                                                                                                                                | Verified Notes / Constraints                                                                                                                                                                                                                        |
| -------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| **Core Runtime**           | PHP `^8.4` (local: 8.5), Laravel `^13.17`, Inertia `^3.0`, React `^19.2`, Wayfinder                                                                                       | Bump `composer.json` `"php": "^8.4"` (required by Spatie Activitylog v5 & Model States 2.13+).                                                                                                                                                      |
| **AI & Vector Memory**     | `laravel/ai` + PostgreSQL 16+ `pgvector`                                                                                                                                  | Uses `Laravel\Ai\Contracts\{Agent, HasStructuredOutput, HasMiddleware}`, `Laravel\Ai\{Image, Embeddings}`, `AsVector` cast, `whereVectorSimilarTo`. SQLite test fallback required (see [architecture-and-schema.md](./architecture-and-schema.md)). |
| **Telegram Control Plane** | `defstudio/telegraph`                                                                                                                                                     | Laravel 13 supported. **Requires custom `VerifyTelegramWebhookSecret` middleware** + `webhook_key` URL routing (do not expose/query encrypted bot tokens in URLs).                                                                                  |
| **Queues & Locks**         | `laravel/horizon` + Redis (`phpredis`)                                                                                                                                    | Switch `.env.example` `QUEUE_CONNECTION`, `CACHE_STORE`, `SESSION_DRIVER` to `redis` (DB is already `pgsql`).                                                                                                                                       |
| **State Machine**          | `spatie/laravel-model-states` (`^2.13`)                                                                                                                                   | Enforces strict transitions on `SocialPost` and `CommentDraft`.                                                                                                                                                                                     |
| **Webhooks**               | `spatie/laravel-webhook-client` (`^3.7`)                                                                                                                                  | Exclude `webhooks/*` and `telegraph/*` via `$middleware->preventRequestForgery(except: ...)` in `bootstrap/app.php`. Render `WebhookFailed` as HTTP `401`/`403` (default is `500`).                                                                 |
| **OAuth & APIs**           | `laravel/socialite`, `socialiteproviders/manager`, `socialiteproviders/threads`, `socialiteproviders/instagram`, `saloonphp/saloon:^4.0`, `saloonphp/laravel-plugin:^5.0` | Built-in Socialite drivers: `x`, `facebook`, `linkedin-openid`. Community providers: `threads`, `instagram`.                                                                                                                                        |
| **Typed Settings & DTOs**  | `spatie/laravel-data:^4.20`                                                                                                                                               | Cast directly onto PostgreSQL `jsonb` columns.                                                                                                                                                                                                      |
| **Audit Logging**          | `spatie/laravel-activitylog:^5.1`                                                                                                                                         | Uses `HasActivity`, `Activity::defaultCauser()`, `attribute_changes` column (v5 removed `batch_uuid`).                                                                                                                                              |
| **Media & Visual Cards**   | `spatie/laravel-medialibrary:^11.0`, `spatie/browsershot`, `intervention/image-laravel:^4.0`, `Laravel\Ai\Image`                                                          | Meta (Threads/IG) requires publicly accessible HTTPS media URLs—configure a public/S3 `media` disk.                                                                                                                                                 |
| **Feeds & Discovery**      | `simplepie/simplepie`                                                                                                                                                     | Combined with Laravel `Http` client (ETag / `If-Modified-Since` caching).                                                                                                                                                                           |
| **Analytics UI**           | `recharts`, `@tanstack/react-table`                                                                                                                                       | Add `"immer": ">=11.0.1"` in `package.json` `overrides` for React 19 compatibility with Recharts v3.6+, and prefer Recharts' `responsive` prop over `ResponsiveContainer`.                                                                          |

---

## 3. System Architecture Overview

```mermaid
flowchart LR
    subgraph Inbound["Inbound Sources"]
        SW["Platform Webhooks\n(Threads, IG, FB, X, LinkedIn)"]
        GF["Gap-Fill Scheduler\n(Missed Webhooks / Non-Webhook Tiers)"]
        DS["Discovery Sources\n(RSS, Newsletters, Subreddits, News APIs)"]
        TGW["Telegram Webhooks\n(Secret-Token Middleware + Commands/Callbacks)"]
    end

    subgraph Core["Laravel 13 + Horizon Pipeline"]
        WC["spatie/laravel-webhook-client\n(Signature Verify + Raw Store + Prune)"]
        SM["spatie/laravel-model-states\n(Post & Draft State Machines)"]
        AI["laravel/ai + AiBudgetGuard\n(OpenAI / Anthropic / Gemini + Ephemeral BYO Keys)"]
        PG[("PostgreSQL + pgvector\n(Tenant Data, History, Embeddings)")]
        PUB["Saloon Platform Connectors\n(Idempotent Publish, Media Containers, Retries)"]
    end

    subgraph Outbound["Human-in-the-Loop & UI"]
        TGB["defstudio/telegraph\n(Shared Bot + Optional BYO Bot)"]
        UI["Inertia v3 + React 19\n(Accounts, Rules, Voice, Analytics, Audit)"]
    end

    SW --> WC --> PG
    GF --> PG
    DS --> AI
    PG <--> AI
    AI --> SM --> TGB
    TGW --> TGB --> SM
    SM --> PUB
    PUB --> PG
    PG <--> UI
```

---

## 4. Split Plan Navigation & Execution Order

Execute milestones strictly in order. Each milestone must leave the application deployable and passing all verification gates before starting the next.

| Document                                                                 | Scope                                                                                                                                                | Status          |
| ------------------------------------------------------------------------ | ---------------------------------------------------------------------------------------------------------------------------------------------------- | --------------- |
| [architecture-and-schema.md](./architecture-and-schema.md)               | Database schema, `pgvector`/SQLite strategy, tenancy, DTOs, platform drivers, AI budget guard, Telegram security                                     | Reference       |
| [milestone-0-foundation.md](./milestone-0-foundation.md)                 | Packages, Redis/Horizon/PostgreSQL config, core migrations, Tenancy, OAuth & Refresh, Webhooks, Telegram Pairing, Base UI                            | `[x]` Completed |
| [milestone-1-comments.md](./milestone-1-comments.md)                     | Phase 1: Real-Time Comment Ingestion, Triage, Context Assembly, Reply Drafting, Telegram Cards & Edit UX, Publishing, Expiration, Gap-Fill           | `[x]` Completed |
| [milestone-2-content.md](./milestone-2-content.md)                       | Phase 2: Topic Discovery, URL + Vector Deduplication, Pillar Rotation, Visual Cards + AI Imagery, Smart Scheduling, Publishing + First-Comment Links | `[x]` Completed |
| [milestone-3-scaling.md](./milestone-3-scaling.md)                       | Phase 3: Self-Learning Brand Voice, Cross-Platform Repurposing Campaigns & Unified Telegram Cards, Multi-Turn Nested Thread Replies                  | `[x]` Completed |
| [milestone-4-analytics-autonomy.md](./milestone-4-analytics-autonomy.md) | Phase 4: Metrics & Tracked Links, Weekly Digest, Closed-Loop Optimizer, Evergreen Recycling, Trusted Mode, Full Inertia UI, 7-Day Soak Test          | `[x]` Completed |

---

## 5. Non-Negotiable Agent Guardrails

1. **Zero Hard-Coded Business Defaults:** All runtime limits, timeouts, spend caps, quiet hours, language/emoji/hashtag rules, and Trusted Mode settings live in `SocialAccount::$settings` (`AccountSettingsData`). `config/posty.php` only seeds initial defaults.
2. **Strict Tenant Isolation:** Every tenant-scoped model uses `BelongsToTenant`. Every queued job that operates on tenant data uses the one-account-per-job pattern with `TenantAwareJob` middleware to hydrate and clear `TenantContext` (`finally` block). Never query across tenants without explicit `withoutTenantScope()`.
3. **Strict Idempotency:** Every webhook ingestion, Telegram callback (`Cache::lock`), and outbound publish (`ShouldBeUnique` + `idempotency_key` + Spatie state transition inside `DB::transaction()`) must be safe under duplicate delivery or double-taps.
4. **Laravel 13 & Starter Kit Conventions:**
    - Use `php artisan make:* --no-interaction` to scaffold files.
    - Use `CarbonImmutable` (`Date::use(CarbonImmutable::class)` is already active).
    - Use `$middleware->preventRequestForgery(except: [...])` in `bootstrap/app.php`.
    - Use Inertia v3 features (`<Form>`, `usePoll`, `Deferred`, `InfiniteScroll`) and Wayfinder route imports (`@/actions/`, `@/routes/`).
    - Format modified PHP files with `vendor/bin/pint --dirty --format agent`.
5. **Mandatory Verification Gate (End of Every Milestone):**
    ```bash
    composer lint:check
    composer types:check
    npm run check
    npm run types:check
    php artisan test --compact
    ```
