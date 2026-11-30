<?php

namespace App\Services\Autonomy;

use App\Enums\CommentIntent;
use App\Models\CommentDraft;
use App\Models\SocialAccount;
use App\Models\SocialComment;
use Carbon\CarbonImmutable;

class TrustedModeEvaluator
{
    public function canAutoPublish(SocialAccount $account, SocialComment $comment): bool
    {
        $settings = $account->settings;

        if (! $settings->trusted_mode_enabled) {
            return false;
        }

        if (! $account->is_active || $account->is_paused || $account->needs_reauth) {
            return false;
        }

        if ($comment->is_spam || $comment->depth > 0) {
            return false;
        }

        if ($comment->intent === null) {
            return false;
        }

        if (in_array($comment->intent, [CommentIntent::CriticismSupport, CommentIntent::SpamAbuse], true)) {
            return false;
        }

        if (! in_array($comment->intent->value, $settings->trusted_mode_intents, true)) {
            return false;
        }

        if (($comment->triage_confidence ?? 0.0) < $settings->trusted_mode_min_confidence) {
            return false;
        }

        $todayAutoCount = CommentDraft::query()
            ->where('social_account_id', $account->id)
            ->where('decision', 'trusted_auto')
            ->where('created_at', '>=', CarbonImmutable::now()->startOfDay())
            ->count();

        return $todayAutoCount < $settings->trusted_mode_daily_cap;
    }
}
