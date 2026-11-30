<?php

namespace Database\Factories;

use App\Models\Commenter;
use App\Models\SocialAccount;
use App\Models\SocialComment;
use App\Models\SocialPost;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SocialComment>
 */
class SocialCommentFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'social_account_id' => SocialAccount::factory(),
            'social_post_id' => SocialPost::factory(),
            'commenter_id' => Commenter::factory(),
            'platform_comment_id' => (string) fake()->unique()->numerify('comment_##########'),
            'depth' => 0,
            'body' => fake()->sentence(),
            'is_spam' => false,
            'needs_priority_alert' => false,
            'ingested_via' => 'webhook',
            'commented_at' => CarbonImmutable::now(),
        ];
    }
}
