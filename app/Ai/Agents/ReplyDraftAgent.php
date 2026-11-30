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

class ReplyDraftAgent implements Agent, HasMiddleware, HasStructuredOutput
{
    use Promptable;

    public function __construct(
        private readonly SocialAccount $account,
        private readonly string $toneModifier = 'default',
    ) {}

    public function instructions(): Stringable|string
    {
        $settings = $this->account->settings;
        $languageRule = $settings->match_commenter_language
            ? 'Reply in the exact same language as the commenter.'
            : "Reply in language: {$settings->default_language}.";

        $toneInstruction = match ($this->toneModifier) {
            'shorter' => 'Make the reply noticeably shorter and punchier (under 1 sentence if possible).',
            'warmer' => 'Use a warmer, friendlier, more appreciative tone.',
            'more_direct' => 'Be direct, crisp, and straight to the point.',
            default => 'Match the account owner natural brand voice.',
        };

        $voiceSummary = $this->account->brand_voice->tone_summary ?? 'Helpful, authentic, concise.';

        return <<<TEXT
You are drafting a social media reply on behalf of @{$this->account->handle} ({$this->account->platform->label()}).
Rules:
- Keep the reply concise: maximum {$settings->reply_max_sentences} sentence(s).
- {$languageRule}
- {$toneInstruction}
- Brand voice notes: {$voiceSummary}
- Do NOT include hashtags, links, or emojis unless the commenter used them first.
- Never fabricate facts or promises.
TEXT;
    }

    /**
     * @return array<int, object>
     */
    public function middleware(): array
    {
        return [
            new MeterAndGuardAiUsage($this->account, 'reply_draft', self::class),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'reply_text' => $schema->string()->required(),
            'detected_language' => $schema->string()->required(),
        ];
    }
}
