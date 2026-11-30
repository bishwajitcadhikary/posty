<?php

namespace Database\Factories;

use App\Data\AccountSettingsData;
use App\Data\BrandVoiceProfileData;
use App\Enums\AccountType;
use App\Enums\SocialPlatform;
use App\Models\SocialAccount;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SocialAccount>
 */
class SocialAccountFactory extends Factory
{
    public function definition(): array
    {
        $handle = fake()->userName();

        return [
            'user_id' => User::factory(),
            'platform' => SocialPlatform::Threads,
            'platform_account_id' => (string) fake()->unique()->numerify('##########'),
            'handle' => $handle,
            'display_name' => fake()->name(),
            'avatar_url' => null,
            'account_type' => AccountType::Personal,
            'access_token' => 'token_'.fake()->regexify('[A-Za-z0-9]{32}'),
            'refresh_token' => 'refresh_'.fake()->regexify('[A-Za-z0-9]{32}'),
            'token_expires_at' => CarbonImmutable::now()->addDays(30),
            'token_scopes' => ['basic', 'manage_replies'],
            'needs_reauth' => false,
            'reauth_alerted_at' => null,
            'settings' => AccountSettingsData::defaultsForPlatform(500),
            'brand_voice' => new BrandVoiceProfileData,
            'is_active' => true,
            'is_paused' => false,
            'paused_at' => null,
            'last_gap_fill_at' => null,
            'last_webhook_at' => null,
        ];
    }

    public function paused(): static
    {
        return $this->state(fn (array $attributes): array => [
            'is_paused' => true,
            'paused_at' => CarbonImmutable::now(),
        ]);
    }

    public function expiringSoon(): static
    {
        return $this->state(fn (array $attributes): array => [
            'token_expires_at' => CarbonImmutable::now()->addDays(2),
        ]);
    }

    public function needsReauth(): static
    {
        return $this->state(fn (array $attributes): array => [
            'needs_reauth' => true,
        ]);
    }
}
