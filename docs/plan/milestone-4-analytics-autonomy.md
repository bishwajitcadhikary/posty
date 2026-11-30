# Milestone 4 — Phase 4: Analytics, Optimization, Evergreen & Trusted Mode

> **Prerequisites**: Milestone 3 complete and passing all checks.  
> **Goal**: Close the feedback loop with engagement analytics, tracked short links, weekly Telegram digests, self-optimizing pillar/slot selection, evergreen recycling, optional strictly-guarded Trusted Mode, full Inertia v3 dashboards, and a 7-day unattended soak harness.

---

## 1. Schema & Models

- **[NEW] Migrations**:
    - `create_post_metric_snapshots_table`
    - `create_tracked_links_table`
- **[NEW] Models & Factories**:
    - `PostMetricSnapshot`, `TrackedLink` (`BelongsToTenant`).

---

## 2. Engagement Metrics Collection & Tracked Links

- **[NEW] `app/Jobs/SyncPostMetricsJob.php`** & **`app/Jobs/SyncAccountMetricsJob.php`** (queue: `analytics`, `HydrateTenantContext`):
    - Decaying cadence for `Published` posts:
        - Age `0–24h`: every 1 hour
        - Age `1–7d`: every 6 hours
        - Age `7–30d`: once daily
        - Age `> 30d`: stop polling
    - Fetches `impressions`, `likes`, `replies`, `reposts` from `SocialPlatformDriver::fetchPostMetrics()`, merges `tracked_links.click_count`, computes `engagement_rate`, and inserts a `PostMetricSnapshot`.
- **[NEW] `app/Http/Controllers/TrackedLinkController.php`**:
    - Public route `GET /l/{code}`: validates destination URL scheme (`https://` or `http://`), atomically increments `tracked_links.click_count`, and returns `302` redirect.
    - Optional toggle in `AccountSettingsData` (`use_tracked_short_links: bool`, default `false`) for `AttachFirstCommentLinkJob`.

---

## 3. Weekly Telegram Digest & `/stats` Command

- **[NEW] `app/Jobs/SendWeeklyDigestJob.php`** (queue: `analytics`):
    - Scheduled hourly; checks each tenant/account's local timezone and sends once per week during local daytime hours (e.g., Monday `09:00` local time, deduplicated via `last_weekly_digest_at`).
    - Summarizes: top-performing posts & topics, winning `pillar_format`, best engagement hours, comment reply approval vs edit rate, and monthly AI spend vs budget cap.
- **[MODIFY] `app/Http/Telegram/PostyWebhookHandler.php`**:
    - Implement `/stats [handle]` returning live 7-day engagement, approval rate, and AI spend summary.

---

## 4. Closed-Loop Optimization & Evergreen Recycling

- **[NEW] `app/Services/Optimization/EngagementOptimizer.php`**:
    - Computes rolling 30-day weighted scores (normalized engagement rate against account baseline impressions) grouped by `pillar_format`, topic keywords, and local hour-of-day.
    - Integrates directly into:
        - `GenerateAutonomousPostJob`: biases `pillar_format` selection toward top performers while still forbidding consecutive repeats and preserving 20% exploration.
        - `SmartScheduleCalculator`: prioritizes historically highest-engagement non-quiet hours.
- **[NEW] `app/Ai/Agents/EvergreenRefreshAgent.php`** (`Agent`, `HasStructuredOutput`, `HasMiddleware`):
    - Refreshes a proven historical post with a fresh angle/hook without duplicating phrasing.
- **[NEW] `app/Jobs/RecycleEvergreenPostsJob.php`** (queue: `discovery`):
    - Scheduled daily; scans `Published` posts older than `evergreen_recycle_min_age_days` (default `60`) in the account's top engagement quartile.
    - Verifies no `SocialPost` published in the last 45 days has vector similarity `> 0.85` (`VectorSearchService`).
    - Generates a refreshed `SocialPost` (`origin = evergreen`, `recycled_from_post_id = $original->id`) and routes it through the standard Telegram approval gate.

---

## 5. Optional Graduated Autonomy ("Trusted Mode")

- **[NEW] `app/Services/Approvals/TrustedModeEvaluator.php`**:
    - Strict human approval remains the universal default (`trusted_mode_enabled = false`).
    - Only when explicitly enabled on `SocialAccount::$settings`, evaluates **every** guardrail:
        1. `is_spam === false` and `needs_priority_alert === false`
        2. `depth === 0` (never auto-reply on multi-turn threads)
        3. `intent` is in `$settings->trusted_mode_intents` (default `['praise']` only)
        4. `triage_confidence >= $settings->trusted_mode_min_confidence` (default `0.90`)
        5. Comment body contains **no** question marks (`?`), URLs (`http://`, `https://`, `www.`), or negative/support keywords
        6. Today's `decision = trusted_auto` count for this account `< $settings->trusted_mode_daily_cap` (default `10`)
    - If all pass: drafts concise reply, runs `ReplyConstraintEnforcer`, sets `decision = trusted_auto`, transitions `Approved -> Publishing`, logs permanently to `activitylog`, and posts a lightweight Telegram audit note (no blocking prompt).
    - If any check fails: falls back transparently to the standard manual Telegram approval card.

---

## 6. Full Inertia v3 Dashboards & Analytics UI

- **[NEW] `DashboardController`** -> **`resources/js/pages/dashboard.tsx`**:
    - Pending approvals queue, active accounts health (OAuth expiry countdown, pause status, webhook & gap-fill heartbeats), monthly AI budget gauge, today's scheduled posts, recent activity (`usePoll` for live updates).
- **[NEW] `AnalyticsController`** -> **`resources/js/pages/analytics/index.tsx`**:
    - `Deferred` props with animated skeletons.
    - Recharts visualizations (using Recharts' `responsive` prop for React 19 stability) for impressions & engagement rate by pillar, platform, and posting hour, plus per-account AI token/USD breakdown (`@tanstack/react-table`).

---

## 7. Operational Readiness & 7-Day Unattended Soak Harness

- **[NEW] `app/Console/Commands/PostySoakCheckCommand.php`** (`php artisan posty:soak-check`):
    - Inspects Horizon supervisor status, `failed_jobs` count (`0` unhandled terminal failures), OAuth token expiry health, gap-fill & scheduler heartbeats, pending/expired draft counts, and AI budget utilization; outputs structured status for automated 7-day staging monitoring.

---

## 8. Milestone 4 Tests & Definition of Done

### Automated Tests

- `tests/Feature/AnalyticsAndTrustedModeTest.php`:
    - `SyncPostMetricsJob` decaying cadence + snapshot creation + `/l/{code}` click increment and redirect.
    - `SendWeeklyDigestJob` timezone-aware dispatch and deduplication.
    - `EngagementOptimizer` shifts pillar weights and preferred schedule hours based on snapshots.
    - `RecycleEvergreenPostsJob` respects `evergreen_recycle_min_age_days`, top-quartile filter, vector similarity guard (`<= 0.85`), and still requires Telegram approval.
    - `TrustedModeEvaluator`: disabled by default -> manual approval; enabled + high-confidence praise -> auto-publishes + Telegram audit note; enabled + comment with `?` or URL or cap reached -> falls back to manual Telegram approval.

### Final Full-Suite Verification

```bash
vendor/bin/pint --dirty --format agent
composer lint:check
composer types:check
npm run check
npm run types:check
php artisan test --compact
```
