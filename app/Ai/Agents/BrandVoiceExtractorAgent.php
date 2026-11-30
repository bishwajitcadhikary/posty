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

class BrandVoiceExtractorAgent implements Agent, HasMiddleware, HasStructuredOutput
{
    use Promptable;

    public function __construct(
        private readonly SocialAccount $account,
    ) {}

    public function instructions(): Stringable|string
    {
        $locked = implode('; ', $this->account->brand_voice->manual_locked_rules);

        return <<<TEXT
You are a brand voice analyst for @{$this->account->handle} ({$this->account->platform->label()}).
Analyze the owner's historical Approve, Edit (original_draft vs final_text), and Reject decisions.
Weight Edit diffs and Rejections most heavily to extract:
- tone_summary: concise description of the owner's natural tone
- preferred_phrases: recurring phrases or vocabulary the owner favors
- sentence_rhythm: sentence length, punctuation, and pacing style
- banned_cliches: phrases or patterns the owner consistently edits out or rejects
- off_limit_topics: topics, competitors, or angles the owner rejects

Owner-locked manual rules (must always be respected): {$locked}
TEXT;
    }

    /**
     * @return array<int, object>
     */
    public function middleware(): array
    {
        return [
            new MeterAndGuardAiUsage($this->account, 'voice_extract', self::class),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'tone_summary' => $schema->string()->required(),
            'preferred_phrases' => $schema->array()->items($schema->string())->required(),
            'sentence_rhythm' => $schema->string()->required(),
            'banned_cliches' => $schema->array()->items($schema->string())->required(),
            'off_limit_topics' => $schema->array()->items($schema->string())->required(),
        ];
    }
}
