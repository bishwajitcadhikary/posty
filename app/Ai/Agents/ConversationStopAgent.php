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

class ConversationStopAgent implements Agent, HasMiddleware, HasStructuredOutput
{
    use Promptable;

    public function __construct(
        private readonly SocialAccount $account,
    ) {}

    public function instructions(): Stringable|string
    {
        return <<<'TEXT'
You evaluate whether an ongoing nested social media comment thread should stop politely without another reply.
Set should_stop = true when:
- The commenter sent a simple acknowledgment ("thanks", "got it", "cool", emoji-only, etc.)
- The conversation has naturally concluded or risks an endless back-and-forth loop.
Set should_stop = false only when there is a genuine follow-up question or unresolved point.
TEXT;
    }

    /**
     * @return array<int, object>
     */
    public function middleware(): array
    {
        return [
            new MeterAndGuardAiUsage($this->account, 'conversation_stop', self::class),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'should_stop' => $schema->boolean()->required(),
            'reason' => $schema->string()->required(),
        ];
    }
}
