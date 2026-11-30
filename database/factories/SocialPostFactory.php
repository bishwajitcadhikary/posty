<?php

namespace Database\Factories;

use App\Models\SocialAccount;
use App\Models\SocialPost;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<SocialPost>
 */
class SocialPostFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'social_account_id' => SocialAccount::factory(),
            'origin' => 'ingested',
            'platform_post_id' => (string) fake()->unique()->numerify('post_##########'),
            'permalink' => 'https://example.com/posts/'.Str::random(8),
            'state' => 'published',
            'language' => 'en',
            'body' => fake()->paragraph(),
            'idempotency_key' => Str::uuid()->toString(),
            'published_at' => CarbonImmutable::now()->subHour(),
            'awaiting_edit_reply' => false,
        ];
    }
}
