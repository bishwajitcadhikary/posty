<?php

namespace Database\Factories;

use App\Models\ContentSource;
use App\Models\SocialAccount;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ContentSource>
 */
class ContentSourceFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'social_account_id' => SocialAccount::factory(),
            'type' => 'rss',
            'name' => fake()->company().' Feed',
            'url_or_query' => 'https://example.com/feed.xml',
            'config' => [],
            'is_active' => true,
        ];
    }
}
