<?php

namespace Database\Factories;

use App\Models\BrandVoiceExample;
use App\Models\SocialAccount;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<BrandVoiceExample>
 */
class BrandVoiceExampleFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'social_account_id' => SocialAccount::factory(),
            'example_type' => 'reply_approved',
            'context_snippet' => fake()->sentence(),
            'original_draft' => fake()->sentence(),
            'final_text' => fake()->sentence(),
        ];
    }
}
