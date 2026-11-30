<?php

namespace Database\Factories;

use App\Models\TelegramBot;
use DefStudio\Telegraph\Database\Factories\TelegraphBotFactory;
use Illuminate\Support\Str;

class TelegramBotFactory extends TelegraphBotFactory
{
    protected $model = TelegramBot::class;

    public function definition(): array
    {
        return [
            'user_id' => null,
            'token' => fake()->numerify('########').':'.fake()->regexify('[A-Za-z0-9_-]{35}'),
            'name' => 'PostyBot',
            'webhook_key' => Str::uuid()->toString(),
            'webhook_secret' => Str::random(40),
            'is_system_default' => false,
        ];
    }

    public function systemDefault(): static
    {
        return $this->state(fn (array $attributes): array => [
            'user_id' => null,
            'is_system_default' => true,
        ]);
    }
}
