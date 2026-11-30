<?php

namespace Database\Factories;

use App\Models\PostMetricSnapshot;
use App\Models\SocialPost;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PostMetricSnapshot>
 */
class PostMetricSnapshotFactory extends Factory
{
    public function definition(): array
    {
        $impressions = $this->faker->numberBetween(200, 10000);
        $likes = $this->faker->numberBetween(5, 300);
        $replies = $this->faker->numberBetween(0, 50);
        $reposts = $this->faker->numberBetween(0, 40);
        $engagementRate = $impressions > 0
            ? round(($likes + $replies + $reposts) / $impressions, 4)
            : 0.0;

        return [
            'user_id' => User::factory(),
            'social_post_id' => SocialPost::factory(),
            'impressions' => $impressions,
            'likes' => $likes,
            'replies' => $replies,
            'reposts' => $reposts,
            'link_clicks' => $this->faker->numberBetween(0, 40),
            'engagement_rate' => $engagementRate,
            'captured_at' => CarbonImmutable::now(),
        ];
    }
}
