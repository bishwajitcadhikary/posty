<?php

namespace Database\Factories;

use App\Models\Commenter;
use App\Models\SocialAccount;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Commenter>
 */
class CommenterFactory extends Factory
{
    public function definition(): array
    {
        $handle = fake()->userName();

        return [
            'user_id' => User::factory(),
            'social_account_id' => SocialAccount::factory(),
            'platform_user_id' => (string) fake()->unique()->numerify('user_########'),
            'handle' => $handle,
            'display_name' => fake()->name(),
            'interaction_count' => 1,
            'last_interacted_at' => CarbonImmutable::now(),
        ];
    }
}
