<?php

namespace Database\Factories;

use App\Models\ContentSource;
use App\Models\DiscoveredTopic;
use App\Models\SocialAccount;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DiscoveredTopic>
 */
class DiscoveredTopicFactory extends Factory
{
    public function definition(): array
    {
        $url = 'https://example.com/articles/'.fake()->slug();

        return [
            'user_id' => User::factory(),
            'social_account_id' => SocialAccount::factory(),
            'content_source_id' => ContentSource::factory(),
            'canonical_url_hash' => hash('sha256', $url),
            'url' => $url,
            'title' => fake()->sentence(),
            'summary' => fake()->paragraph(),
            'relevance_score' => 0.85,
            'status' => 'queued',
            'published_at' => CarbonImmutable::now(),
        ];
    }
}
