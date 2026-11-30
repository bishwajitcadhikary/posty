<?php

namespace Database\Factories;

use App\Models\CommentDraft;
use App\Models\SocialAccount;
use App\Models\SocialComment;
use App\Models\User;
use App\States\CommentDraft\PendingApproval;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<CommentDraft>
 */
class CommentDraftFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'social_account_id' => SocialAccount::factory(),
            'social_comment_id' => SocialComment::factory(),
            'version' => 1,
            'state' => PendingApproval::class,
            'draft_text' => fake()->sentence(),
            'tone_modifier' => 'default',
            'expires_at' => CarbonImmutable::now()->addHours(6),
            'idempotency_key' => Str::uuid()->toString(),
            'awaiting_edit_reply' => false,
            'stop_conversation' => false,
        ];
    }
}
