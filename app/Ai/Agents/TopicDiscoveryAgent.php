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

class TopicDiscoveryAgent implements Agent, HasMiddleware, HasStructuredOutput
{
    use Promptable;

    public function __construct(
        private readonly SocialAccount $account,
    ) {}

    public function instructions(): Stringable|string
    {
        $keywords = implode(', ', $this->account->settings->niche_keywords);
        $offLimits = implode(', ', $this->account->brand_voice->off_limit_topics);
        $tone = $this->account->brand_voice->tone_summary ?? 'Insightful, practical, authoritative.';

        return <<<TEXT
You are a content strategist for @{$this->account->handle} ({$this->account->platform->label()}).
Niche keywords: {$keywords}
Off-limit topics: {$offLimits}
Brand voice: {$tone}

Score the candidate topic from 0.0 to 1.0 on relevance and audience value, and propose a crisp angle for a social post.
TEXT;
    }

    /**
     * @return array<int, object>
     */
    public function middleware(): array
    {
        return [
            new MeterAndGuardAiUsage($this->account, 'topic_score', self::class),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'relevance_score' => $schema->number()->min(0)->max(1)->required(),
            'proposed_angle' => $schema->string()->required(),
        ];
    }
}
