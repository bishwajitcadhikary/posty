<?php

namespace App\Data;

use App\Enums\CommentFilterMode;
use App\Enums\PillarFormat;
use Spatie\LaravelData\Data;

class AccountSettingsData extends Data
{
    /**
     * @param  array<int, string>  $niche_keywords
     * @param  array<int, string>  $content_pillars
     * @param  array<int, string>  $trusted_mode_intents
     */
    public function __construct(
        public int $approval_timeout_hours = 6,
        public float $ai_monthly_spend_cap_usd = 1.00,
        public int $ai_warning_threshold_percent = 80,
        public CommentFilterMode $comment_approval_filter = CommentFilterMode::AllNonSpam,
        public int $max_nested_reply_depth = 0,
        public int $daily_new_post_limit = 2,
        public string $quiet_hours_start = '00:00',
        public string $quiet_hours_end = '07:00',
        public string $timezone = 'UTC',
        public int $gap_fill_interval_minutes = 15,
        public int $reply_max_sentences = 2,
        public int $post_max_characters = 500,
        public string $default_language = 'en',
        public bool $match_commenter_language = true,
        public bool $allow_hashtags_if_unprompted = false,
        public bool $allow_links_if_unprompted = false,
        public bool $allow_emojis_if_unprompted = false,
        public array $niche_keywords = [],
        public array $content_pillars = [
            PillarFormat::HotTake->value,
            PillarFormat::TacticalBreakdown->value,
            PillarFormat::OpenQuestion->value,
            PillarFormat::DataStat->value,
            PillarFormat::ContrarianInsight->value,
        ],
        public bool $trusted_mode_enabled = false,
        public array $trusted_mode_intents = ['praise'],
        public float $trusted_mode_min_confidence = 0.90,
        public int $trusted_mode_daily_cap = 10,
        public int $evergreen_recycle_min_age_days = 60,
        public ?string $preferred_ai_provider = null,
        public bool $use_tracked_short_links = false,
    ) {}

    public static function defaultsForPlatform(int $maxPostCharacters): self
    {
        return new self(
            approval_timeout_hours: (int) config('posty.defaults.approval_timeout_hours', 6),
            ai_monthly_spend_cap_usd: (float) config('posty.defaults.ai_monthly_spend_cap_usd', 1.00),
            ai_warning_threshold_percent: (int) config('posty.defaults.ai_warning_threshold_percent', 80),
            max_nested_reply_depth: (int) config('posty.defaults.max_nested_reply_depth', 0),
            daily_new_post_limit: (int) config('posty.defaults.daily_new_post_limit', 2),
            quiet_hours_start: (string) config('posty.defaults.quiet_hours_start', '00:00'),
            quiet_hours_end: (string) config('posty.defaults.quiet_hours_end', '07:00'),
            timezone: (string) config('posty.defaults.timezone', 'UTC'),
            gap_fill_interval_minutes: (int) config('posty.defaults.gap_fill_interval_minutes', 15),
            reply_max_sentences: (int) config('posty.defaults.reply_max_sentences', 2),
            post_max_characters: min(
                (int) config('posty.defaults.post_max_characters', 500),
                $maxPostCharacters,
            ),
            default_language: (string) config('posty.defaults.default_language', 'en'),
            evergreen_recycle_min_age_days: (int) config('posty.defaults.evergreen_recycle_min_age_days', 60),
        );
    }
}
