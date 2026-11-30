<?php

namespace App\Ai\Agents;

use App\Ai\Middleware\MeterAndGuardAiUsage;
use App\Enums\PillarFormat;
use App\Models\SocialAccount;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\HasMiddleware;
use Laravel\Ai\Contracts\HasStructuredOutput;
use Laravel\Ai\Promptable;
use Stringable;

class PostDraftAgent implements Agent, HasMiddleware, HasStructuredOutput
{
    use Promptable;

    public function __construct(
        private readonly SocialAccount $account,
        private readonly PillarFormat $pillarFormat,
        private readonly int $maxCharacters,
    ) {}

    public function instructions(): Stringable|string
    {
        $settings = $this->account->settings;
        $voice = $this->account->brand_voice->tone_summary ?? 'Clear, insightful, practitioner-first.';
        $banned = implode(', ', $this->account->brand_voice->banned_cliches);

        return <<<TEXT
You are creating an original social media post for @{$this->account->handle} ({$this->account->platform->label()}).
Format pillar: {$this->pillarFormat->value}
Language: {$settings->default_language}
Hard character limit for body: {$this->maxCharacters} characters.
Brand voice: {$voice}
Banned cliches: {$banned}

Rules:
- NEVER include source URLs in the main post body; place the source URL in `first_comment_url` instead.
- Recommend a `visual_strategy` (`none`, `quote_card`, `stat_card`, `link_card`, or `ai_image`) when it adds real value, along with `visual_payload` (concise headline/quote/stat or image prompt) and accessible `alt_text`.
TEXT;
    }

    /**
     * @return array<int, object>
     */
    public function middleware(): array
    {
        return [
            new MeterAndGuardAiUsage($this->account, 'post_draft', self::class),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'body' => $schema->string()->required(),
            'first_comment_url' => $schema->string()->nullable(),
            'visual_strategy' => $schema->string()->enum(['none', 'quote_card', 'stat_card', 'link_card', 'ai_image'])->required(),
            'visual_payload' => $schema->string()->nullable(),
            'alt_text' => $schema->string()->nullable(),
        ];
    }
}
