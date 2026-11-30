<?php

namespace App\Ai\Agents;

use App\Ai\Middleware\MeterAndGuardAiUsage;
use App\Enums\CommentIntent;
use App\Models\SocialAccount;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\HasMiddleware;
use Laravel\Ai\Contracts\HasStructuredOutput;
use Laravel\Ai\Promptable;
use Stringable;

class CommentTriageAgent implements Agent, HasMiddleware, HasStructuredOutput
{
    use Promptable;

    public function __construct(
        private readonly SocialAccount $account,
    ) {}

    public function instructions(): Stringable|string
    {
        return <<<'TEXT'
You are a social media comment triage classifier.
Classify the incoming comment into exactly one intent:
- high_value_lead: potential customer, pricing/demo/purchase inquiry, partnership interest
- product_question: technical or product usage question
- praise: positive feedback, compliment, appreciation
- criticism_support: complaint, bug report, negative feedback, or support issue
- spam_abuse: spam, bot promotion, crypto/scam links, or abusive harassment

Detect the ISO-639-1 language code (e.g. "en", "es", "fr").
Set is_spam=true for spam_abuse.
Set needs_priority_alert=true for high_value_lead or urgent criticism_support.
TEXT;
    }

    /**
     * @return array<int, object>
     */
    public function middleware(): array
    {
        return [
            new MeterAndGuardAiUsage($this->account, 'triage', self::class),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'intent' => $schema->string()->enum(array_column(CommentIntent::cases(), 'value'))->required(),
            'confidence' => $schema->number()->min(0)->max(1)->required(),
            'language' => $schema->string()->required(),
            'is_spam' => $schema->boolean()->required(),
            'needs_priority_alert' => $schema->boolean()->required(),
            'reasoning' => $schema->string()->required(),
        ];
    }
}
