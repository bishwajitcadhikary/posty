<?php

namespace App\Http\Requests;

use App\Enums\AiProvider;
use App\Enums\CommentFilterMode;
use App\Enums\PillarFormat;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateAccountSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'approval_timeout_hours' => ['required', 'integer', 'min:1', 'max:168'],
            'ai_monthly_spend_cap_usd' => ['required', 'numeric', 'min:0', 'max:1000'],
            'ai_warning_threshold_percent' => ['required', 'integer', 'min:10', 'max:99'],
            'comment_approval_filter' => ['required', Rule::enum(CommentFilterMode::class)],
            'max_nested_reply_depth' => ['required', 'integer', 'min:0', 'max:3'],
            'daily_new_post_limit' => ['required', 'integer', 'min:0', 'max:20'],
            'quiet_hours_start' => ['required', 'date_format:H:i'],
            'quiet_hours_end' => ['required', 'date_format:H:i'],
            'timezone' => ['required', 'timezone'],
            'gap_fill_interval_minutes' => ['required', 'integer', 'min:5', 'max:120'],
            'reply_max_sentences' => ['required', 'integer', 'min:1', 'max:6'],
            'post_max_characters' => ['required', 'integer', 'min:100', 'max:3000'],
            'default_language' => ['required', 'string', 'max:10'],
            'match_commenter_language' => ['boolean'],
            'allow_hashtags_if_unprompted' => ['boolean'],
            'allow_links_if_unprompted' => ['boolean'],
            'allow_emojis_if_unprompted' => ['boolean'],
            'niche_keywords' => ['nullable', 'array'],
            'niche_keywords.*' => ['string', 'max:64'],
            'content_pillars' => ['nullable', 'array'],
            'content_pillars.*' => [Rule::enum(PillarFormat::class)],
            'trusted_mode_enabled' => ['boolean'],
            'trusted_mode_intents' => ['nullable', 'array'],
            'trusted_mode_intents.*' => ['string', 'max:32'],
            'trusted_mode_min_confidence' => ['required', 'numeric', 'min:0.5', 'max:1'],
            'trusted_mode_daily_cap' => ['required', 'integer', 'min:1', 'max:100'],
            'evergreen_recycle_min_age_days' => ['required', 'integer', 'min:30', 'max:365'],
            'preferred_ai_provider' => ['nullable', Rule::enum(AiProvider::class)],
            'use_tracked_short_links' => ['boolean'],
        ];
    }
}
