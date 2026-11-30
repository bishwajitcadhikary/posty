<?php

namespace Database\Factories;

use App\Enums\AiProvider;
use App\Models\TenantAiCredential;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TenantAiCredential>
 */
class TenantAiCredentialFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'provider' => AiProvider::OpenAi,
            'label' => 'Primary OpenAI Key',
            'api_key' => 'sk-test-'.fake()->regexify('[A-Za-z0-9]{24}'),
            'default_text_model' => 'gpt-4o-mini',
            'default_image_model' => null,
            'is_active' => true,
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn (array $attributes): array => [
            'is_active' => false,
        ]);
    }
}
