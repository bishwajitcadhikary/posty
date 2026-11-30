<?php

namespace Database\Factories;

use App\Models\AiUsageLog;
use App\Models\SocialAccount;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AiUsageLog>
 */
class AiUsageLogFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'social_account_id' => SocialAccount::factory(),
            'agent_name' => 'TestAgent',
            'provider' => 'openai',
            'model' => 'gpt-4o-mini',
            'operation' => 'reply_draft',
            'prompt_tokens' => 200,
            'completion_tokens' => 60,
            'cached_tokens' => 0,
            'image_count' => 0,
            'cost_usd' => 0.000066,
            'usage_month' => CarbonImmutable::now()->format('Y-m'),
        ];
    }
}
