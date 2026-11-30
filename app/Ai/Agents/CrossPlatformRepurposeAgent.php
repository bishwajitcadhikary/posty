<?php

namespace App\Ai\Agents;

use App\Ai\Middleware\MeterAndGuardAiUsage;
use App\Models\SocialAccount;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\HasMiddleware;
use Laravel\Ai\Contracts\HasStructuredOutput;
use Laravel\Ai\Promptable;
use Stringable;

class CrossPlatformRepurposeAgent implements Agent, HasMiddleware, HasStructuredOutput
{
    use Promptable;

    public function __construct(
        private readonly SocialAccount $billingAccount,
    ) {}

    public function instructions(): Stringable|string
    {
        return <<<'TEXT'
You are a multi-platform social media editor.
Given one core idea/brief and a list of target accounts (each with its platform, handle, max character limit, and brand voice), produce one native variant per target account_id:
- Threads / X: crisp conversational take within the character limit; put source_url in first_comment_url instead of body.
- LinkedIn: structured professional breakdown with clear takeaways.
- Instagram / Facebook: visual-first caption with recommended visual_strategy (quote_card, stat_card, link_card, or ai_image), visual_payload, and alt_text.
TEXT;
    }

    /**
     * @return array<int, object>
     */
    public function middleware(): array
    {
        return [
            new MeterAndGuardAiUsage($this->billingAccount, 'repurpose', self::class),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'variants' => $schema->array()->items(
                $schema->object([
                    'social_account_id' => $schema->integer()->required(),
                    'body' => $schema->string()->required(),
                    'first_comment_url' => $schema->string()->nullable(),
                    'visual_strategy' => $schema->string()->enum(['none', 'quote_card', 'stat_card', 'link_card', 'ai_image'])->required(),
                    'visual_payload' => $schema->string()->nullable(),
                    'alt_text' => $schema->string()->nullable(),
                ]),
            )->required(),
        ];
    }
}
