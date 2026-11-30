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

class EvergreenRefreshAgent implements Agent, HasMiddleware, HasStructuredOutput
{
    use Promptable;

    public function __construct(
        private readonly SocialAccount $account,
        private readonly int $maxCharacters,
    ) {}

    public function instructions(): Stringable|string
    {
        $voice = $this->account->brand_voice->tone_summary ?? 'Clear, insightful, practitioner-first.';
        $banned = implode(', ', $this->account->brand_voice->banned_cliches);

        return <<<TEXT
You are refreshing a proven high-performing evergreen post for @{$this->account->handle} ({$this->account->platform->label()}).
Language: {$this->account->settings->default_language}
Hard character limit: {$this->maxCharacters} characters.
Brand voice: {$voice}
Banned cliches: {$banned}

Rules:
- Keep the core insight, but rewrite with a fresh angle, updated framing, and natural phrasing so it reads like a brand-new post rather than a copy-paste.
- Do not include raw URLs in the post body.
TEXT;
    }

    /**
     * @return array<int, object>
     */
    public function middleware(): array
    {
        return [
            new MeterAndGuardAiUsage($this->account, 'evergreen_refresh', self::class),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'body' => $schema->string()->required(),
            'alt_text' => $schema->string()->nullable(),
        ];
    }
}
