# Milestone 1 — Phase 1: Real-Time Comment Management & Reply Engine

> **Prerequisites**: Milestone 0 complete and passing all checks.  
> **Goal**: Deliver end-to-end real-time comment ingestion, AI triage, local context-aware reply drafting, Telegram approval cards with mobile Edit UX, idempotent publishing, expiration, and self-healing gap-fill reconciliation.

---

## 1. Schema, State Machines & Models

- **[NEW] Migrations**:
    - `create_social_posts_table` (with `pgsql` vector / `sqlite` json guard)
    - `create_commenters_table`
    - `create_social_comments_table`
    - `create_comment_drafts_table`
    - `create_brand_voice_examples_table` (with `pgsql` vector / `sqlite` json guard)
- **[NEW] Spatie Model States (`app/States/CommentDraft/`)**:
    - Base `CommentDraftState` with states: `PendingApproval`, `Approved`, `Rejected`, `Expired`, `Publishing`, `Published`, `Failed`, `Superseded`.
    - Allowed transitions:
        - `PendingApproval -> Approved | Rejected | Expired | Superseded`
        - `Approved -> Publishing`
        - `Publishing -> Published | Failed`
        - `Failed -> Publishing` (explicit owner Retry)
- **[NEW] Models, Factories & Policies**:
    - `SocialPost`, `Commenter`, `SocialComment`, `CommentDraft`, `BrandVoiceExample` (all using `BelongsToTenant` and `HasActivity`).
    - `SocialPostPolicy`, `CommentDraftPolicy`.

---

## 2. Webhook Ingestion & Self-Healing Gap-Fill

- **[NEW] `app/Jobs/Webhooks/ProcessSocialWebhookJob.php`** (extends `Spatie\WebhookClient\Jobs\ProcessWebhookJob`, queue: `webhooks`):
    - Normalizes platform payload into `InboundCommentEventData` via driver/normalizer.
    - Skips self-echoes where `commenter.platform_user_id === $account->platform_account_id`.
    - Upserts parent `SocialPost` (if `origin = ingested` and not yet local), upserts `Commenter` (incrementing `interaction_count`), and inserts `SocialComment` via `firstOrCreate(['social_account_id' => ..., 'platform_comment_id' => ...])`.
    - Only dispatches `TriageSocialCommentJob` when `wasRecentlyCreated === true` (guarantees 100% webhook idempotency).
- **[NEW] `app/Jobs/GapFillCommentsJob.php`** & **`app/Jobs/GapFillAccountCommentsJob.php`** (queue: `gap-fill`):
    - Dispatcher runs every minute via `routes/console.php`, selects active unpaused accounts where `last_gap_fill_at` is null or older than `settings->gap_fill_interval_minutes`, and dispatches per-account child jobs.
    - Child job fetches recent posts (`fetchRecentPosts`) and comments (`fetchPostComments`), diffs against local `platform_comment_id`s, and routes missed comments through the exact same `TriageSocialCommentJob` pipeline. Updates `last_gap_fill_at`.

---

## 3. Triage, Local Context Assembly & Reply Drafting

- **[NEW] `app/Ai/Agents/CommentTriageAgent.php`** (`Agent`, `HasStructuredOutput`, `HasMiddleware`):
    - Output schema: `intent` (`high_value_lead|product_question|praise|criticism_support|spam_abuse`), `confidence` (`0.0..1.0`), `language` (ISO-639-1), `is_spam` (`bool`), `needs_priority_alert` (`bool`), `reasoning` (`string`).
- **[NEW] `app/Jobs/TriageSocialCommentJob.php`** (queue: `ai-drafting`, `HydrateTenantContext`):
    - Aborts cleanly if account `is_paused` or comment `depth > $settings->max_nested_reply_depth` (default `0` in Phase 1).
    - Calls `CommentTriageAgent`.
    - If `is_spam === true` or `intent === SpamAbuse`: marks comment as spam, logs audit entry, **stops immediately** (zero reply tokens).
    - Checks `comment_approval_filter` (e.g., skip drafting if filter is `LeadsAndQuestionsOnly` and intent is `Praise`).
    - If `needs_priority_alert` (`HighValueLead` or urgent `CriticismSupport`): immediately sends `🚨 Priority Comment Alert` via Telegram while drafting proceeds.
    - Dispatches `DraftCommentReplyJob`.
- **[NEW] `app/Services/Context/CommentContextAssembler.php`**:
    - 100% local PostgreSQL query (zero outbound social API calls):
        - Parent `SocialPost` body, metadata, alt text.
        - Full thread history (`root_comment_id`, chronological).
        - `Commenter` interaction history across prior posts on the same `SocialAccount`.
        - Top 5 stylistically relevant `BrandVoiceExample` records via `VectorSearchService` + most recent Edit/Reject examples.
- **[NEW] `app/Ai/Agents/ReplyDraftAgent.php`** (`Agent`, `HasStructuredOutput`, `HasMiddleware`):
    - Consumes assembled context, `AccountSettingsData` drafting rules (`reply_max_sentences`, `match_commenter_language`, `allow_hashtags_if_unprompted`, `allow_links_if_unprompted`, `allow_emojis_if_unprompted`), and optional `tone_modifier` (`default|shorter|warmer|more_direct`).
- **[NEW] `app/Services/Content/ReplyConstraintEnforcer.php`**:
    - Deterministic post-generation guard: strips unprompted hashtags, links, or emojis when the commenter did not include them and the corresponding setting is `false`; enforces platform character cap.
- **[NEW] `app/Jobs/DraftCommentReplyJob.php`** (queue: `ai-drafting`):
    - Generates draft, runs `ReplyConstraintEnforcer`, creates `CommentDraft` in `PendingApproval` state with `expires_at = now()->addHours($settings->approval_timeout_hours)` and unique `idempotency_key`, then dispatches `SendReplyApprovalCardJob` (queue: `telegram`).

---

## 4. Telegram Approval Card, Mobile Edit UX & Expiration

- **[NEW] `app/Services/Telegram/ApprovalCardSender.php`** & **`app/Jobs/SendReplyApprovalCardJob.php`** (queue: `telegram`):
    - Card displays: Account handle + platform badge, Post permalink, Commenter handle + past interaction count, Intent tag, Comment text, Proposed reply.
    - Inline keyboard: `[✅ Approve] [✏️ Edit] [❌ Reject] [🔄 Regenerate]` (Regenerate expands/offers `Shorter`, `Warmer`, `More Direct`).
    - Stores returned `telegram_message_id` on `CommentDraft`.
- **[MODIFY] `app/Http/Telegram/PostyWebhookHandler.php`**:
    - Every callback acquires `Cache::lock("tg:action:reply:{$draftId}", 15)` and executes state transition inside `DB::transaction()`.
    - `approve_reply`: `PendingApproval -> Approved`, sets `final_text = draft_text`, `decision = approved`, `decided_by_telegram_user_id`, removes inline buttons, dispatches `PublishCommentReplyJob`.
    - `edit_reply`: marks `awaiting_edit_reply = true`, sends `$chat->message(...)->forceReply(placeholder: 'Type your exact reply...', selective: true)->send()`, stores `edit_prompt_message_id`. When owner replies, `handleChatMessage()` captures verbatim text, sets `final_text`, `decision = edited`, transitions `PendingApproval -> Approved`, and dispatches `PublishCommentReplyJob`.
    - `reject_reply`: `PendingApproval -> Rejected`, records `BrandVoiceExample(reply_rejected)`, removes buttons, publishes nothing.
    - `regen_reply`: transitions current draft to `Superseded`, dispatches `DraftCommentReplyJob` with incremented `version` and chosen `tone_modifier`.
    - `retry_reply`: from `Failed -> Publishing`, re-dispatches `PublishCommentReplyJob`.
- **[NEW] `app/Jobs/ExpirePendingDraftsJob.php`** (scheduled every 5 minutes in `routes/console.php`):
    - Finds `PendingApproval` drafts with `expires_at <= now()`, transitions to `Expired`, removes Telegram inline buttons, sends **one** expiration notice, never publishes.

---

## 5. Idempotent Publishing & UI Inspector

- **[NEW] `app/Jobs/PublishCommentReplyJob.php`** (`ShouldBeUnique`, queue: `publishing`, backoff `[10, 30, 120, 300]`):
    - Transitions `Approved -> Publishing` inside transaction; calls `SocialPlatformDriver::publishReply()`; stores `published_platform_reply_id`; transitions `Publishing -> Published`.
    - Records `BrandVoiceExample` (`reply_approved` or `reply_edited`) with embedding and logs `activity()`.
    - Sends Telegram confirmation with published reply text + permalink.
    - `failed()`: transitions `Publishing -> Failed` and sends urgent Telegram failure alert with `[🔁 Retry]` button.
- **[NEW] `app/Http/Controllers/CommentController.php`** -> **`resources/js/pages/comments/index.tsx`**:
    - Filterable comment & draft inspector (by account, intent, draft state) showing thread context, draft versions, and approval status (`usePoll` for live updates).

---

## 6. Milestone 1 Tests & Definition of Done

### Automated Tests

- `tests/Feature/Comments/CommentPipelineTest.php`:
    - Full happy path: webhook -> triage -> local context -> draft -> Telegram card -> Approve -> published exactly once.
    - Duplicate webhook delivery & double-tap Approve publish **strictly once**.
    - Unauthorized Telegram user tapping buttons is rejected and logged.
    - Edit flow via `reply_to_message` publishes exact verbatim owner text and records `BrandVoiceExample(reply_edited)`.
    - Reject publishes nothing and records `BrandVoiceExample(reply_rejected)`.
    - Regenerate supersedes v1 and delivers v2 with requested tone.
    - Spam comment stops at triage (zero reply draft calls).
    - Priority lead/criticism triggers immediate Telegram alert.
    - `ReplyConstraintEnforcer` strips unprompted hashtags/links/emojis.
    - `ExpirePendingDraftsJob` transitions expired drafts without publishing and sends one notice.
    - `GapFillCommentsJob` catches missed comments and ignores already-ingested IDs.
- `tests/Feature/Settings/LiveConfigurabilityTest.php`:
    - Updating `approval_timeout_hours` (`6 -> 2`), `comment_approval_filter`, or `/pause` applies immediately to subsequent jobs.

### Verification Commands

```bash
vendor/bin/pint --dirty --format agent
composer lint:check
composer types:check
npm run check
npm run types:check
php artisan test --compact
```
