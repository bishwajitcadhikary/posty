<?php

namespace Database\Factories;

use App\Models\SocialAccount;
use App\Models\TelegramBot;
use App\Models\TelegramConnection;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<TelegramConnection>
 */
class TelegramConnectionFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'social_account_id' => SocialAccount::factory(),
            'telegraph_bot_id' => TelegramBot::factory(),
            'telegraph_chat_id' => null,
            'authorized_telegram_user_ids' => [],
            'pairing_code' => strtoupper(Str::random(8)),
            'pairing_expires_at' => CarbonImmutable::now()->addMinutes(15),
            'is_active' => true,
        ];
    }
}
