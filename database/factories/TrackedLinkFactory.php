<?php

namespace Database\Factories;

use App\Models\SocialPost;
use App\Models\TrackedLink;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<TrackedLink>
 */
class TrackedLinkFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'social_post_id' => SocialPost::factory(),
            'code' => Str::random(10),
            'target_url' => $this->faker->url(),
            'clicks' => 0,
            'last_clicked_at' => null,
        ];
    }
}
