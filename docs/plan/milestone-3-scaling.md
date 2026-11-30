# Milestone 3 — Phase 3: Cross-Platform Scaling, Brand Voice & Nested Threads

> **Prerequisites**: Milestone 2 complete and passing all checks.  
> **Goal**: Enable self-learning Brand Voice extraction from owner edits/rejections, single-brief cross-platform campaign repurposing with unified Telegram bundle approvals, and multi-turn nested thread replies with graceful conversation-stop detection.

---

## 1. Schema & Models

- **[NEW] Migrations**:
    - `create_campaigns_table` (`id`, `user_id`, `title`, `core_brief`, `source_url`, `telegram_message_id`, `status`, `timestamps`)
    - Ensure `social_posts.campaign_id` foreign key is linked (`nullOnDelete()`).
- **[NEW] Model, Factory & Policy**:
    - `Campaign` (`BelongsToTenant`, `HasActivity`, `hasMany(SocialPost::class)`), `CampaignPolicy`.

---

## 2. Self-Learning Brand Voice Engine

- **[NEW] `app/Ai/Agents/BrandVoiceExtractorAgent.php`** (`Agent`, `HasStructuredOutput`, `HasMiddleware`):
    - Input: current `BrandVoiceProfileData` + recent `BrandVoiceExample` records (weighted heavily toward `*_edited` diffs showing `original_draft` vs `final_text`, plus `*_rejected` items).
    - Output schema matching `BrandVoiceProfileData`: `tone_summary`, `preferred_phrases` (`string[]`), `sentence_rhythm`, `banned_cliches` (`string[]`), `off_limit_topics` (`string[]`).
    - Preserves any owner-locked manual overrides (`manual_locked_rules`) so AI updates never erase explicit user rules.
- **[NEW] `app/Jobs/AnalyzeBrandVoiceJob.php`** (queue: `ai-drafting`, `HydrateTenantContext`):
    - Triggered automatically after every `N` (default 5) new `*_edited` or `*_rejected` `BrandVoiceExample` rows on an account, AND weekly via scheduler.
    - Updates `SocialAccount::$brand_voice` (`last_analyzed_at = now()`) and logs summary to `activitylog`.
- **[MODIFY] `pages/accounts/show.tsx`**:
    - Add Living Brand Voice viewer + manual override editor (preferred phrases, banned clichés, off-limit topics, and a "Re-analyze Voice Now" action).

---

## 3. Cross-Platform Content Repurposing & Unified Telegram Bundles

- **[NEW] `app/Ai/Agents/CrossPlatformRepurposeAgent.php`** (`Agent`, `HasStructuredOutput`, `HasMiddleware`):
    - Transforms one `Campaign` (`core_brief` + optional `source_url`) into native drafts for all selected target `SocialAccount`s in a single structured call (respecting each account's `BrandVoiceProfileData`, platform capabilities, and `post_max_characters`):
        - **Threads / X**: concise conversational take (`<= 500` / `<= 280` chars) + `first_comment_url`.
        - **LinkedIn**: structured professional breakdown (`<= 3000` chars) with clear takeaways.
        - **Instagram / Facebook**: visual-first caption + recommended visual card / AI image + `alt_text`.
- **[NEW] `app/Services/Content/CrossPlatformRepurposer.php`** & **`app/Jobs/GenerateCampaignPostsJob.php`**:
    - Creates child `SocialPost` records (`origin = repurposed`, `campaign_id = $campaign->id`, state `PendingApproval`) and triggers visual asset generation for visual-first platforms.
- **[NEW] `app/Jobs/SendCampaignApprovalBundleJob.php`** (queue: `telegram`):
    - Sends a **unified multi-platform Telegram bundle card** summarizing every target account's draft.
    - Inline buttons: `[✅ Approve All] [🕒 Schedule All] [🔍 Review Individually] [❌ Reject All]`.
    - Tapping `Review Individually` sends each child `SocialPost` as its own standard Phase 2 approval card so individual platforms can be edited, regenerated, or rejected independently.
- **[MODIFY] `app/Http/Telegram/PostyWebhookHandler.php`**:
    - Add `approve_bundle`, `schedule_bundle`, `review_bundle`, `reject_bundle` callbacks (each guarded by `Cache::lock("tg:action:campaign:{$campaignId}", 15)`).
- **[NEW] `CampaignController`** -> **`resources/js/pages/campaigns/create.tsx`**:
    - Multi-account selector, core brief + optional source URL form, live character-limit indicators per selected platform, and campaign history list.

---

## 4. Multi-Turn Nested Thread Replies & Conversation Stop Rules

- **[NEW] `app/Services/Context/ThreadPolicyEvaluator.php`**:
    - Evaluates whether an inbound nested comment (`parent_comment_id !== null`) is eligible for reply:
        1. `depth <= $settings->max_nested_reply_depth` (configurable `0..3`; default `0` preserves Phase 1 behavior).
        2. Branch has not already been marked `stop_conversation = true`.
        3. Rate-limit guard: prevents replying more than `max_nested_reply_depth` times to the same commenter on the same post.
- **[NEW] `app/Ai/Agents/ConversationStopAgent.php`** (`Agent`, `HasStructuredOutput`, `HasMiddleware`):
    - Invoked only when `depth >= 1` before drafting a reply.
    - Output: `should_stop` (`bool`), `reason` (`string`, e.g. `"Simple acknowledgment / thanks"`, `"Conversation naturally concluded"`).
    - If `should_stop === true`: records `stop_conversation = true` on the thread/draft audit trail and stops cleanly—preventing endless bot-to-human loops.
- **[MODIFY] `app/Jobs/TriageSocialCommentJob.php`**:
    - Integrates `ThreadPolicyEvaluator` and `ConversationStopAgent` for nested replies (`depth >= 1`).

---

## 5. Milestone 3 Tests & Definition of Done

### Automated Tests

- `tests/Feature/BrandVoiceAndRepurposeTest.php`:
    - `AnalyzeBrandVoiceJob` extracts updated `BrandVoiceProfileData` from edit diffs & rejections while preserving owner-locked manual rules.
    - `CrossPlatformRepurposer` creates platform-native variants respecting each platform's character limit (`280` X, `500` Threads, `3000` LinkedIn).
    - Unified Telegram bundle card `approve_bundle` / `schedule_bundle` / `reject_bundle` transitions all child posts atomically; `review_bundle` dispatches individual post cards.
    - Nested thread depth ceiling enforces `0` (ignores depth 1) vs `2` (allows depth 1–2, blocks depth 3).
    - `ConversationStopAgent` returning `should_stop = true` halts drafting cleanly without sending a Telegram card.

### Verification Commands

```bash
vendor/bin/pint --dirty --format agent
composer lint:check
composer types:check
npm run check
npm run types:check
php artisan test --compact
```
