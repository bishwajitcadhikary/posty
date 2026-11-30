<?php

namespace App\Jobs;

use App\Ai\Agents\BrandVoiceExtractorAgent;
use App\Data\BrandVoiceProfileData;
use App\Jobs\Middleware\HydrateTenantContext;
use App\Models\BrandVoiceExample;
use App\Models\SocialAccount;
use App\Services\Ai\AiProviderResolver;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class AnalyzeBrandVoiceJob implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly int $socialAccountId,
        public readonly int $userId,
    ) {
        $this->onQueue('ai-drafting');
    }

    /**
     * @return array<int, object>
     */
    public function middleware(): array
    {
        return [new HydrateTenantContext];
    }

    public function handle(AiProviderResolver $resolver): void
    {
        $account = SocialAccount::query()->find($this->socialAccountId);

        if ($account === null || ! $account->is_active) {
            return;
        }

        $examples = BrandVoiceExample::query()
            ->where('social_account_id', $account->id)
            ->orderByDesc('id')
            ->limit(30)
            ->get()
            ->map(fn (BrandVoiceExample $ex): array => [
                'type' => $ex->example_type,
                'context' => $ex->context_snippet,
                'original_draft' => $ex->original_draft,
                'final_text' => $ex->final_text,
                'feedback_note' => $ex->feedback_note,
            ])
            ->all();

        if ($examples === []) {
            return;
        }

        $payload = json_encode([
            'current_profile' => $account->brand_voice->toArray(),
            'examples' => $examples,
        ], JSON_UNESCAPED_UNICODE) ?: '';

        $response = $resolver->withAccountProvider(
            $account,
            fn (?string $provider) => (new BrandVoiceExtractorAgent($account))->prompt($payload, provider: $provider),
        );

        $existingLocked = $account->brand_voice->manual_locked_rules;

        $updated = new BrandVoiceProfileData(
            tone_summary: (string) ($response['tone_summary'] ?? $account->brand_voice->tone_summary),
            preferred_phrases: array_values(array_map('strval', is_array($response['preferred_phrases'] ?? null) ? $response['preferred_phrases'] : [])),
            sentence_rhythm: (string) ($response['sentence_rhythm'] ?? $account->brand_voice->sentence_rhythm),
            banned_cliches: array_values(array_map('strval', is_array($response['banned_cliches'] ?? null) ? $response['banned_cliches'] : [])),
            off_limit_topics: array_values(array_map('strval', is_array($response['off_limit_topics'] ?? null) ? $response['off_limit_topics'] : [])),
            manual_locked_rules: $existingLocked,
            last_analyzed_at: CarbonImmutable::now(),
        );

        $account->update(['brand_voice' => $updated]);

        activity('brand_voice')
            ->performedOn($account)
            ->withProperties(['examples_analyzed' => count($examples)])
            ->log('Updated living brand voice profile');
    }
}
