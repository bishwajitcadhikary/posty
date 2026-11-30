# Milestone 2 — Phase 2: Autonomous Content Creation, Media & Smart Scheduling

> **Prerequisites**: Milestone 1 complete and passing all checks.  
> **Goal**: Discover same-day niche topics with strict URL + semantic deduplication, draft pillar-rotated posts with visual cards or AI imagery, approve/schedule via Telegram respecting quiet hours, and publish with clean first-comment source URL placement.

---

## 1. Schema, State Machines & Models

- **[NEW] Migrations**:
    - `create_content_sources_table`
    - `create_discovered_topics_table` (with `pgsql` vector / `sqlite` json guard + unique `['social_account_id', 'canonical_url_hash']`)
- **[NEW] Spatie Model States (`app/States/SocialPost/`)**:
    - Base `SocialPostState`: `Drafted`, `PendingApproval`, `Scheduled`, `Approved`, `Publishing`, `Published`, `Rejected`, `Expired`, `Failed`.
    - Allowed transitions:
        - `Drafted -> PendingApproval`
        - `PendingApproval -> Approved | Scheduled | Rejected | Expired`
        - `Scheduled -> Publishing | Rejected`
        - `Approved -> Publishing`
        - `Publishing -> Published | Failed`
        - `Failed -> Publishing` (explicit owner Retry)
- **[NEW] Models, Factories & Policies**:
    - `ContentSource`, `DiscoveredTopic` (both using `BelongsToTenant`, `HasActivity`), `ContentSourcePolicy`.
    - Configure `SocialPost` to implement `Spatie\MediaLibrary\HasMedia` (`InteractsWithMedia`), registering the `media` collection on the public `media` disk (`config('filesystems.disks.media')`).

---

## 2. Configurable Topic Discovery & Strict Deduplication

- **[NEW] Source Fetchers (`app/Services/Discovery/Fetchers/`)**:
    - Contract `TopicSourceFetcher`: `fetch(ContentSource $source): Collection<DiscoveredTopicCandidate>`
    - `RssNewsletterFetcher`: HTTP fetch via Laravel `Http` (sending `If-None-Match` with stored `etag`, handling `304 Not Modified`) -> parsed via `simplepie/simplepie`.
    - `SubredditFetcher`: Reddit JSON feed with custom User-Agent + rate-limit respect.
    - `NewsApiFetcher`: configurable provider (GNews / NewsAPI / Tavily via `config/posty.php`).
    - `TopicKeywordFetcher`: rotates evergreen user-seeded topic prompts.
- **[NEW] `app/Services/Discovery/UrlCanonicalizer.php`**:
    - Strips tracking params (`utm_*`, `fbclid`, `gclid`, `ref`), normalizes scheme/host/trailing slash, hashes via SHA-256 (`canonical_url_hash`).
- **[NEW] `app/Jobs/DiscoverTopicsJob.php`** & **`app/Jobs/DiscoverAccountTopicsJob.php`** (queue: `discovery`, `HydrateTenantContext`):
    - Scheduled every 30–60 minutes; dispatches one child job per active unpaused account.
    - **2-Stage Deduplication before LLM Scoring**:
        1. Exact `canonical_url_hash` check against `discovered_topics`.
        2. Vector embedding via `Laravel\Ai\Embeddings::for($title."\n".$summary)->generate()` compared via `VectorSearchService` (`minSimilarity: 0.82`) against recent `discovered_topics` (last 14 days) and `social_posts` (last 45 days). Duplicates are saved with `status = duplicate` and skipped before invoking `TopicDiscoveryAgent`.
- **[NEW] `app/Ai/Agents/TopicDiscoveryAgent.php`** (`Agent`, `HasStructuredOutput`, `HasMiddleware`):
    - Scores candidate items (`relevance_score: 0.0..1.0`) against `niche_keywords` and `BrandVoiceProfileData`, proposing a specific angle.

---

## 3. Pillar Rotation, Post Drafting & Media Generation

- **[NEW] `app/Ai/Agents/PostDraftAgent.php`** (`Agent`, `HasStructuredOutput`, `HasMiddleware`):
    - Output schema: `body`, `first_comment_url` (nullable), `visual_strategy` (`none|quote_card|stat_card|link_card|ai_image`), `visual_payload` (headline/stat/quote/prompt), `alt_text`.
- **[NEW] `app/Services/Media/VisualCardRenderer.php`**:
    - `quote_card`, `stat_card`, `link_card`: renders clean Blade/Tailwind views (`resources/views/cards/{quote,stat,link}.blade.php`) to PNG via `spatie/browsershot` (`windowSize(1200, 675)`, using `config('posty.browsershot.node_binary')` and `chrome_path`).
    - `ai_image`: calls `Laravel\Ai\Image::of($prompt)->landscape()->generate()`, optimizes/resizes via `intervention/image-laravel` (`scaleDown()`).
    - Attaches generated PNG to `SocialPost` via `addMedia($tmpPath)->toMediaCollection('media')`, verifies public HTTPS URL resolution, and cleans up temp files.
- **[NEW] `app/Jobs/GenerateAutonomousPostJob.php`** (queue: `ai-drafting`, `HydrateTenantContext`):
    - Checks `daily_new_post_limit` in account's local `timezone` (`CarbonImmutable::now($tz)->startOfDay()` -> `endOfDay()` converted to UTC) across `PendingApproval`, `Scheduled`, `Approved`, `Publishing`, and `Published` autonomous posts.
    - Rotates `pillar_format` across `settings->content_pillars`, strictly excluding the immediately preceding post's `pillar_format`.
    - Enforces `min($settings->post_max_characters, $driver->capabilities()->maxPostCharacters)` and strips any accidental inline source URLs from `body` into `first_comment_url`.
    - Generates visual asset (if recommended), stores post embedding, creates `SocialPost` in `PendingApproval` state (`expires_at = now()->addHours($settings->approval_timeout_hours)`), and dispatches `SendPostApprovalCardJob`.

---

## 4. Telegram Preview, Smart Scheduling & Publishing

- **[NEW] `app/Services/Scheduling/SmartScheduleCalculator.php`**:
    - Uses `CarbonImmutable` in the account's `timezone` to pick the next optimal engagement slot while:
        1. Strictly avoiding `quiet_hours_start..quiet_hours_end` (handling midnight wrap-around like `22:00–07:00` and DST transitions).
        2. Spacing posts at least 3 hours apart from existing `Scheduled`/`Published` posts on the same account.
        3. Returning a UTC `CarbonImmutable` timestamp for `scheduled_for`.
- **[NEW] `app/Jobs/SendPostApprovalCardJob.php`** (queue: `telegram`):
    - If media is attached, sends via `$chat->photo($mediaUrl)->html($caption)` (respecting Telegram's 1,024-char photo caption limit; if caption exceeds 1,024 chars, sends photo + linked text message).
    - Shows body, alt text, queued `first_comment_url` note, and next suggested smart-schedule slot.
    - Inline buttons: `[✅ Publish Now] [🕒 Schedule] [✏️ Edit] [🔄 Regenerate] [❌ Reject]`.
- **[MODIFY] `app/Http/Telegram/PostyWebhookHandler.php`**:
    - `publish_post`: `PendingApproval -> Approved` -> `PublishSocialPostJob`.
    - `schedule_post`: computes slot via `SmartScheduleCalculator`, sets `scheduled_for`, transitions `PendingApproval -> Scheduled`.
    - `edit_post`: `forceReply(selective: true)` stores `edit_prompt_message_id`; owner's reply updates `body` and re-renders preview with `[✅ Publish Now] [🕒 Schedule] [❌ Reject]`.
    - `regen_post` & `reject_post`: records `BrandVoiceExample(post_rejected)` on reject.
- **[NEW] `app/Jobs/PublishScheduledPostsJob.php`** (runs every minute in `routes/console.php`):
    - Selects `Scheduled` posts with `scheduled_for <= now()` and dispatches `PublishSocialPostJob` per post.
- **[NEW] `app/Jobs/PublishSocialPostJob.php`** (`ShouldBeUnique`, queue: `publishing`, backoff `[10, 30, 120, 300]`):
    - Transitions `Approved|Scheduled -> Publishing`, calls `SocialPlatformDriver::publishPost()` (including Meta container polling until `FINISHED` and X 2-step media upload), stores `platform_post_id` & `published_at`, transitions `Publishing -> Published`.
    - Records `BrandVoiceExample(post_approved|post_edited)` and sends Telegram confirmation.
    - Immediately dispatches `AttachFirstCommentLinkJob` if `first_comment_url` is non-empty and `$driver->capabilities()->supportsFirstComment` is `true`.
- **[NEW] `app/Jobs/AttachFirstCommentLinkJob.php`** (queue: `publishing`):
    - Posts `first_comment_url` as the first reply on `platform_post_id` and records `first_comment_platform_id`.
- Extend `ExpirePendingDraftsJob` to also expire unanswered `SocialPost`s in `PendingApproval` past `expires_at`.

---

## 5. Inertia v3 Control Plane Pages

- **[NEW] `ContentSourceController`** -> **`resources/js/pages/sources/index.tsx`**: CRUD for RSS/newsletter/subreddit/news API/keyword sources + deduplicated `DiscoveredTopic` queue view with manual "Draft Now" trigger.
- **[NEW] `PostController`** -> **`resources/js/pages/posts/index.tsx`**: filterable feed & schedule calendar of autonomous/ingested posts with visual card previews, alt text, first-comment URL badge, and state tags.

---

## 6. Milestone 2 Tests & Definition of Done

### Automated Tests

- `tests/Feature/Content/DiscoveryAndPublishingTest.php`:
    - RSS/newsletter parsing + ETag 304 handling.
    - Exact URL canonicalization deduplication & vector semantic deduplication (`>= 0.82`).
    - Non-consecutive `pillar_format` rotation across consecutive drafts.
    - `daily_new_post_limit` enforcement in account local timezone.
    - `post_max_characters` capped to platform maximum (e.g., X `280`).
    - `SmartScheduleCalculator` skips quiet hours (including midnight wrap-around) and spaces posts.
    - Visual card rendering (`Browsershot` mocked/faked in unit test) & `Image::fake()` attachment with alt text.
    - Scheduled publish dispatches once (`idempotency_key`) and chains `AttachFirstCommentLinkJob`.

### Verification Commands

```bash
vendor/bin/pint --dirty --format agent
composer lint:check
composer types:check
npm run check
npm run types:check
php artisan test --compact
```
